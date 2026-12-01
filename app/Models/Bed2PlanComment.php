<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Bed2PlanComment extends Model
{
    /**
     * Supported cell keys mapped to human-readable labels.
     *
     * @var array<string, string>
     */
    public const CELL_LABELS = [
        'program' => 'Program / PAP',
        'activity' => 'Activity',
        'sub_activity' => 'Sub-activity',
        'indicator' => 'Key Indicator',
        'annual_target' => 'Annual Target',
        'q1_target' => 'Quarter 1 (Q1)',
        'q2_target' => 'Quarter 2 (Q2)',
        'q3_target' => 'Quarter 3 (Q3)',
        'q4_target' => 'Quarter 4 (Q4)',
    ];

    protected $fillable = [
        'bed2_plan_id',
        'user_id',
        'cell_key',
        'comment',
    ];

    public function bed2Plan(): BelongsTo
    {
        return $this->belongsTo(Bed2Plan::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function cellLabel(): string
    {
        return self::CELL_LABELS[$this->cell_key] ?? ucfirst(str_replace('_', ' ', $this->cell_key));
    }
}
