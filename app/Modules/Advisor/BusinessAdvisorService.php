<?php

namespace App\Modules\Advisor;

use App\Enums\AiTaskType;
use App\Enums\Feature;
use App\Models\AdvisorConversation;
use App\Models\AdvisorMessage;
use App\Models\Business;
use App\Models\Organization;
use App\Models\User;
use App\Modules\Ai\AiManager;
use App\Modules\Ai\AiSettings;
use App\Modules\Ai\Data\AiTaskRequest;
use App\Modules\Ai\Exceptions\AiException;
use App\Modules\Billing\EntitlementService;
use App\Modules\Billing\Exceptions\FeatureLimitExceeded;
use App\Modules\Intelligence\BusinessContextBuilder;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Read-only business advisor. Answers questions about one business from its own evidence pack
 * (BusinessContextBuilder, tenant-scoped) and a bounded conversation history (last few turns plus a
 * deterministic summary of older questions). It cannot change data or take any action. Each question
 * consumes one MonthlyAdvisorMessages unit, refunded on failure. Responses are not streamed (the whole
 * answer is validated before it is shown); see docs/BUSINESS_ADVISOR.md.
 */
class BusinessAdvisorService
{
    public const SUGGESTED = ['why_score', 'first_fix', 'competitors', 'free_steps', 'reviews', 'ai_visibility'];

    public function __construct(
        private readonly AiManager $ai,
        private readonly AiSettings $settings,
        private readonly EntitlementService $entitlements,
        private readonly BusinessContextBuilder $contexts,
    ) {}

    /**
     * @throws AiException
     * @throws FeatureLimitExceeded
     */
    public function ask(Business $business, User $user, string $question, ?AdvisorConversation $conversation = null, ?string $locale = null): AdvisorMessage
    {
        if ($this->settings->killSwitchEnabled()) {
            throw new AiException('kill_switch');
        }
        if (! $this->settings->featureEnabled('advisor')) {
            throw new AiException('feature_disabled');
        }
        $question = trim(mb_substr($question, 0, (int) config('visilumo.ai.advisor.max_question_chars', 1000)));
        if (mb_strlen($question) < 2) {
            throw new AiException('insufficient_data');
        }
        $locale = in_array($locale, ['he', 'en'], true) ? $locale : ($business->locale ?: 'he');
        $organization = Organization::query()->findOrFail($business->organization_id);
        $this->entitlements->consume($organization, Feature::MonthlyAdvisorMessages);

        $conversation ??= $this->newConversation($business, $user, $question);
        $history = $this->history($conversation);
        $userMessage = $this->store($conversation, 'user', $question);

        try {
            $context = $this->contexts->build($business, null, $locale, (int) config('visilumo.ai.context.advisor_max_chars', 12_000));
            $result = $this->ai->run(new AiTaskRequest(
                task: AiTaskType::BusinessAdvisor,
                business: $business,
                user: $user,
                context: $context->data,
                untrusted: ['conversation' => $history, 'question' => $question],
                locale: $locale,
                evidenceIds: $context->evidenceIds(),
            ));
        } catch (Throwable $e) {
            $this->entitlements->release($organization, Feature::MonthlyAdvisorMessages);
            $this->store($conversation, 'assistant', '', ['status' => 'failed']);
            throw $e;
        }

        $answer = $this->store($conversation, 'assistant', (string) $result->output['answer'], [
            'evidence_ids' => array_values((array) ($result->output['evidence_ids'] ?? [])),
            'insufficient_data' => (bool) ($result->output['insufficient_data'] ?? false),
            'ai_execution_id' => $result->execution->getKey(),
        ]);
        $answer->setAttribute('suggested_followups', (array) ($result->output['suggested_followups'] ?? []));
        $this->summarize($conversation);
        unset($userMessage);

        return $answer;
    }

    /** @return list<string> */
    public function suggestedQuestions(): array
    {
        return array_map(fn ($key) => __('advisor.suggested.'.$key), self::SUGGESTED);
    }

    private function newConversation(Business $business, User $user, string $question): AdvisorConversation
    {
        $conversation = new AdvisorConversation;
        $conversation->forceFill([
            'organization_id' => $business->organization_id,
            'business_id' => $business->getKey(),
            'user_id' => $user->getKey(),
            'title' => mb_substr($question, 0, 80),
        ])->save();

        return $conversation;
    }

    /** Bounded history: rolling summary + the last few turns, as plain text. */
    private function history(AdvisorConversation $conversation): string
    {
        $recent = (int) config('visilumo.ai.advisor.recent_messages', 4);
        $messages = AdvisorMessage::withoutGlobalScopes()->where('organization_id', $conversation->organization_id)
            ->where('advisor_conversation_id', $conversation->getKey())->where('status', 'ok')
            ->latest('id')->limit($recent)->get()->reverse();
        $lines = [];
        if ($conversation->summary) {
            $lines[] = 'Earlier topics: '.$conversation->summary;
        }
        foreach ($messages as $m) {
            $lines[] = ($m->role === 'user' ? 'Owner: ' : 'Advisor: ').mb_substr($m->content, 0, 600);
        }

        return implode("\n", $lines);
    }

    /** Deterministic rolling summary (no extra AI call): the owner's earlier questions, trimmed. */
    private function summarize(AdvisorConversation $conversation): void
    {
        $after = (int) config('visilumo.ai.advisor.summary_after_messages', 8);
        if ($conversation->message_count < $after) {
            return;
        }
        $questions = AdvisorMessage::withoutGlobalScopes()->where('organization_id', $conversation->organization_id)
            ->where('advisor_conversation_id', $conversation->getKey())->where('role', 'user')
            ->orderBy('id')->limit(max(0, (int) floor($conversation->message_count / 2) - 2))->pluck('content');
        $conversation->forceFill(['summary' => mb_substr($questions->map(fn ($q) => mb_substr($q, 0, 120))->implode(' | '), 0, 1500)])->save();
    }

    /** @param array<string, mixed> $attributes */
    private function store(AdvisorConversation $conversation, string $role, string $content, array $attributes = []): AdvisorMessage
    {
        return DB::transaction(function () use ($conversation, $role, $content, $attributes) {
            $message = new AdvisorMessage;
            $message->forceFill([
                'organization_id' => $conversation->organization_id,
                'advisor_conversation_id' => $conversation->getKey(),
                'role' => $role,
                'content' => $content,
                'status' => 'ok',
            ] + $attributes)->save();
            $conversation->forceFill(['message_count' => $conversation->message_count + 1, 'last_message_at' => now()])->save();

            return $message;
        });
    }
}
