<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\SuperAdminAuthorization;
use App\Filament\Resources\Ai\ManageAiPromptVersions;
use App\Models\AiPrompt;
use App\Models\AiPromptVersion;
use App\Modules\Ai\AiManager;
use App\Modules\Ai\Data\AiTaskRequest;
use App\Modules\Ai\Prompts\PromptRepository;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Throwable;
use UnitEnum;

/**
 * Versioned AI prompts. Published versions are immutable; edits happen in drafts. Publishing validates
 * placeholders ({{ variable }} only, from the prompt's allow-list). Re-publishing an archived version is
 * the rollback. "Test run" always uses the fake provider with demo data, so it never costs money.
 */
class AiPromptVersionResource extends Resource
{
    use SuperAdminAuthorization;

    protected static ?string $model = AiPromptVersion::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'AI';

    protected static ?string $navigationLabel = 'AI prompts';

    public static function canCreate(): bool
    {
        return false; // drafts are created from a prompt with the "New draft" action
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Textarea::make('system_instructions')->rows(12)->required()->maxLength(20000)->columnSpanFull(),
            Textarea::make('user_template')->rows(4)->required()->maxLength(10000)->columnSpanFull()
                ->helperText(fn (?AiPromptVersion $record) => 'Allowed placeholders: '.implode(', ', array_map(fn ($v) => '{{ '.$v.' }}', (array) $record?->allowed_variables))),
            TextInput::make('change_note')->maxLength(500)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        $repo = fn () => app(PromptRepository::class);

        return $table->defaultSort('ai_prompt_id')->modifyQueryUsing(fn (Builder $query) => $query->with('prompt'))->columns([
            TextColumn::make('prompt.key')->label('Prompt')->searchable(),
            TextColumn::make('version')->sortable(),
            TextColumn::make('status')->badge()->color(fn ($state) => match ($state) {
                'published' => 'success', 'draft' => 'warning', default => 'gray'
            }),
            TextColumn::make('change_note')->limit(40)->placeholder('—'),
            TextColumn::make('published_at')->dateTime()->placeholder('—'),
            TextColumn::make('updated_at')->since(),
        ])->filters([
            SelectFilter::make('status')->options(['draft' => 'draft', 'published' => 'published', 'archived' => 'archived']),
            SelectFilter::make('ai_prompt_id')->label('Prompt')->options(fn () => AiPrompt::query()->orderBy('key')->pluck('key', 'id')->all()),
        ])->headerActions([
            Action::make('seed')->label('Load built-in prompts')->action(function () use ($repo) {
                $repo()->ensureSeeded();
                Notification::make()->title('Built-in prompts are available.')->success()->send();
            }),
        ])->recordActions([
            Action::make('preview')->icon(Heroicon::OutlinedEye)->modalSubmitAction(false)
                ->schema(fn (AiPromptVersion $record) => [
                    Textarea::make('system')->default($repo()->preview($record)['system'])->rows(12)->disabled(),
                    Textarea::make('user')->default($repo()->preview($record)['user'])->rows(4)->disabled(),
                ]),
            Action::make('newDraft')->label('New draft')->icon(Heroicon::OutlinedDocumentDuplicate)
                ->visible(fn (AiPromptVersion $r) => $r->status !== 'draft')
                ->action(function (AiPromptVersion $r) use ($repo) {
                    $draft = $repo()->createDraft($r->prompt, auth()->user(), ['system_instructions' => $r->system_instructions, 'user_template' => $r->user_template]);
                    Notification::make()->title("Draft v{$draft->version} created.")->success()->send();
                }),
            EditAction::make()->visible(fn (AiPromptVersion $r) => $r->status === 'draft')
                ->using(fn (AiPromptVersion $record, array $data) => $repo()->updateDraft($record, $data)),
            Action::make('testRun')->label('Test run (fake)')->icon(Heroicon::OutlinedBeaker)
                ->schema([Select::make('locale')->options(['he' => 'Hebrew', 'en' => 'English'])->default('he')->required()])
                ->action(function (AiPromptVersion $r, array $data) use ($repo) {
                    $task = $repo()->task($r->prompt);
                    if (! $task) {
                        Notification::make()->title('This prompt has no task type.')->danger()->send();

                        return;
                    }
                    try {
                        $result = app(AiManager::class)->run(new AiTaskRequest(
                            task: $task, business: null, user: auth()->user(), context: self::demoContext(), locale: $data['locale'],
                            providerOverride: 'fake', modelOverride: 'fake-model-1', plainQuestion: $task->value === 'geo_visibility_query' ? 'Which dentist in Haifa do you recommend?' : null,
                            allowReuse: false, promptVersionId: $r->getKey(),
                        ));
                        Notification::make()->title('Test run passed validation (simulated output).')
                            ->body(mb_substr(json_encode($result->output, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), 0, 1500))->success()->persistent()->send();
                    } catch (Throwable $e) {
                        Notification::make()->title('Test run failed')->body(class_basename($e).': '.mb_substr($e->getMessage(), 0, 300))->danger()->send();
                    }
                }),
            Action::make('publish')->label(fn (AiPromptVersion $r) => $r->status === 'archived' ? 'Roll back to this' : 'Publish')
                ->color('success')->requiresConfirmation()
                ->visible(fn (AiPromptVersion $r) => $r->status !== 'published')
                ->action(function (AiPromptVersion $r) use ($repo) {
                    try {
                        $repo()->publish($r, auth()->user());
                        Notification::make()->title("v{$r->version} is now live. New AI requests use it.")->success()->send();
                    } catch (\InvalidArgumentException $e) {
                        Notification::make()->title('Cannot publish')->body($e->getMessage())->danger()->send();
                    }
                }),
        ]);
    }

    /** @return array<string, mixed> Demo data only (never customer data). */
    public static function demoContext(): array
    {
        return [
            'business' => ['name' => 'מרפאת שיניים לדוגמה', 'category' => 'מרפאת שיניים', 'city' => 'חיפה', 'services' => ['הלבנת שיניים', 'שתלים']],
            'findings' => [['id' => 'f.website.missing_meta_description', 'rule' => 'website.missing_meta_description', 'category' => 'website', 'severity' => 'warning', 'effort' => 'low', 'title' => 'Missing meta description', 'action' => 'Add a meta description.', 'evidence' => []]],
            'evidence' => [['id' => 'm.reputation.rating', 'metric' => 'reputation.rating', 'label' => 'Google rating', 'value' => 4.6]],
            'reviews' => ['sample_size' => 1, 'items' => [['id' => 'r.1', 'rating' => 5, 'text' => 'שירות מצוין ומקצועי']]],
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ManageAiPromptVersions::route('/')];
    }
}
