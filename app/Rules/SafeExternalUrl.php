<?php

namespace App\Rules;

use App\Modules\Security\UrlSafetyValidator;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class SafeExternalUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('validation.safe_url.invalid')->translate();

            return;
        }

        if ($error = app(UrlSafetyValidator::class)->validate($value)) {
            $fail($error)->translate();
        }
    }
}
