<?php

namespace App\Http\Requests\Businesses;

use App\Rules\SafeExternalUrl;
use Illuminate\Foundation\Http\FormRequest;

class StoreCompetitorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('business'));
    }

    protected function prepareForValidation(): void
    {
        $url = trim((string) $this->input('website_url'));
        if ($url !== '' && ! preg_match('#^[a-z][a-z0-9+.\-]*://#i', $url)) {
            $url = 'https://'.$url;
        }
        $this->merge(['website_url' => $url !== '' ? $url : null]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'website_url' => ['nullable', 'string', 'max:2048', new SafeExternalUrl],
        ];
    }
}
