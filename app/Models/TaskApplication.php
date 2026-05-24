<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskApplication extends Model
{
    protected $fillable = [
        'task_id',
        'user_id',
        'message',
        'proposed_price',
        'status',
        'rejection_reason',
        'responded_at',
    ];

    protected function casts(): array
    {
        return [
            'proposed_price' => 'decimal:2',
            'responded_at' => 'datetime',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
