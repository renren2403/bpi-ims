<?php
#SendReportingDeadlineReminders.php
namespace App\Console\Commands;

use App\Mail\WorkflowAlertMail;
use App\Mail\WorkflowNotifier;
use App\Models\AuditLog;
use App\Models\Bed2Plan;
use App\Models\FundSource;
use App\Models\MonthlyReport;
use App\Models\OperatingUnit;
use App\Models\ReportingPeriod;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Throwable;

class SendReportingDeadlineReminders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'reporting-periods:remind
        {--hours=48 : Send reminders for open periods closing within this many hours}
        {--dry-run : Preview pending operating units without sending emails}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Dispatch targeted deadline reminders to operating units with pending monthly reports';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $hours = max(1, (int) $this->option('hours'));
        $dryRun = (bool) $this->option('dry-run');
        $windowBucket = "{$hours}h";

        ReportingPeriod::syncWindowStatuses(notifyOnAutoOpen: false);

        $now = now();
        $cutoff = $now->copy()->addHours($hours);

        $duePeriods = ReportingPeriod::query()
            ->where('status', 'open')
            ->whereNotNull('window_end')
            ->where('window_end', '>', $now)
            ->where('window_end', '<=', $cutoff)
            ->orderBy('window_end')
            ->get();

        if ($duePeriods->isEmpty()) {
            $this->info("No open reporting periods closing within {$hours} hour(s).");

            return self::SUCCESS;
        }

        $coveredOus = OperatingUnit::coveredForReporting()
            ->where('is_active', true)
            ->orderBy('code')
            ->get();

        $totalNotifiedOus = 0;
        $totalRecipients = 0;

        foreach ($duePeriods as $period) {
            $approvedPlansByOu = Bed2Plan::query()
                ->with('fundSource')
                ->where('year', $period->year)
                ->where('status', 'approved')
                ->get()
                ->groupBy('operating_unit_id');

            $submittedByOu = MonthlyReport::query()
                ->where('year', $period->year)
                ->where('month', $period->month)
                ->whereIn('status', ['submitted', 'evaluated'])
                ->get()
                ->groupBy('operating_unit_id')
                ->map(fn (Collection $rows): array => $rows->pluck('fund_source_id')->filter()->map(fn (mixed $id): int => (int) $id)->unique()->all());

            $existingReminderLogs = AuditLog::query()
                ->where('action', 'reporting_period.auto_reminder')
                ->where('auditable_type', ReportingPeriod::class)
                ->where('auditable_id', $period->id)
                ->get();

            foreach ($coveredOus as $ou) {
                /** @var Collection<int, Bed2Plan> $ouPlans */
                $ouPlans = $approvedPlansByOu->get($ou->id, collect());
                if ($ouPlans->isEmpty()) {
                    continue;
                }

                $requiredFundSources = $ouPlans
                    ->filter(fn (Bed2Plan $plan): bool => $plan->fund_source_id !== null)
                    ->unique('fund_source_id');

                $submittedFsIds = $submittedByOu->get($ou->id, []);
                $missingFundSources = $requiredFundSources->filter(
                    fn (Bed2Plan $plan): bool => ! in_array((int) $plan->fund_source_id, $submittedFsIds, true)
                );

                if ($missingFundSources->isEmpty()) {
                    continue;
                }

                $alreadySent = $existingReminderLogs->contains(function (AuditLog $log) use ($ou, $windowBucket): bool {
                    $values = $log->new_values ?? [];

                    return (int) ($values['operating_unit_id'] ?? 0) === (int) $ou->id
                        && ($values['window_bucket'] ?? null) === $windowBucket;
                });

                if ($alreadySent) {
                    continue;
                }

                $recipients = WorkflowNotifier::mergeRecipients(
                    WorkflowNotifier::encoderEmails($ou),
                    WorkflowNotifier::divisionChiefEmails($ou),
                );

                if (empty($recipients)) {
                    continue;
                }

                $missingCodes = $missingFundSources
                    ->map(fn (Bed2Plan $plan): string => $plan->fundSource?->code ?? FundSource::DEFAULT_CODE)
                    ->unique()
                    ->values()
                    ->all();
                $missingSummary = implode(', ', $missingCodes);
                $hoursLeft = max(1, (int) ceil($now->diffInMinutes($period->window_end, false) / 60));

                if ($dryRun) {
                    $this->line(sprintf(
                        '[DRY-RUN] %s (%s) — Period: %s | Pending Funds: %s | Recipients: %d',
                        $ou->name,
                        $ou->code,
                        $period->name,
                        $missingSummary,
                        count($recipients)
                    ));
                    $totalNotifiedOus++;
                    $totalRecipients += count($recipients);

                    continue;
                }

                $monthName = date('F', mktime(0, 0, 0, (int) $period->month, 1));
                $monthLabel = "{$monthName} {$period->year}";
                $cutoffLabel = $period->window_end->format('M d, Y g:i A');

                WorkflowNotifier::send(
                    $recipients,
                    new WorkflowAlertMail(
                        subjectLine: "[BPI-IPMS Deadline Alert] {$period->name} closes in ~{$hoursLeft}h ({$ou->code})",
                        heading: "Urgent: {$monthLabel} Submission Window Closing Soon",
                        intro: "The {$period->name} ({$monthLabel}) monthly reporting window will close on {$cutoffLabel}. Your Operating Unit still has pending monthly accomplishment submissions under the funding source(s) listed below.",
                        details: [
                            'Operating Unit' => "{$ou->name} ({$ou->code})",
                            'Reporting Cycle' => $period->name,
                            'Pending Funding Sources' => $missingSummary,
                            'Submission Cutoff' => $cutoffLabel,
                        ],
                        closingText: 'Please encode your monthly actuals, upload Means of Verification, and endorse to PMO before the window locks automatically.',
                        actionLabel: 'Open Monthly Accomplishment Sheet',
                        actionUrl: route('monthly-reports.index', [
                            'year' => $period->year,
                            'month' => $period->month,
                            'operating_unit_id' => $ou->id,
                        ]),
                        eventKey: 'reporting_period.auto_reminder'
                    )
                );

                try {
                    AuditLog::record(
                        action: 'reporting_period.auto_reminder',
                        auditable: $period,
                        newValues: [
                            'operating_unit_id' => $ou->id,
                            'operating_unit_code' => $ou->code,
                            'window_bucket' => $windowBucket,
                            'pending_fund_sources' => $missingCodes,
                            'recipients_count' => count($recipients),
                        ]
                    );
                } catch (Throwable $e) {
                    report($e);
                }

                $totalNotifiedOus++;
                $totalRecipients += count($recipients);
            }
        }

        $verb = $dryRun ? 'Previewed' : 'Dispatched';
        $this->info("{$verb} deadline reminders ({$windowBucket}): {$totalNotifiedOus} OU(s), {$totalRecipients} recipient(s).");

        return self::SUCCESS;
    }
}
