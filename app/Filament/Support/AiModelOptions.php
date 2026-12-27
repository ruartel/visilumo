<?php

namespace App\Filament\Support;

use App\Filament\Resources\AiModelResource;
use App\Models\AiModel;
use App\Modules\Ai\AiProviderRegistry;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\HtmlString;

/**
 * Model choices for one AI provider, from AI models & prices. Disabled models are listed but cannot be chosen,
 * because calls to them are blocked. The saved model ($current) always stays valid, so the other fields of the
 * same form can still be edited.
 */
class AiModelOptions
{
    /** @return array<string, string> */
    public static function options(?string $provider, ?string $current): array
    {
        $options = self::models($provider)
            ->mapWithKeys(fn (AiModel $m): array => [$m->model => self::isUsable($m) ? $m->model : $m->model.' (disabled)'])
            ->all();

        return filled($current) ? $options + [$current => $current.' (not in AI models & prices)'] : $options;
    }

    public static function isSelectable(?string $provider, string $model, ?string $current): bool
    {
        return $model === $current
            || self::models($provider)->contains(fn (AiModel $m): bool => $m->model === $model && self::isUsable($m));
    }

    /** The provider's only usable model, or null when there is a choice to make (or nothing to choose). */
    public static function onlyUsable(?string $provider): ?string
    {
        $usable = self::models($provider)->filter(fn (AiModel $m): bool => self::isUsable($m));

        return $usable->count() === 1 ? $usable->first()->model : null;
    }

    /** Explains disabled or missing models, with a link to where they are managed. Null when all are usable. */
    public static function help(?string $provider): ?Htmlable
    {
        $models = self::models($provider);
        if (blank($provider) || $models->every(fn (AiModel $m): bool => self::isUsable($m)) && $models->isNotEmpty()) {
            return null;
        }

        $message = match (true) {
            $models->isEmpty() => 'No models are listed for this provider. Add one in',
            $models->contains(fn (AiModel $m): bool => self::isUsable($m)) => 'Disabled models cannot be chosen. Enable them in',
            default => 'All models of this provider are disabled. Check the price and enable one in',
        };

        return new HtmlString(e($message).' <a style="text-decoration: underline" href="'.e(AiModelResource::getUrl()).'">AI models &amp; prices</a>.');
    }

    /** The fake provider is free and never blocked, so its models are usable even when disabled. */
    private static function isUsable(AiModel $model): bool
    {
        return $model->is_enabled || ! app(AiProviderRegistry::class)->isPaid($model->provider);
    }

    /** @return Collection<int, AiModel> */
    private static function models(?string $provider): Collection
    {
        return blank($provider)
            ? new Collection
            : AiModel::query()->where('provider', $provider)->orderBy('model')->get();
    }
}
