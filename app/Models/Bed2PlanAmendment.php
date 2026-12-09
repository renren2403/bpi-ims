<?php
#Bed2PlanAmendment.php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Bed2PlanAmendment extends Model
{
    public const STATUS_PENDING_HEAD = 'pending_head';

    public const STATUS_HEAD_ENDORSED = 'head_endorsed';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    /**
     * Supported formal amendment categories.
     *
     * @var array<string, string>
     */
    public const TYPES = [
        'supplemental_budget' => 'Supplemental Budget',
        'realignment' => 'Budget Realignment',
        'target_adjustment' => 'Mid-Year Target Adjustment',
        'schedule_rephasing' => 'Milestone Rephasing',
    ];

    protected $fillable = [
        'bed2_plan_id',
        'operating_unit_id',
        'fund_source_id',
        'year',
        'from_version',
        'to_version',
        'amendment_type',
        'reference_no',
        'justification',
        'previous_snapshot',
        'proposed_snapshot',
        'status',
        'requested_by',
        'head_endorsed_by',
        'head_endorsed_at',
        'reviewed_by',
        'reviewed_at',
        'review_remarks',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'previous_snapshot' => 'array',
            'proposed_snapshot' => 'array',
            'head_endorsed_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'year' => 'integer',
            'from_version' => 'integer',
            'to_version' => 'integer',
        ];
    }

    public function bed2Plan(): BelongsTo
    {
        return $this->belongsTo(Bed2Plan::class);
    }

    public function operatingUnit(): BelongsTo
    {
        return $this->belongsTo(OperatingUnit::class);
    }

    public function fundSource(): BelongsTo
    {
        return $this->belongsTo(FundSource::class);
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function headEndorsedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'head_endorsed_by');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->amendment_type] ?? ucfirst(str_replace('_', ' ', (string) $this->amendment_type));
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING_HEAD => 'Pending Division Review',
            self::STATUS_HEAD_ENDORSED => 'Endorsed (Awaiting PMO)',
            self::STATUS_APPROVED => 'Approved & Applied',
            self::STATUS_REJECTED => 'Rejected',
            default => ucfirst(str_replace('_', ' ', (string) $this->status)),
        };
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING_HEAD => 'bg-amber-50 text-amber-800 border-amber-200',
            self::STATUS_HEAD_ENDORSED => 'bg-indigo-50 text-indigo-800 border-indigo-200',
            self::STATUS_APPROVED => 'bg-emerald-50 text-emerald-800 border-emerald-200',
            self::STATUS_REJECTED => 'bg-rose-50 text-rose-800 border-rose-200',
            default => 'bg-slate-100 text-slate-700 border-slate-200',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING_HEAD, self::STATUS_HEAD_ENDORSED], true);
    }

    public function annualDelta(): float
    {
        $prev = (float) ($this->previous_snapshot['annual_target'] ?? 0);
        $next = (float) ($this->proposed_snapshot['annual_target'] ?? 0);

        return round($next - $prev, 2);
    }

    /**
     * Capture a standardized baseline target snapshot from an existing BED-2 plan.
     *
     * @return array<string, mixed>
     */
    public static function snapshotFromPlan(Bed2Plan $plan): array
    {
        $snapshot = [
            'target_mode' => (string) ($plan->target_mode ?: Bed2Plan::MODE_CUMULATIVE),
            'annual_target' => round((float) $plan->annual_target, 2),
            'q1_target' => round((float) $plan->q1_target, 2),
            'q2_target' => round((float) $plan->q2_target, 2),
            'q3_target' => round((float) $plan->q3_target, 2),
            'q4_target' => round((float) $plan->q4_target, 2),
        ];

        for ($m = 1; $m <= 12; $m++) {
            $snapshot["m{$m}_target"] = round((float) $plan->{"m{$m}_target"}, 2);
        }

        return $snapshot;
    }
}
