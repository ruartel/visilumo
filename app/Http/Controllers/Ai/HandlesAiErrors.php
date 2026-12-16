<?php

namespace App\Http\Controllers\Ai;

use App\Modules\Ai\Exceptions\AiException;
use App\Modules\Billing\Exceptions\FeatureLimitExceeded;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\RedirectResponse;

trait HandlesAiErrors
{
    /** Runs an AI action and turns expected failures into a friendly flash message. */
    protected function attempt(callable $action, ?callable $onSuccess = null): RedirectResponse
    {
        try {
            $result = $action();
        } catch (AiException $e) {
            return back()->withInput()->with('error', $e->userMessage());
        } catch (FeatureLimitExceeded $e) {
            return back()->withInput()->with('error', $e->getMessage());
        } catch (LockTimeoutException) {
            return back()->withInput()->with('error', __('ai.errors.busy'));
        }

        return $onSuccess ? $onSuccess($result) : back();
    }
}
