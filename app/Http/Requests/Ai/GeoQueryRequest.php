<?php

namespace App\Http\Requests\Ai;

use App\Enums\GeoQueryType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GeoQueryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('business'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'query_text' => ['required', 'string', 'min:5', 'max:'.(int) config('visilumo.ai.geo.max_query_chars', 300)],
            'query_type' => ['required', Rule::enum(GeoQueryType::class)],
            'locale' => ['required', Rule::in(['he', 'en'])],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
