<?php

namespace App\Http\Requests\Ai;

use App\Enums\ContentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GenerateContentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('useAi', $this->route('business'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'content_type' => ['required', Rule::enum(ContentType::class)],
            'locale' => ['required', Rule::in(['he', 'en'])],
            'instructions' => ['nullable', 'string', 'max:500'],
            'review_text' => ['nullable', 'required_if:content_type,review_response', 'string', 'max:1500'],
            'parent_id' => ['nullable', 'integer'],
        ];
    }
}
