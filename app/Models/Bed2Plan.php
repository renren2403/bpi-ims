<?php
#Bed2Plan.php
namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Bed2Plan extends Model
{
    use HasFactory;

    protected $table = 'bed2_plans';

    public const MODE_CUMULATIVE = 'cumulative';

    public const MODE_MAINTAINED = 'maintained';

    protected static function booted(): void
    {
        static::creating(function (self $plan): void {
            if ($plan->fund_source_id === null) {
                $plan->fund_source_id = FundSource::defaultId();
            }
        });
    }

    protected $fillable = [
        'operating_unit_id',
        'pap_id',
        'performance_indicator_id',
        'year',
        'fund_source_id',
        'annual_target',
        'target_mode',
        'q1_target',
        'q2_target',
        'q3_target',
        'q4_target',
        'm1_target',
        'm2_target',
        'm3_target',
        'm4_target',
        'm5_target',
        'm6_target',
        'm7_target',
        'm8_target',
        'm9_target',
        'm10_target',
        'm11_target',
        'm12_target',
        'status',
        'baseline_version',
        'original_annual_target',
        'remarks',
        'submitted_by',
        'head_approved_by',
        'pmo_approved_by',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'baseline_version' => 'integer',
            'original_annual_target' => 'decimal:2',
            'annual_target' => 'decimal:2',
            'q1_target' => 'decimal:2',
            'q2_target' => 'decimal:2',
            'q3_target' => 'decimal:2',
            'q4_target' => 'decimal:2',
            'm1_target' => 'decimal:2',
            'm2_target' => 'decimal:2',
            'm3_target' => 'decimal:2',
            'm4_target' => 'decimal:2',
            'm5_target' => 'decimal:2',
            'm6_target' => 'decimal:2',
            'm7_target' => 'decimal:2',
            'm8_target' => 'decimal:2',
            'm9_target' => 'decimal:2',
            'm10_target' => 'decimal:2',
            'm11_target' => 'decimal:2',
            'm12_target' => 'decimal:2',
        ];
    }

    public function operatingUnit(): BelongsTo
    {
        return $this->belongsTo(OperatingUnit::class);
    }

    public function pap(): BelongsTo
    {
        return $this->belongsTo(PAP::class);
    }

    public function performanceIndicator(): BelongsTo
    {
        return $this->belongsTo(PerformanceIndicator::class);
    }

    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function headApprovedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'head_approved_by');
    }

    public function pmoApprovedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pmo_approved_by');
    }

    public function monthlyReportItems(): HasMany
    {
        return $this->hasMany(MonthlyReportItem::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Bed2PlanComment::class);
    }

    public function amendments(): HasMany
    {
        return $this->hasMany(Bed2PlanAmendment::class)
            ->orderByDesc('to_version')
            ->orderByDesc('id');
    }

    public function hasPendingAmendment(): bool
    {
        if ($this->relationLoaded('amendments')) {
            return $this->amendments->contains(fn (Bed2PlanAmendment $a): bool => $a->isOpen());
        }

        return $this->amendments()
            ->whereIn('status', [
                Bed2PlanAmendment::STATUS_PENDING_HEAD,
                Bed2PlanAmendment::STATUS_HEAD_ENDORSED,
            ])
            ->exists();
    }

    public function versionLabel(): string
    {
        return 'v'.max(1, (int) ($this->baseline_version ?? 1));
    }

    /**
     * Retrieve comments keyed by cell_key for quick lookup in views.
     *
     * @return Collection<string, Bed2PlanComment>
     */
    public function commentsByCell(): Collection
    {
        return $this->comments->keyBy('cell_key');
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isSubmittedToHead(): bool
    {
        return $this->status === 'submitted_to_head';
    }

    public function isHeadApproved(): bool
    {
        return $this->status === 'head_approved';
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    public function isReturned(): bool
    {
        return $this->status === 'returned';
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'returned']);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'draft' => 'Draft Plan',
            'submitted_to_head' => 'Pending Division Review',
            'head_approved' => 'Endorsed (Pending PMO)',
            'approved' => 'Approved Baseline',
            'returned' => 'Returned for Revision',
            default => ucfirst(str_replace('_', ' ', $this->status)),
        };
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            'draft' => 'bg-slate-100 text-slate-700 border-slate-200',
            'submitted_to_head' => 'bg-amber-50 text-amber-800 border-amber-200',
            'head_approved' => 'bg-indigo-50 text-indigo-800 border-indigo-200',
            'approved' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
            'returned' => 'bg-rose-50 text-rose-800 border-rose-200',
            default => 'bg-slate-50 text-slate-700 border-slate-200',
        };
    }

    /**
     * Compute sum of all 12 monthly targets.
     */
    public function monthlySum(): float
    {
        return (float) (
            $this->m1_target + $this->m2_target + $this->m3_target +
            $this->m4_target + $this->m5_target + $this->m6_target +
            $this->m7_target + $this->m8_target + $this->m9_target +
            $this->m10_target + $this->m11_target + $this->m12_target
        );
    }

    /**
     * Calculate variance between annual target and sum of monthly milestone allocations.
     * Positive = under-allocated (annual > sum)
     * Negative = over-allocated (annual < sum)
     */
    public function balanceVariance(): float
    {
        return round((float) $this->annual_target - $this->monthlySum(), 2);
    }

    /**
     * Calculate Q1-Q4 targets from m1..m12 according to cumulative vs maintained mode.
     *
     * @param  array<string, float>  $mTargets
     * @return array{q1_target: float, q2_target: float, q3_target: float, q4_target: float}
     */
    public static function computeQuarterTargets(array $mTargets, string $targetMode = self::MODE_CUMULATIVE): array
    {
        $m = static fn (int $idx): float => (float) ($mTargets["m{$idx}_target"] ?? 0);

        if ($targetMode === self::MODE_MAINTAINED) {
            return [
                'q1_target' => max($m(1), $m(2), $m(3)),
                'q2_target' => max($m(4), $m(5), $m(6)),
                'q3_target' => max($m(7), $m(8), $m(9)),
                'q4_target' => max($m(10), $m(11), $m(12)),
            ];
        }

        return [
            'q1_target' => $m(1) + $m(2) + $m(3),
            'q2_target' => $m(4) + $m(5) + $m(6),
            'q3_target' => $m(7) + $m(8) + $m(9),
            'q4_target' => $m(10) + $m(11) + $m(12),
        ];
    }

    /**
     * Check whether this indicator follows a continuous maintained/recurring target
     * (every month or quarter carries the same non-cumulative commitment as annual_target).
     */
    public function isMaintainedTarget(): bool
    {
        if ($this->target_mode === self::MODE_MAINTAINED) {
            return true;
        }

        return $this->matchesMaintainedPattern();
    }

    /**
     * Detect whether monthly/quarterly targets follow the recurring/maintained pattern.
     */
    public function matchesMaintainedPattern(): bool
    {
        $annual = (float) $this->annual_target;
        if ($annual <= 0) {
            return false;
        }

        $months = [
            (float) $this->m1_target, (float) $this->m2_target, (float) $this->m3_target,
            (float) $this->m4_target, (float) $this->m5_target, (float) $this->m6_target,
            (float) $this->m7_target, (float) $this->m8_target, (float) $this->m9_target,
            (float) $this->m10_target, (float) $this->m11_target, (float) $this->m12_target,
        ];

        $allMonthsMatchAnnual = collect($months)->every(
            fn (float $val): bool => abs($val - $annual) < 0.01
        );

        if ($allMonthsMatchAnnual) {
            return true;
        }

        $quarters = [
            (float) $this->q1_target, (float) $this->q2_target,
            (float) $this->q3_target, (float) $this->q4_target,
        ];

        return collect($quarters)->every(fn (float $val): bool => abs($val - $annual) < 0.01)
            && collect($months)->every(fn (float $val): bool => abs($val) < 0.01 || abs($val - $annual) < 0.01);
    }

    /**
     * Check if monthly milestone targets strictly balance against the annual commitment
     * (either cumulative sum matches annual target, or valid recurring/maintained allocation).
     */
    public function isBalanced(): bool
    {
        $annual = (float) $this->annual_target;

        if ($this->target_mode === self::MODE_MAINTAINED) {
            if ($annual <= 0) {
                return abs($this->monthlySum()) < 0.01;
            }

            $months = [
                (float) $this->m1_target, (float) $this->m2_target, (float) $this->m3_target,
                (float) $this->m4_target, (float) $this->m5_target, (float) $this->m6_target,
                (float) $this->m7_target, (float) $this->m8_target, (float) $this->m9_target,
                (float) $this->m10_target, (float) $this->m11_target, (float) $this->m12_target,
            ];

            $hasScheduledMonth = collect($months)->contains(fn (float $val): bool => abs($val - $annual) < 0.01);
            $allWithinTarget = collect($months)->every(fn (float $val): bool => abs($val) < 0.01 || abs($val - $annual) < 0.01);

            return $hasScheduledMonth && $allWithinTarget;
        }

        return $this->matchesMaintainedPattern() || abs($this->balanceVariance()) < 0.01;
    }

    public function fundSource(): BelongsTo
    {
        return $this->belongsTo(FundSource::class);
    }

    /**
     * Count distinct BED-2 submissions (Operating Unit + Fiscal Year + Fund Source) for a query.
     *
     * @param  string|array<int, string>|null  $status
     */
    public static function countWholeSubmissions(Builder $query, string|array|null $status = null): int
    {
        $cloned = clone $query;

        if (is_array($status)) {
            $cloned->whereIn('status', $status);
        } elseif ($status !== null) {
            $cloned->where('status', $status);
        }

        return $cloned->select(['operating_unit_id', 'year', 'fund_source_id'])
            ->distinct()
            ->get()
            ->count();
    }
}
