<?php

namespace App\Http\Requests\Businesses;

use App\Enums\AppLocale;
use App\Enums\BusinessStatus;
use App\Enums\Feature;
use App\Models\Business;
use App\Modules\Billing\EntitlementService;
use App\Modules\Businesses\Data\BusinessData;
use App\Modules\Scans\ScheduledScanService;
use App\Rules\SafeExternalUrl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BusinessRequest extends FormRequest
{
    public function authorize(): bool
    {
        $business = $this->route('business');

        return $business instanceof Business
            ? $this->user()->can('update', $business)
            : $this->user()->can('create', Business::class);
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
            'category' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'services' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'website_url' => ['nullable', 'string', 'max:2048', new SafeExternalUrl],
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+\-\s()]{6,32}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'locale' => ['required', Rule::enum(AppLocale::class)],
            'status' => ['sometimes', Rule::enum(BusinessStatus::class)->only(BusinessStatus::editable())],
            'city' => ['required', 'string', 'max:120'],
            'address_line' => ['nullable', 'string', 'max:255'],
            // Automatic scans: only on plans that include them (Feature::ScanFrequencyDays > 0).
            'scan_frequency' => [
                'sometimes', 'nullable', Rule::in(array_keys(ScheduledScanService::FREQUENCY_DAYS)),
                Rule::prohibitedIf(fn () => $this->filled('scan_frequency') && ! $this->autoScansAllowed()),
            ],
        ];
    }

    private function autoScansAllowed(): bool
    {
        $business = $this->route('business');

        return $business instanceof Business
            && app(EntitlementService::class)->limit($business->organization, Feature::ScanFrequencyDays) !== 0;
    }

    public function toData(): BusinessData
    {
        return BusinessData::fromArray($this->validated());
    }
}
