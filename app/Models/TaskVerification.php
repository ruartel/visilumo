<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class TaskVerification extends Model
{
    use BelongsToOrganization;

    protected $table = 'task_verifications';

    protected $fillable = ['task_id', 'scan_id', 'result', 'details', 'checked_at'];

    protected function casts(): array
    {
        return [
            'details' => 'array',
            'checked_at' => 'datetime',
        ];
    }
}
