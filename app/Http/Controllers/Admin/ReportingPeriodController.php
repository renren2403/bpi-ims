<?php
//ReportingPeriodController.php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\WorkflowAlertMail;
use App\Mail\WorkflowNotifier;
use App\Models\AuditLog;
use App\Models\ReportingPeriod;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Throwable;

class ReportingPeriodController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeAccess();

        $query = ReportingPeriod::withCount('monthlyReports')
            ->orderByDesc('year')
            ->orderByDesc('month');

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($year = $request->input('year')) {
            $query->where('year', $year);
        }

        $periods = $query->paginate(12)->withQueryString();

        $activePeriod = ReportingPeriod::where('is_active', true)->first();
        $totalCount = ReportingPeriod::count();
        $openCount = ReportingPeriod::where('status', 'open')->count();
        $upcomingCount = ReportingPeriod::where('status', 'upcoming')->count();
        $closedCount = ReportingPeriod::where('status', 'closed')->count();

        // Available distinct years for filter
        $availableYears = ReportingPeriod::select('year')->distinct()->orderByDesc('year')->pluck('year');
        if ($availableYears->isEmpty()) {
            $availableYears = collect([(int) date('Y'), (int) date('Y') - 1]);
        }

        return view('admin.reporting-periods.index', compact(
            'periods',
            'activePeriod',
            'totalCount',
            'openCount',
            'upcomingCount',
            'closedCount',
            'availableYears'
        ));
    }

    public function store(Request $request)
    {
        $this->authorizeAccess();

        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2020', 'max:2050'],
            'month' => [
                'required',
                'integer',
                'min:1',
                'max:12',
                Rule::unique('reporting_periods')->where(function ($query) use ($request) {
                    return $query->where('year', $request->input('year'));
                }),
            ],
            'name' => ['required', 'string', 'max:255'],
            'window_start' => ['required', 'date'],
            'window_end' => ['required', 'date', 'after:window_start'],
            'status' => ['required', 'in:upcoming,open,closed'],
            'is_active' => ['nullable'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $isActive = $request->boolean('is_active');

        // Only one reporting period can be active at any given time
        if ($isActive) {
            ReportingPeriod::where('is_active', true)->update(['is_active' => false]);
        }

        $period = ReportingPeriod::create([
            'year' => $validated['year'],
            'month' => $validated['month'],
            'name' => $validated['name'],
            'window_start' => $validated['window_start'],
            'window_end' => $validated['window_end'],
            'is_active' => $isActive,
            'status' => $validated['status'],
            'remarks' => $validated['remarks'] ?? null,
        ]);

        $sentCount = 0;
        $shouldBroadcast = $period->status === 'open'
            && (! $request->has('notify_divisions') || $request->boolean('notify_divisions'));
        if ($shouldBroadcast) {
            $sentCount = $this->broadcastPeriodNotification($period, isReminder: false);
        }

        $statusMsg = 'Reporting cycle period created successfully!';
        if ($sentCount > 0) {
            $statusMsg .= " Cycle opening notice sent to {$sentCount} OU Head(s) & Encoder(s).";
        }

        return redirect()->route('admin.reporting-periods.index')
            ->with('status', $statusMsg);
    }

    public function update(Request $request, ReportingPeriod $reportingPeriod)
    {
        $this->authorizeAccess();

        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2020', 'max:2050'],
            'month' => [
                'required',
                'integer',
                'min:1',
                'max:12',
                Rule::unique('reporting_periods')
                    ->where(function ($query) use ($request) {
                        return $query->where('year', $request->input('year'));
                    })
                    ->ignore($reportingPeriod->id),
            ],
            'name' => ['required', 'string', 'max:255'],
            'window_start' => ['required', 'date'],
            'window_end' => ['required', 'date', 'after:window_start'],
            'status' => ['required', 'in:upcoming,open,closed'],
            'is_active' => ['nullable'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $isActive = $request->boolean('is_active');

        if ($isActive && ! $reportingPeriod->is_active) {
            ReportingPeriod::where('id', '!=', $reportingPeriod->id)
                ->where('is_active', true)
                ->update(['is_active' => false]);
        }

        $previousStatus = $reportingPeriod->status;

        $reportingPeriod->update([
            'year' => $validated['year'],
            'month' => $validated['month'],
            'name' => $validated['name'],
            'window_start' => $validated['window_start'],
            'window_end' => $validated['window_end'],
            'is_active' => $isActive,
            'status' => $validated['status'],
            'remarks' => $validated['remarks'] ?? null,
        ]);

        $sentCount = 0;
        if ($previousStatus !== 'open' && $reportingPeriod->status === 'open') {
            $sentCount = $this->broadcastPeriodNotification($reportingPeriod, isReminder: false);
        }

        $statusMsg = "Reporting period '{$reportingPeriod->name}' updated successfully!";
        if ($sentCount > 0) {
            $statusMsg .= " Cycle opening notice sent to {$sentCount} OU Head(s) & Encoder(s).";
        }

        return redirect()->route('admin.reporting-periods.index')
            ->with('status', $statusMsg);
    }

    public function toggleActive(ReportingPeriod $reportingPeriod): RedirectResponse
    {
        $this->authorizeAccess();

        if ($reportingPeriod->is_active) {
            $reportingPeriod->update([
                'is_active' => false,
                'status' => 'closed',
            ]);
            $message = "Reporting cycle '{$reportingPeriod->name}' was deactivated and locked.";
        } else {
            ReportingPeriod::where('id', '!=', $reportingPeriod->id)
                ->where('is_active', true)
                ->update(['is_active' => false]);

            $reportingPeriod->update([
                'is_active' => true,
                'status' => 'open',
            ]);
            $sentCount = $this->broadcastPeriodNotification($reportingPeriod, isReminder: false);
            $message = "Reporting cycle '{$reportingPeriod->name}' is now the official ACTIVE submission cycle!";
            if ($sentCount > 0) {
                $message .= " Opening notice sent to {$sentCount} OU Head(s) & Encoder(s).";
            }
        }

        return redirect()->route('admin.reporting-periods.index')->with('status', $message);
    }

    /**
     * Manually broadcast a monthly reporting reminder email to all active OU Heads and Encoders.
     */
    public function notifyDivisions(Request $request, ReportingPeriod $reportingPeriod): RedirectResponse
    {
        $this->authorizeAccess();

        if ($reportingPeriod->status !== 'open') {
            return back()->withErrors(['error' => 'Only an open reporting period can send submission reminders to divisions.']);
        }

        $sentCount = $this->broadcastPeriodNotification($reportingPeriod, isReminder: true);

        try {
            AuditLog::record(
                action: 'reporting_period.broadcast_notified',
                auditable: $reportingPeriod,
                newValues: ['recipient_count' => $sentCount, 'year' => $reportingPeriod->year, 'month' => $reportingPeriod->month],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        if ($sentCount === 0) {
            return back()->with('status', "No active approved OU Head or Encoder email addresses found for '{$reportingPeriod->name}'.");
        }

        return back()->with('status', "Monthly accomplishment reminder sent to {$sentCount} active OU Head(s) & Encoder(s) for '{$reportingPeriod->name}'.");
    }

    public function destroy(ReportingPeriod $reportingPeriod)
    {
        $this->authorizeAccess();

        if ($reportingPeriod->monthlyReports()->exists()) {
            return redirect()->route('admin.reporting-periods.index')
                ->withErrors(['error' => 'Cannot delete this reporting cycle because it already contains linked division monthly accomplishment submissions.']);
        }

        $name = $reportingPeriod->name;
        $reportingPeriod->delete();

        return redirect()->route('admin.reporting-periods.index')
            ->with('status', "Reporting cycle '{$name}' has been deleted.");
    }

    private function broadcastPeriodNotification(ReportingPeriod $period, bool $isReminder): int
    {
        $recipients = WorkflowNotifier::allDivisionHeadsAndEncodersEmails();
        if (empty($recipients)) {
            return 0;
        }

        $monthName = Carbon::create()->month((int) $period->month)->format('F');
        $startLabel = $period->window_start ? $period->window_start->format('M d, Y g:i A') : 'Immediate';
        $endLabel = $period->window_end ? $period->window_end->format('M d, Y g:i A') : 'Until Closed';

        $details = [
            'Reporting Cycle' => $period->name,
            'Period Covered' => "{$monthName} {$period->year}",
            'Submission Window' => "{$startLabel} to {$endLabel}",
        ];
        if (! empty($period->remarks)) {
            $details['PMO Advisory'] = trim((string) $period->remarks);
        }

        $subject = $isReminder
            ? "[BPI-IPMS Reminder] {$period->name} — Monthly Accomplishment Submission Due ({$monthName} {$period->year})"
            : "[BPI-IPMS Notice] {$period->name} Is Now Open for Monthly Reporting ({$monthName} {$period->year})";

        $heading = $isReminder
            ? "Reminder: {$monthName} {$period->year} Monthly Accomplishment Submission"
            : "{$period->name} Now Open for Monthly Reporting";

        $intro = $isReminder
            ? "This is a reminder from PMO to encode, review, and submit your Operating Unit's {$monthName} {$period->year} Monthly Physical Accomplishment Report (including Root Cause Analysis for items below 100% and Means of Verification) before the submission deadline."
            : "PMO has opened the {$period->name} ({$monthName} {$period->year}) reporting window. Division Encoders may now encode monthly accomplishments and Division Chiefs may endorse submissions to PMO.";

        WorkflowNotifier::send(
            $recipients,
            new WorkflowAlertMail(
                subjectLine: $subject,
                heading: $heading,
                intro: $intro,
                details: $details,
                closingText: 'Please ensure your division submission is finalized and endorsed to PMO prior to window cutoff.',
                actionLabel: 'Open Monthly Accomplishment Sheet',
                actionUrl: route('monthly-reports.index', ['year' => $period->year, 'month' => $period->month]),
                eventKey: $isReminder ? 'reporting_period.reminder' : 'reporting_period.opened'
            )
        );

        return count($recipients);
    }

    private function authorizeAccess(): void
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user || (! $user->can('reporting_periods.manage') && ! $user->hasAnyRole(['superadmin', 'admin', 'evaluator']))) {
            abort(403, 'Unauthorized access to Reporting Periods management.');
        }
    }
}
