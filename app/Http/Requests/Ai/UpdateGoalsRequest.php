<?php

namespace App\Http\Requests\Ai;

use App\Enums\BusinessGoalType;
use App\Modules\Businesses\BusinessGoalService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateGoalsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('business'));
    }

    protected function prepareForValidation(): void
    {
        // Unchecked goals arrive as priority 0 and are removed.
        $goals = array_filter((array) $this->input('goals', []), fn ($p) => (int) $p > 0);
        $this->merge(['goals' => $goals]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'goals' => ['array', 'max:8'],
            'goals.*' => ['integer', 'between:1,3'],
            'goals_keys' => ['prohibited'],
            'budget_range' => ['nullable', Rule::in(BusinessGoalService::BUDGETS)],
            'weekly_time' => ['nullable', Rule::in(BusinessGoalService::WEEKLY_TIME)],
            'tech_level' => ['nullable', Rule::in(BusinessGoalService::TECH_LEVELS)],
            'channels' => ['nullable', 'array'],
            'channels.*' => [Rule::in(BusinessGoalService::CHANNELS)],
            'target_audience' => ['nullable', 'string', 'max:500'],
            'main_services' => ['nullable', 'string', 'max:1000'],
            'growth_areas' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            foreach (array_keys((array) $this->input('goals', [])) as $key) {
                if (! BusinessGoalType::tryFrom((string) $key)) {
                    $v->errors()->add('goals', __('validation.in', ['attribute' => 'goals']));
                }
            }
        });
    }
}
