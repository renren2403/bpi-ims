<?php
#ReportingPeriodController.php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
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

        ReportingPeriod::syncWindowStatuses();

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

        if ($validated['status'] === 'open') {
            $start = Carbon::parse($validated['window_start']);
            $end = Carbon::parse($validated['window_end']);
            $now = now();
            if ($end->lt($now)) {
                return back()->withInput()->withErrors([
                    'window_end' => 'Cannot set status to Open when Window End is already in the past. Adjust Window End or set status to Closed.',
                ]);
            }
            if ($start->gt($now)) {
                return back()->withInput()->withErrors([
                    'window_start' => 'Cannot set status to Open before Window Start has begun. Use Upcoming for future schedules or set Window Start to now or earlier.',
                ]);
            }
        }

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

        try {
            AuditLog::record(
                action: 'reporting_period.created',
                auditable: $period,
                newValues: $this->snapshotPeriod($period),
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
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

        if ($validated['status'] === 'open') {
            $start = Carbon::parse($validated['window_start']);
            $end = Carbon::parse($validated['window_end']);
            $now = now();
            if ($end->lt($now)) {
                return back()->withInput()->withErrors([
                    'window_end' => 'Cannot set status to Open when Window End is already in the past. Adjust Window End or set status to Closed.',
                ]);
            }
            if ($start->gt($now)) {
                return back()->withInput()->withErrors([
                    'window_start' => 'Cannot set status to Open before Window Start has begun. Use Upcoming for future schedules or set Window Start to now or earlier.',
                ]);
            }
        }

        $isActive = $request->boolean('is_active');

        if ($isActive && ! $reportingPeriod->is_active) {
            ReportingPeriod::where('id', '!=', $reportingPeriod->id)
                ->where('is_active', true)
                ->update(['is_active' => false]);
        }

        $previousStatus = $reportingPeriod->status;
        $oldSnapshot = $this->snapshotPeriod($reportingPeriod);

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
        $reportingPeriod->refresh();

        try {
            AuditLog::record(
                action: 'reporting_period.updated',
                auditable: $reportingPeriod,
                oldValues: $oldSnapshot,
                newValues: $this->snapshotPeriod($reportingPeriod),
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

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

    public function toggleActive(Request $request, ReportingPeriod $reportingPeriod): RedirectResponse
    {
        $this->authorizeAccess();

        $oldSnapshot = [
            'is_active' => (bool) $reportingPeriod->is_active,
            'status' => $reportingPeriod->status,
        ];

        if ($reportingPeriod->is_active) {
            $reportingPeriod->update([
                'is_active' => false,
                'status' => 'closed',
            ]);
            $message = "Reporting cycle '{$reportingPeriod->name}' was deactivated and locked.";
        } else {
            $now = now();
            if ($reportingPeriod->window_end && $now->gt($reportingPeriod->window_end)) {
                return redirect()->route('admin.reporting-periods.index')
                    ->withErrors(['error' => "Cannot open '{$reportingPeriod->name}' because its deadline ({$reportingPeriod->window_end->format('M d, Y g:i A')}) has already passed. Edit the window dates first."]);
            }
            if ($reportingPeriod->window_start && $now->lt($reportingPeriod->window_start)) {
                return redirect()->route('admin.reporting-periods.index')
                    ->withErrors(['error' => "Cannot open '{$reportingPeriod->name}' before its scheduled start ({$reportingPeriod->window_start->format('M d, Y g:i A')}). Edit Window Start to open immediately."]);
            }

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

        try {
            AuditLog::record(
                action: 'reporting_period.status_toggled',
                auditable: $reportingPeriod,
                oldValues: $oldSnapshot,
                newValues: [
                    'is_active' => (bool) $reportingPeriod->is_active,
                    'status' => $reportingPeriod->status,
                ],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        return redirect()->route('admin.reporting-periods.index')->with('status', $message);
    }

    /**
     * Manually broadcast a monthly reporting reminder email to all active OU Heads and Encoders.
     */
    public function notifyDivisions(Request $request, ReportingPeriod $reportingPeriod): RedirectResponse
    {
        $this->authorizeAccess();

        ReportingPeriod::syncWindowStatuses();
        $reportingPeriod->refresh();

        if (! $reportingPeriod->isCurrentlyOpen()) {
            return back()->withErrors(['error' => 'Only an open reporting period within its active submission window can send reminders to divisions.']);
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

    public function destroy(Request $request, ReportingPeriod $reportingPeriod)
    {
        $this->authorizeAccess();

        if ($reportingPeriod->monthlyReports()->exists()) {
            return redirect()->route('admin.reporting-periods.index')
                ->withErrors(['error' => 'Cannot delete this reporting cycle because it already contains linked division monthly accomplishment submissions.']);
        }

        $oldSnapshot = $this->snapshotPeriod($reportingPeriod);
        $name = $reportingPeriod->name;
        $reportingPeriod->delete();

        try {
            AuditLog::record(
                action: 'reporting_period.deleted',
                auditable: $reportingPeriod,
                oldValues: $oldSnapshot,
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        return redirect()->route('admin.reporting-periods.index')
            ->with('status', "Reporting cycle '{$name}' has been deleted.");
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshotPeriod(ReportingPeriod $period): array
    {
        return [
            'year' => (int) $period->year,
            'month' => (int) $period->month,
            'name' => $period->name,
            'status' => $period->status,
            'is_active' => (bool) $period->is_active,
            'window_start' => $period->window_start?->toDateTimeString(),
            'window_end' => $period->window_end?->toDateTimeString(),
            'remarks' => $period->remarks,
        ];
    }

    private function broadcastPeriodNotification(ReportingPeriod $period, bool $isReminder): int
    {
        return ReportingPeriod::broadcastScheduleNotification($period, $isReminder);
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
