<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\SuperAdminAuthorization;
use App\Filament\Resources\Ai\ListAiExecutions;
use App\Models\AiExecution;
use App\Modules\Ai\Support\AiErrorHint;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** AI calls: provider, model, tokens, cost, status. Prompts and customer content are not shown here. */
class AiExecutionResource extends Resource
{
    use SuperAdminAuthorization;

    protected static ?string $model = AiExecution::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = 'AI';

    protected static ?string $navigationLabel = 'AI executions';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $usd = fn ($state) => '$'.number_format(((int) $state) / 1_000_000, 4);

        return $table->defaultSort('id', 'desc')->modifyQueryUsing(fn (Builder $query) => $query->with('organization'))->columns([
            TextColumn::make('created_at')->dateTime()->sortable(),
            TextColumn::make('task_type')->searchable(),
            TextColumn::make('provider')->badge(),
            TextColumn::make('model'),
            TextColumn::make('organization.name')->placeholder('—'),
            TextColumn::make('status')->badge()->color(fn ($state) => match ($state) {
                'succeeded' => 'success', 'reused' => 'info', 'running' => 'warning', default => 'danger'
            }),
            TextColumn::make('error_code')->placeholder('—')->wrap()
                ->description(fn (AiExecution $record) => AiErrorHint::for($record->error_code)),
            TextColumn::make('input_tokens')->numeric(),
            TextColumn::make('output_tokens')->numeric(),
            TextColumn::make('cost_micros')->label('Cost (USD)')->formatStateUsing($usd)->summarize(Sum::make()->formatStateUsing($usd)),
            TextColumn::make('duration_ms')->suffix(' ms')->placeholder('—'),
            IconColumn::make('used_fallback')->boolean(),
            IconColumn::make('web_search')->boolean(),
        ])->filters([
            SelectFilter::make('status')->options(['succeeded' => 'succeeded', 'reused' => 'reused', 'failed' => 'failed', 'invalid' => 'invalid', 'blocked' => 'blocked', 'running' => 'running']),
            SelectFilter::make('provider')->options(fn () => AiExecution::query()->distinct()->pluck('provider', 'provider')->filter()->all()),
            SelectFilter::make('task_type')->options(fn () => AiExecution::query()->distinct()->pluck('task_type', 'task_type')->all()),
            Filter::make('today')->query(fn (Builder $q) => $q->where('created_at', '>=', now()->startOfDay())),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAiExecutions::route('/')];
    }
}
