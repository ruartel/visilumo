<?php

namespace App\Models;

use App\Enums\Level;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class BusinessOpportunity extends Model
{
    use BelongsToOrganization;

    protected $table = 'business_opportunities';

    protected $fillable = ['business_id', 'business_intelligence_report_id', 'category', 'title', 'description', 'suggested_implementation', 'impact', 'effort', 'confidence', 'goal', 'evidence_ids', 'source'];

    protected function casts(): array
    {
        return [
            'evidence_ids' => 'array',
            'impact' => Level::class,
            'effort' => Level::class,
            'confidence' => Level::class,
        ];
    }
}
