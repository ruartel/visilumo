<?php

namespace App\Http\Requests\Scans;

use App\Enums\ScanType;
use App\Models\Business;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StartScanRequest extends FormRequest
{
    public function authorize(): bool
    {
        $business = $this->route('business');

        return $business instanceof Business && $this->user()->can('runScan', $business);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['sometimes', Rule::enum(ScanType::class)->only([ScanType::FullAudit, ScanType::SearchVisibility, ScanType::WebsiteAudit])],
        ];
    }

    public function scanType(): ScanType
    {
        return ScanType::from($this->validated('type', ScanType::FullAudit->value));
    }
}
