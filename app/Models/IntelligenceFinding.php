<?php

namespace App\Models;

use App\Enums\InsightKind;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class IntelligenceFinding extends Model
{
    use BelongsToOrganization;

    protected $table = 'intelligence_findings';

    protected $fillable = ['business_intelligence_report_id', 'business_id', 'section', 'kind', 'title', 'body', 'evidence_ids', 'confidence', 'position'];

    protected function casts(): array
    {
        return [
            'kind' => InsightKind::class,
            'evidence_ids' => 'array',
        ];
    }
}
