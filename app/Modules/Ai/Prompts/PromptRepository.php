<?php

namespace App\Modules\Ai\Prompts;

use App\Enums\AiTaskType;
use App\Models\AiPrompt;
use App\Models\AiPromptVersion;
use App\Models\User;
use App\Modules\Ai\Exceptions\AiException;
use App\Modules\Ai\Schemas\AiSchemas;
use App\Modules\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Versioned prompt management. Exactly one published version per prompt is used at run time; drafts
 * can be previewed and test-run, published, and rolled back. Every AI execution stores the version id.
 */
class PromptRepository
{
    public function __construct(
        private readonly AiPromptRenderer $renderer,
        private readonly AuditLogger $audit,
    ) {}

    /** Creates missing prompts (version 1, published) from PromptCatalog. Idempotent; never overwrites edits. */
    public function ensureSeeded(): void
    {
        foreach (PromptCatalog::all() as $key => $definition) {
            $this->seedOne($key, $definition);
        }
    }

    /** @throws AiException */
    public function published(string $key): AiPromptVersion
    {
        $prompt = AiPrompt::query()->where('key', $key)->with('publishedVersion')->first();
        if (! $prompt && isset(PromptCatalog::all()[$key])) {
            $prompt = $this->seedOne($key, PromptCatalog::all()[$key])->load('publishedVersion');
        }
        if (! $prompt || ! $prompt->is_active || ! $prompt->publishedVersion) {
            throw new AiException('route_disabled', "Prompt [{$key}] is not available.");
        }

        return $prompt->publishedVersion;
    }

    /** @param array{system_instructions?: string, user_template?: string, change_note?: string|null, assigned_model?: string|null, locale?: string} $data */
    public function createDraft(AiPrompt $prompt, User $user, array $data = []): AiPromptVersion
    {
        $base = $prompt->publishedVersion ?? $prompt->versions()->latest('version')->first();

        return DB::transaction(function () use ($prompt, $user, $data, $base) {
            $next = (int) AiPromptVersion::query()->where('ai_prompt_id', $prompt->getKey())->lockForUpdate()->max('version') + 1;
            $version = AiPromptVersion::create([
                'ai_prompt_id' => $prompt->getKey(),
                'version' => $next,
                'status' => 'draft',
                'system_instructions' => $data['system_instructions'] ?? $base?->system_instructions ?? '',
                'user_template' => $data['user_template'] ?? $base?->user_template ?? '',
                'allowed_variables' => PromptCatalog::variablesFor($prompt->key),
                'output_schema' => ($task = $this->task($prompt)) ? AiSchemas::for($task) : null,
                'locale' => $data['locale'] ?? $base?->locale ?? 'any',
                'assigned_model' => $data['assigned_model'] ?? $base?->assigned_model,
                'change_note' => $data['change_note'] ?? null,
                'created_by' => $user->getKey(),
            ]);
            $this->audit->log('admin.prompt_draft_created', $prompt, ['version' => $next]);

            return $version;
        });
    }

    /** @param array{system_instructions?: string, user_template?: string, change_note?: string|null, assigned_model?: string|null} $data */
    public function updateDraft(AiPromptVersion $version, array $data): AiPromptVersion
    {
        if ($version->status !== 'draft') {
            throw new InvalidArgumentException('Only drafts can be edited. Create a new draft instead.');
        }
        $version->fill(array_intersect_key($data, array_flip(['system_instructions', 'user_template', 'change_note', 'assigned_model', 'locale'])))->save();

        return $version;
    }

    /** @return list<string> problems that prevent publishing */
    public function problems(AiPromptVersion $version): array
    {
        $allowed = PromptCatalog::variablesFor($version->prompt->key);
        $problems = array_merge(
            $this->renderer->problems($version->system_instructions, $allowed),
            $this->renderer->problems($version->user_template, $allowed),
        );
        if (trim($version->system_instructions) === '') {
            $problems[] = 'System instructions are required.';
        }
        if (mb_strlen($version->system_instructions) > 20_000 || mb_strlen($version->user_template) > 10_000) {
            $problems[] = 'Prompt is too long.';
        }

        return array_values(array_unique($problems));
    }

    /** Publishes a draft (or re-publishes an older version = rollback). */
    public function publish(AiPromptVersion $version, User $user): AiPromptVersion
    {
        if (($problems = $this->problems($version)) !== []) {
            throw new InvalidArgumentException(implode(' ', $problems));
        }

        DB::transaction(function () use ($version) {
            $prompt = AiPrompt::query()->whereKey($version->ai_prompt_id)->lockForUpdate()->firstOrFail();
            AiPromptVersion::query()->where('ai_prompt_id', $prompt->getKey())->where('status', 'published')
                ->whereKeyNot($version->getKey())->update(['status' => 'archived']);
            $version->forceFill(['status' => 'published', 'published_at' => now()])->save();
            $prompt->forceFill(['published_version_id' => $version->getKey()])->save();
        });

        $this->audit->log('admin.prompt_published', $version->prompt, ['version' => $version->version, 'by' => $user->getKey()]);

        return $version->refresh();
    }

    /**
     * Renders a version with demo variables, for the admin preview.
     *
     * @param  array<string, scalar|null>  $variables
     * @return array{system: string, user: string}
     */
    public function preview(AiPromptVersion $version, array $variables = []): array
    {
        $allowed = PromptCatalog::variablesFor($version->prompt->key);
        $variables += ['language' => 'Hebrew', 'today' => now()->toDateString(), 'sample_size' => 5, 'content_type' => 'meta description', 'content_guidance' => 'Up to 155 characters.'];

        return [
            'system' => $this->renderer->render($version->system_instructions, $allowed, $variables),
            'user' => $this->renderer->render($version->user_template, $allowed, $variables),
        ];
    }

    public function task(AiPrompt $prompt): ?AiTaskType
    {
        return AiTaskType::tryFrom($prompt->task_type);
    }

    /** @param array{task: AiTaskType, name: string, description: string, variables: list<string>, system: string, user: string} $definition */
    private function seedOne(string $key, array $definition): AiPrompt
    {
        return DB::transaction(function () use ($key, $definition) {
            $prompt = AiPrompt::query()->firstOrCreate(['key' => $key], [
                'name' => $definition['name'],
                'description' => $definition['description'],
                'task_type' => $definition['task']->value,
                'is_active' => true,
            ]);
            if (! $prompt->published_version_id && ! $prompt->versions()->exists()) {
                $version = AiPromptVersion::create([
                    'ai_prompt_id' => $prompt->getKey(),
                    'version' => 1,
                    'status' => 'published',
                    'system_instructions' => $definition['system'],
                    'user_template' => $definition['user'],
                    'allowed_variables' => $definition['variables'],
                    'output_schema' => AiSchemas::for($definition['task']),
                    'locale' => 'any',
                    'change_note' => 'Initial version (built-in).',
                    'published_at' => now(),
                ]);
                $prompt->forceFill(['published_version_id' => $version->getKey()])->save();
            }

            return $prompt;
        });
    }
}
