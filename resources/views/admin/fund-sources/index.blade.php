<!--index.blade.php Fund Sources-->
@extends('layouts.app')
@section('title', 'Funding Sources Registry')

@section('content')
    <div class="space-y-6">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row justify-between sm:items-center gap-4">
            <div>
                <div class="flex items-center gap-2 text-xs text-slate-500 font-semibold mb-1">
                    <a href="{{ route('dashboard') }}" class="hover:text-emerald-700 transition">Dashboard</a>
                    <span>&rsaquo;</span>
                    <span class="text-slate-400">PMO Governance</span>
                    <span>&rsaquo;</span>
                    <span class="text-slate-800">Funding Sources</span>
                </div>
                <h2 class="text-2xl font-extrabold text-slate-900 tracking-tight">Funding Sources Registry</h2>
                <p class="text-xs text-slate-500 mt-0.5">
                    Configure official fund sources (e.g. GAA, Banner Programs, Continuing, Trust). Only one BED-2 baseline may be created per Fund Source per Operating Unit each year.
                </p>
            </div>
            <button type="button" onclick="openCreateFundModal()"
                class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-xs rounded-xl shadow-md shadow-emerald-600/20 transition flex items-center gap-2 self-start sm:self-auto">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                </svg>
                Add Funding Source
            </button>
        </div>

        <!-- Status Alerts -->
        @if (session('status'))
            <div
                class="p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold rounded-2xl flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <span>✓</span>
                    <span>{{ session('status') }}</span>
                </div>
            </div>
        @endif

        @if ($errors->any())
            <div class="p-4 bg-rose-50 border border-rose-200 text-rose-800 text-xs font-bold rounded-2xl">
                {{ $errors->first() }}
            </div>
        @endif

        <!-- Metric KPI Strip -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-sm flex items-center justify-between">
                <div>
                    <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Total Funding Sources</p>
                    <h3 class="text-2xl font-extrabold text-slate-900 mt-0.5">{{ $totalCount }}</h3>
                </div>
                <div
                    class="w-10 h-10 rounded-xl bg-slate-100 flex items-center justify-center text-slate-600 font-extrabold text-sm">
                    💳
                </div>
            </div>
            <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-sm flex items-center justify-between">
                <div>
                    <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Active for Encoding</p>
                    <h3 class="text-2xl font-extrabold text-emerald-600 mt-0.5">{{ $activeCount }}</h3>
                </div>
                <div
                    class="w-10 h-10 rounded-xl bg-emerald-50 flex items-center justify-center text-emerald-600 font-extrabold text-sm">
                    ✓
                </div>
            </div>
            <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-sm flex items-center justify-between">
                <div>
                    <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Inactive / Archived</p>
                    <h3 class="text-2xl font-extrabold text-slate-400 mt-0.5">{{ $inactiveCount }}</h3>
                </div>
                <div
                    class="w-10 h-10 rounded-xl bg-slate-50 flex items-center justify-center text-slate-400 font-extrabold text-sm">
                    ⏸
                </div>
            </div>
        </div>

        <!-- Filters Bar -->
        <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-sm">
            <form method="GET" action="{{ route('admin.fund-sources.index') }}"
                class="grid grid-cols-1 sm:grid-cols-4 gap-3 text-xs">
                <div class="sm:col-span-2">
                    <input type="text" name="search" value="{{ request('search') }}"
                        placeholder="Search by code, name, or description (e.g. GAA, Rice)..."
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/30 focus:border-emerald-500 font-semibold transition">
                </div>

                <select name="status"
                    class="px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/30 focus:border-emerald-500 font-semibold transition">
                    <option value="">All Statuses</option>
                    <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Active Only</option>
                    <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>Inactive Only</option>
                </select>

                <div class="flex gap-2">
                    <button type="submit"
                        class="flex-1 px-4 py-2.5 bg-slate-900 hover:bg-slate-800 text-white font-bold rounded-xl transition">
                        Filter
                    </button>
                    @if (request()->hasAny(['search', 'status']))
                        <a href="{{ route('admin.fund-sources.index') }}"
                            class="px-3.5 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-xl transition">
                            Clear
                        </a>
                    @endif
                </div>
            </form>
        </div>

        <!-- Registry Table -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-[10px] font-black uppercase tracking-wider text-slate-500">
                            <th class="px-5 py-3.5">Code</th>
                            <th class="px-5 py-3.5">Funding Source Name & Description</th>
                            <th class="px-5 py-3.5 text-center">BED-2 Rows</th>
                            <th class="px-5 py-3.5 text-center">Monthly Reports</th>
                            <th class="px-5 py-3.5 text-center">Status</th>
                            <th class="px-5 py-3.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @forelse ($fundSources as $source)
                            <tr class="hover:bg-slate-50/80 transition">
                                <td class="px-5 py-4 align-top">
                                    <span
                                        class="inline-flex items-center px-2.5 py-1 rounded-lg bg-slate-100 text-slate-800 font-black tracking-wide text-[11px] border border-slate-200">
                                        {{ $source->code }}
                                    </span>
                                </td>
                                <td class="px-5 py-4 align-top">
                                    <p class="font-extrabold text-slate-900 text-sm">{{ $source->name }}</p>
                                    @if ($source->description)
                                        <p class="text-[11px] text-slate-500 mt-0.5">{{ $source->description }}</p>
                                    @endif
                                </td>
                                <td class="px-5 py-4 text-center align-top font-bold text-slate-700">
                                    {{ $source->bed2_plans_count }}
                                </td>
                                <td class="px-5 py-4 text-center align-top font-bold text-slate-700">
                                    {{ $source->monthly_reports_count }}
                                </td>
                                <td class="px-5 py-4 text-center align-top">
                                    @if ($source->is_active)
                                        <span
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-extrabold uppercase">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                            Active
                                        </span>
                                    @else
                                        <span
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-slate-100 text-slate-500 border border-slate-200 text-[10px] font-extrabold uppercase">
                                            Inactive
                                        </span>
                                    @endif
                                </td>
                                <td class="px-5 py-4 text-right align-top">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button type="button"
                                            onclick='openEditFundModal(@json($source->id), @json($source->code), @json($source->name), @json($source->description ?? ''), @json((bool) $source->is_active))'
                                            class="px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-lg text-[11px] transition">
                                            Edit
                                        </button>

                                        <form method="POST" action="{{ route('admin.fund-sources.toggle-status', $source) }}"
                                            class="inline">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit"
                                                class="px-2.5 py-1.5 {{ $source->is_active ? 'bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200' : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200' }} font-bold rounded-lg text-[11px] transition">
                                                {{ $source->is_active ? 'Deactivate' : 'Activate' }}
                                            </button>
                                        </form>

                                        @if ($source->bed2_plans_count === 0 && $source->monthly_reports_count === 0)
                                            <form method="POST" action="{{ route('admin.fund-sources.destroy', $source) }}"
                                                class="inline"
                                                data-confirm="Delete funding source [{{ $source->code }}] {{ $source->name }}?"
                                                data-confirm-title="Delete Funding Source"
                                                data-confirm-button="Delete"
                                                data-confirm-variant="danger">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                    class="px-2.5 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold rounded-lg text-[11px] transition">
                                                    Delete
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-5 py-10 text-center text-slate-400 text-xs font-semibold">
                                    No funding sources found matching your filter.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($fundSources->hasPages())
                <div class="px-5 py-3 border-t border-slate-100 bg-slate-50/50">
                    {{ $fundSources->links() }}
                </div>
            @endif
        </div>
    </div>

    <!-- Create Funding Source Modal -->
    <div id="createFundModal"
        class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4">
        <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-lg overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50">
                <h3 class="text-sm font-extrabold text-slate-900">Add New Funding Source</h3>
                <button type="button" onclick="closeCreateFundModal()"
                    class="text-slate-400 hover:text-slate-700 font-bold text-lg leading-none">&times;</button>
            </div>
            <form method="POST" action="{{ route('admin.fund-sources.store') }}" class="p-6 space-y-4 text-xs">
                @csrf
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Code <span class="text-rose-500">*</span></label>
                    <input type="text" name="code" required maxlength="40" placeholder="e.g. GAA, RICE, HVCDP"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 uppercase font-bold focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Funding Source Name <span
                            class="text-rose-500">*</span></label>
                    <input type="text" name="name" required maxlength="150"
                        placeholder="e.g. National Rice Program"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 font-semibold focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Description</label>
                    <textarea name="description" rows="2" maxlength="1000"
                        placeholder="Optional budget classification or legal basis details..."
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500"></textarea>
                </div>
                <label class="flex items-center gap-2 font-bold text-slate-700">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" checked
                        class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                    <span>Active and selectable in BED-2 worksheet</span>
                </label>
                <div class="pt-2 flex justify-end gap-2">
                    <button type="button" onclick="closeCreateFundModal()"
                        class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold">
                        Cancel
                    </button>
                    <button type="submit"
                        class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold shadow-sm">
                        Save Funding Source
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Funding Source Modal -->
    <div id="editFundModal"
        class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4">
        <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-lg overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50">
                <h3 class="text-sm font-extrabold text-slate-900">Edit Funding Source</h3>
                <button type="button" onclick="closeEditFundModal()"
                    class="text-slate-400 hover:text-slate-700 font-bold text-lg leading-none">&times;</button>
            </div>
            <form id="editFundForm" method="POST" action="" class="p-6 space-y-4 text-xs">
                @csrf
                @method('PUT')
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Code <span class="text-rose-500">*</span></label>
                    <input type="text" id="editFundCode" name="code" required maxlength="40"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 uppercase font-bold focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Funding Source Name <span
                            class="text-rose-500">*</span></label>
                    <input type="text" id="editFundName" name="name" required maxlength="150"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 font-semibold focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500">
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Description</label>
                    <textarea id="editFundDescription" name="description" rows="2" maxlength="1000"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 font-medium focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500"></textarea>
                </div>
                <label class="flex items-center gap-2 font-bold text-slate-700">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" id="editFundActive" name="is_active" value="1"
                        class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                    <span>Active and selectable in BED-2 worksheet</span>
                </label>
                <div class="pt-2 flex justify-end gap-2">
                    <button type="button" onclick="closeEditFundModal()"
                        class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold">
                        Cancel
                    </button>
                    <button type="submit"
                        class="px-5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-extrabold shadow-sm">
                        Update Funding Source
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openCreateFundModal() {
            const modal = document.getElementById('createFundModal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeCreateFundModal() {
            const modal = document.getElementById('createFundModal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }

        function openEditFundModal(id, code, name, description, isActive) {
            const modal = document.getElementById('editFundModal');
            const form = document.getElementById('editFundForm');
            form.action = "{{ url('/admin/fund-sources') }}/" + id;
            document.getElementById('editFundCode').value = code;
            document.getElementById('editFundName').value = name;
            document.getElementById('editFundDescription').value = description || '';
            document.getElementById('editFundActive').checked = !!isActive;
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeEditFundModal() {
            const modal = document.getElementById('editFundModal');
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }
    </script>
@endsection
