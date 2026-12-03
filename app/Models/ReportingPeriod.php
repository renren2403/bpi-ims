<?php

// ReportingPeriod.php

namespace App\Models;

use App\Mail\WorkflowAlertMail;
use App\Mail\WorkflowNotifier;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Throwable;

class ReportingPeriod extends Model
{
    protected $fillable = ['year', 'month', 'name', 'window_start', 'window_end', 'is_active', 'status', 'remarks'];

    protected $casts = ['window_start' => 'datetime', 'window_end' => 'datetime', 'is_active' => 'boolean'];

    public function monthlyReports(): HasMany
    {
        return $this->hasMany(MonthlyReport::class);
    }

    /**
     * Check whether the given timestamp falls inside [window_start, window_end].
     */
    public function isWithinWindow(?CarbonInterface $at = null): bool
    {
        $now = $at ?? now();

        if ($this->window_start !== null && $now->lt($this->window_start)) {
            return false;
        }

        if ($this->window_end !== null && $now->gt($this->window_end)) {
            return false;
        }

        return true;
    }

    /**
     * Check whether the period is open AND within its configured start/end timestamps.
     */
    public function isCurrentlyOpen(?CarbonInterface $at = null): bool
    {
        return $this->status === 'open' && $this->isWithinWindow($at);
    }

    /**
     * Synchronize upcoming -> open and open/upcoming -> closed transitions against window_start/window_end.
     *
     * @return array{opened: int, closed: int, reverted_to_upcoming: int, notified_recipients: int}
     */
    public static function syncWindowStatuses(?CarbonInterface $at = null, bool $notifyOnAutoOpen = false): array
    {
        $now = $at ?? now();
        $closedCount = 0;
        $openedCount = 0;
        $revertedCount = 0;
        $notifiedRecipients = 0;

        // 1. Auto-close any upcoming/open periods whose window_end has elapsed.
        $expiredPeriods = static::query()
            ->whereIn('status', ['open', 'upcoming'])
            ->whereNotNull('window_end')
            ->where('window_end', '<', $now)
            ->get();

        foreach ($expiredPeriods as $period) {
            $oldStatus = $period->status;
            $period->update([
                'status' => 'closed',
                'is_active' => false,
            ]);
            $closedCount++;

            try {
                AuditLog::record(
                    action: 'reporting_period.auto_closed',
                    auditable: $period,
                    oldValues: ['status' => $oldStatus],
                    newValues: ['status' => 'closed', 'window_end' => $period->window_end?->toDateTimeString()]
                );
            } catch (Throwable $e) {
                report($e);
            }
        }

        // 2. Revert any 'open' period whose window_start is still in the future back to 'upcoming'.
        $prematureOpenPeriods = static::query()
            ->where('status', 'open')
            ->whereNotNull('window_start')
            ->where('window_start', '>', $now)
            ->get();

        foreach ($prematureOpenPeriods as $period) {
            $period->update([
                'status' => 'upcoming',
                'is_active' => false,
            ]);
            $revertedCount++;

            try {
                AuditLog::record(
                    action: 'reporting_period.auto_reverted_upcoming',
                    auditable: $period,
                    oldValues: ['status' => 'open'],
                    newValues: ['status' => 'upcoming', 'window_start' => $period->window_start?->toDateTimeString()]
                );
            } catch (Throwable $e) {
                report($e);
            }
        }

        // 3. Auto-open any 'upcoming' periods whose window_start has arrived and window_end has not passed.
        $dueUpcomingPeriods = static::query()
            ->where('status', 'upcoming')
            ->whereNotNull('window_start')
            ->where('window_start', '<=', $now)
            ->where(function ($query) use ($now): void {
                $query->whereNull('window_end')
                    ->orWhere('window_end', '>=', $now);
            })
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->get();

        $hasActivePeriod = static::query()->where('is_active', true)->exists();

        foreach ($dueUpcomingPeriods as $period) {
            $activate = ! $hasActivePeriod;
            $period->update([
                'status' => 'open',
                'is_active' => $activate || $period->is_active,
            ]);
            if ($activate) {
                $hasActivePeriod = true;
            }
            $openedCount++;

            try {
                AuditLog::record(
                    action: 'reporting_period.auto_opened',
                    auditable: $period,
                    oldValues: ['status' => 'upcoming'],
                    newValues: ['status' => 'open', 'is_active' => (bool) $period->is_active]
                );
            } catch (Throwable $e) {
                report($e);
            }

            if ($notifyOnAutoOpen) {
                $notifiedRecipients += static::broadcastScheduleNotification($period, isReminder: false);
            }
        }

        return [
            'opened' => $openedCount,
            'closed' => $closedCount,
            'reverted_to_upcoming' => $revertedCount,
            'notified_recipients' => $notifiedRecipients,
        ];
    }

    /**
     * Broadcast an open-window notice or reminder to all active Division Heads and Encoders.
     */
    public static function broadcastScheduleNotification(self $period, bool $isReminder): int
    {
        $recipients = WorkflowNotifier::allDivisionHeadsAndEncodersEmails();
        if (empty($recipients)) {
            return 0;
        }

        $startLabel = $period->window_start ? $period->window_start->format('M d, Y g:i A') : 'Immediate';
        $endLabel = $period->window_end ? $period->window_end->format('M d, Y g:i A') : 'Until Closed';
        $monthName = date('F', mktime(0, 0, 0, (int) $period->month, 1));
        $monthLabel = "{$monthName} {$period->year}";
        $reportsUrl = route('monthly-reports.index', ['year' => $period->year, 'month' => $period->month]);

        $details = [
            'Reporting Cycle' => $period->name,
            'Period Covered' => $monthLabel,
            'Submission Window' => "{$startLabel} to {$endLabel}",
        ];
        if (! empty($period->remarks)) {
            $details['PMO Advisory'] = trim((string) $period->remarks);
        }

        if ($isReminder) {
            $subjectLine = "[BPI-IPMS Reminder] {$period->name} — Monthly Accomplishment Submission Due ({$monthLabel})";
            $heading = "Reminder: {$monthLabel} Monthly Accomplishment Submission";
            $intro = "This is a reminder from PMO to encode, review, and submit your Operating Unit's {$monthLabel} Monthly Physical Accomplishment Report (including Root Cause Analysis for items below 100% and Means of Verification) before the submission deadline.";
            $eventKey = 'reporting_period.reminder';
        } else {
            $subjectLine = "[BPI-IPMS Notice] {$period->name} Is Now Open for Monthly Reporting ({$monthLabel})";
            $heading = "{$period->name} Now Open for Monthly Reporting";
            $intro = "PMO has opened the {$period->name} ({$monthLabel}) reporting window. Division Encoders may now encode monthly accomplishments and Division Chiefs may endorse submissions to PMO.";
            $eventKey = 'reporting_period.opened';
        }

        WorkflowNotifier::send(
            $recipients,
            new WorkflowAlertMail(
                subjectLine: $subjectLine,
                heading: $heading,
                intro: $intro,
                details: $details,
                closingText: 'Please ensure your division submission is finalized and endorsed to PMO prior to window cutoff.',
                actionLabel: 'Open Monthly Accomplishment Sheet',
                actionUrl: $reportsUrl,
                eventKey: $eventKey
            )
        );

        return count($recipients);
    }
}
