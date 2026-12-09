<?php
#OperatingUnitController.php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\OperatingUnit;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Throwable;

class OperatingUnitController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeAccess();

        $query = OperatingUnit::withCount(['users', 'monthlyReports']);
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%");
            });
        }
        if ($type = $request->input('type')) {
            $query->where('type', $type);
        }
        if ($request->has('status') && $request->input('status') !== '') {
            $query->where('is_active', $request->boolean('status'));
        }

        $sort = $request->input('sort');
        $direction = $request->input('direction') === 'desc' ? 'desc' : 'asc';

        if (in_array($sort, ['name', 'code'], true)) {
            $query->orderBy($sort, $direction)
                ->orderBy($sort === 'name' ? 'code' : 'name', $direction);
        } else {
            $query->latest();
            $sort = null;
            $direction = null;
        }

        $operatingUnits = $query->paginate(15)->withQueryString();
        $totalCount = OperatingUnit::count();
        $activeCount = OperatingUnit::where('is_active', true)->count();
        $inactiveCount = OperatingUnit::where('is_active', false)->count();
        // Merge standard types with any legacy stored values for the filter dropdown.
        $types = collect(OperatingUnit::TYPES)
            ->merge(OperatingUnit::query()->whereNotNull('type')->distinct()->pluck('type'))
            ->unique()
            ->values();

        return view('admin.operating-units.index', compact(
            'operatingUnits',
            'totalCount',
            'activeCount',
            'inactiveCount',
            'types',
            'sort',
            'direction'
        ));
    }

    public function create()
    {
        $this->authorizeAccess();

        $users = User::where('is_active', true)->orderBy('name')->get();
        $classificationTypes = OperatingUnit::TYPES;

        return view('admin.operating-units.create', compact('users', 'classificationTypes'));
    }

    public function store(Request $request)
    {
        $this->authorizeAccess();

        $validated = $this->validateOperatingUnit($request, true);
        $unit = OperatingUnit::create($validated);

        try {
            AuditLog::record(
                action: 'operating_unit.created',
                auditable: $unit,
                newValues: $this->snapshotOperatingUnit($unit),
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        return redirect()->route('admin.operating-units.index')
            ->with('status', "Operating Unit '{$validated['name']}' has been successfully created!");
    }

    public function edit(OperatingUnit $operatingUnit)
    {
        $this->authorizeAccess();

        $users = User::where('is_active', true)->orderBy('name')->get();
        $classificationTypes = OperatingUnit::TYPES;

        return view('admin.operating-units.edit', compact('operatingUnit', 'users', 'classificationTypes'));
    }

    public function update(Request $request, OperatingUnit $operatingUnit)
    {
        $this->authorizeAccess();

        $oldSnapshot = $this->snapshotOperatingUnit($operatingUnit);
        $validated = $this->validateOperatingUnit($request, false, $operatingUnit);
        $operatingUnit->update($validated);
        $operatingUnit->refresh();

        try {
            AuditLog::record(
                action: 'operating_unit.updated',
                auditable: $operatingUnit,
                oldValues: $oldSnapshot,
                newValues: $this->snapshotOperatingUnit($operatingUnit),
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        return redirect()->route('admin.operating-units.index')
            ->with('status', "Operating Unit '{$operatingUnit->name}' updated successfully!");
    }

    /**
     * Validate and normalize operating unit payload for creation or update.
     *
     * @return array<string, mixed>
     */
    private function validateOperatingUnit(Request $request, bool $defaultActive, ?OperatingUnit $operatingUnit = null): array
    {
        $this->normalizeCodeInput($request);

        $uniqueCodeRule = $operatingUnit !== null
            ? Rule::unique('operating_units', 'code')->ignore($operatingUnit->id)
            : 'unique:operating_units,code';

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:50', $uniqueCodeRule],
            'type' => ['nullable', 'string', Rule::in(OperatingUnit::TYPES)],
            'description' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
            'division_chief_id' => ['nullable', 'exists:users,id'],
            'reporting_officer_id' => ['nullable', 'exists:users,id'],
        ]);

        $validated['is_active'] = $request->boolean('is_active', $defaultActive);

        return $validated;
    }

    /**
     * Trim and uppercase the operating unit acronym before validation.
     */
    private function normalizeCodeInput(Request $request): void
    {
        $request->merge([
            'code' => mb_strtoupper(trim((string) $request->input('code'))),
        ]);
    }

    public function toggleStatus(Request $request, OperatingUnit $operatingUnit)
    {
        $this->authorizeAccess();

        $oldActive = (bool) $operatingUnit->is_active;
        $operatingUnit->update([
            'is_active' => ! $oldActive,
        ]);
        $statusText = $operatingUnit->is_active ? 'activated' : 'deactivated';

        try {
            AuditLog::record(
                action: 'operating_unit.status_toggled',
                auditable: $operatingUnit,
                oldValues: ['is_active' => $oldActive],
                newValues: ['is_active' => (bool) $operatingUnit->is_active],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        return redirect()->back()
            ->with('status', "Operating Unit '{$operatingUnit->name}' has been {$statusText}.");
    }

    public function destroy(Request $request, OperatingUnit $operatingUnit)
    {
        $this->authorizeAccess();

        // Safe delete protection: prevent accidental deletion if unit has relations
        if ($operatingUnit->users()->exists() || $operatingUnit->monthlyReports()->exists() || $operatingUnit->bed2Plans()->exists()) {
            return redirect()->back()
                ->withErrors(['error' => "Cannot delete '{$operatingUnit->name}' because it has linked personnel accounts, monthly accomplishment reports, or BED-2 targets. Deactivate it instead."]);
        }

        $oldSnapshot = $this->snapshotOperatingUnit($operatingUnit);
        $name = $operatingUnit->name;
        $operatingUnit->delete();

        try {
            AuditLog::record(
                action: 'operating_unit.deleted',
                auditable: $operatingUnit,
                oldValues: $oldSnapshot,
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        return redirect()->route('admin.operating-units.index')
            ->with('status', "Operating Unit '{$name}' has been deleted.");
    }

    /**
     * Capture key identity and leadership assignments for clean Before -> After diffs.
     *
     * @return array<string, mixed>
     */
    private function snapshotOperatingUnit(OperatingUnit $unit): array
    {
        $chiefName = $unit->division_chief_id
            ? User::whereKey($unit->division_chief_id)->value('name')
            : null;
        $officerName = $unit->reporting_officer_id
            ? User::whereKey($unit->reporting_officer_id)->value('name')
            : null;

        return [
            'code' => $unit->code,
            'name' => $unit->name,
            'type' => $unit->type,
            'description' => $unit->description,
            'is_active' => (bool) $unit->is_active,
            'division_chief_id' => $unit->division_chief_id,
            'division_chief_name' => $chiefName,
            'reporting_officer_id' => $unit->reporting_officer_id,
            'reporting_officer_name' => $officerName,
        ];
    }

    private function authorizeAccess(): void
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user || (! $user->can('operating_units.manage') && ! $user->hasAnyRole(['superadmin', 'admin', 'evaluator']))) {
            abort(403, 'Unauthorized access to Operating Units management.');
        }
    }
}
