<?php
#FundSourceController.php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\FundSource;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class FundSourceController extends Controller
{
    /**
     * Authorize PMO Governance access for funding sources.
     */
    private function authorizeAccess(): void
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user || (! $user->hasAnyRole(['superadmin', 'admin', 'evaluator']) && ! $user->can('fund_sources.manage'))) {
            abort(403, 'Unauthorized. Only Administrators or PMO Evaluators may manage funding sources.');
        }
    }

    /**
     * Display a listing of funding sources.
     */
    public function index(Request $request): View
    {
        $this->authorizeAccess();

        $query = FundSource::query()->withCount(['bed2Plans', 'monthlyReports']);

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search): void {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('is_active', $request->input('status') === 'active');
        }

        $fundSources = $query
            ->orderByDesc('is_active')
            ->orderBy('code')
            ->paginate(15)
            ->withQueryString();

        $totalCount = FundSource::count();
        $activeCount = FundSource::where('is_active', true)->count();
        $inactiveCount = FundSource::where('is_active', false)->count();

        return view('admin.fund-sources.index', compact(
            'fundSources',
            'totalCount',
            'activeCount',
            'inactiveCount'
        ));
    }

    /**
     * Store a newly created funding source.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorizeAccess();

        $request->merge([
            'code' => strtoupper(trim((string) $request->input('code'))),
        ]);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'unique:fund_sources,code'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $fundSource = FundSource::create([
            'code' => $validated['code'],
            'name' => trim($validated['name']),
            'description' => isset($validated['description']) ? trim($validated['description']) : null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        try {
            AuditLog::record(
                action: 'fund_source.created',
                auditable: $fundSource,
                newValues: [
                    'code' => $fundSource->code,
                    'name' => $fundSource->name,
                    'description' => $fundSource->description,
                    'is_active' => $fundSource->is_active,
                ],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        return redirect()->route('admin.fund-sources.index')
            ->with('status', "Funding source [{$fundSource->code}] created successfully.");
    }

    /**
     * Update an existing funding source.
     */
    public function update(Request $request, FundSource $fundSource): RedirectResponse
    {
        $this->authorizeAccess();

        $request->merge([
            'code' => strtoupper(trim((string) $request->input('code'))),
        ]);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', Rule::unique('fund_sources', 'code')->ignore($fundSource->id)],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $oldValues = [
            'code' => $fundSource->code,
            'name' => $fundSource->name,
            'description' => $fundSource->description,
            'is_active' => $fundSource->is_active,
        ];

        $fundSource->update([
            'code' => $validated['code'],
            'name' => trim($validated['name']),
            'description' => isset($validated['description']) ? trim($validated['description']) : null,
            'is_active' => $request->boolean('is_active', $fundSource->is_active),
        ]);

        try {
            AuditLog::record(
                action: 'fund_source.updated',
                auditable: $fundSource,
                oldValues: $oldValues,
                newValues: [
                    'code' => $fundSource->code,
                    'name' => $fundSource->name,
                    'description' => $fundSource->description,
                    'is_active' => $fundSource->is_active,
                ],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        return redirect()->route('admin.fund-sources.index')
            ->with('status', "Funding source [{$fundSource->code}] updated successfully.");
    }

    /**
     * Toggle active status of a funding source.
     */
    public function toggleStatus(FundSource $fundSource): RedirectResponse
    {
        $this->authorizeAccess();

        $fundSource->update([
            'is_active' => ! $fundSource->is_active,
        ]);

        $stateLabel = $fundSource->is_active ? 'activated' : 'deactivated';

        try {
            AuditLog::record(
                action: 'fund_source.toggled',
                auditable: $fundSource,
                oldValues: ['is_active' => ! $fundSource->is_active],
                newValues: ['is_active' => $fundSource->is_active],
                request: request()
            );
        } catch (Throwable $e) {
            report($e);
        }

        return redirect()->route('admin.fund-sources.index')
            ->with('status', "Funding source [{$fundSource->code}] {$stateLabel}.");
    }

    /**
     * Delete an unused funding source.
     */
    public function destroy(FundSource $fundSource): RedirectResponse
    {
        $this->authorizeAccess();

        if ($fundSource->bed2Plans()->exists() || $fundSource->monthlyReports()->exists()) {
            return redirect()->route('admin.fund-sources.index')
                ->withErrors(['delete' => "Cannot delete [{$fundSource->code}] because it is already linked to existing BED-2 plans or monthly reports. Deactivate it instead."]);
        }

        $oldValues = [
            'id' => $fundSource->id,
            'code' => $fundSource->code,
            'name' => $fundSource->name,
        ];
        $code = $fundSource->code;

        try {
            AuditLog::record(
                action: 'fund_source.deleted',
                auditable: $fundSource,
                oldValues: $oldValues,
                request: request()
            );
        } catch (Throwable $e) {
            report($e);
        }

        $fundSource->delete();

        return redirect()->route('admin.fund-sources.index')
            ->with('status', "Funding source [{$code}] deleted successfully.");
    }
}
