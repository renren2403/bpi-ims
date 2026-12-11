<!--app.blade.php-->
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Command Center') &bull; BPI-IPMS Portal</title>
    <link rel="icon" type="image/png" href="{{ asset('images/bpi-logo.png') }}">
    <link rel="shortcut icon" type="image/png" href="{{ asset('images/bpi-logo.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
        }

        /* Permanently visible, accessible scrollbars across Windows and all browsers */
        ::-webkit-scrollbar {
            width: 12px;
            height: 12px;
        }
        ::-webkit-scrollbar-track {
            background: #f1f5f9;
        }
        ::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 6px;
            border: 3px solid #f1f5f9;
        }
        ::-webkit-scrollbar-thumb:hover {
            background: #059669;
        }

        * {
            scrollbar-width: thin;
            scrollbar-color: #cbd5e1 #f1f5f9;
        }

        #appSidebar {
            transition: width 200ms cubic-bezier(0.4, 0, 0.2, 1), opacity 150ms ease;
        }

        html.sidebar-collapsed #appSidebar {
            width: 0 !important;
            border-right-width: 0 !important;
            opacity: 0 !important;
            pointer-events: none;
        }
    </style>
    <script>
        (function() {
            try {
                if (localStorage.getItem('bpi_ims_sidebar_collapsed') === '1') {
                    document.documentElement.classList.add('sidebar-collapsed');
                }
            } catch (e) {}
        })();
    </script>
</head>

<body
    class="bg-[#f8fafc] text-slate-800 flex h-screen overflow-hidden antialiased selection:bg-emerald-500 selection:text-white">
    <!-- 1. MODERN SLEEK FLOATING SIDEBAR (Top-Left & Bottom-Left Anchored) -->
    <div id="appSidebarShell" class="relative shrink-0 z-30 flex h-screen">
    <aside id="appSidebar"
        class="w-64 bg-white border-r border-slate-200/80 overflow-hidden shrink-0 z-20 shadow-[1px_0_10px_rgba(0,0,0,0.02)]">
        <div class="w-64 h-full flex flex-col justify-between">
        <div class="flex-1 overflow-y-auto min-h-0">
            <!-- Top-Left Corner Brand Badge -->
            <a href="{{ route('dashboard') }}"
                class="h-16 flex items-center px-5 gap-3 border-b border-slate-100 hover:bg-slate-50/50 transition">
                <div
                    class="w-10 h-10 rounded-xl bg-white border border-slate-200 p-1 flex items-center justify-center shadow-sm shrink-0">
                    <img src="{{ asset('images/bpi-logo.png') }}" alt="BPI Logo"
                        class="w-full h-full object-contain">
                </div>
                <div>
                    <div class="flex items-center gap-1.5">
                        <span class="font-extrabold text-sm tracking-tight text-slate-900">BPI-IPMS</span>
                        <span
                            class="px-1.5 py-0.5 rounded text-[9px] font-extrabold uppercase bg-emerald-100 text-emerald-800 tracking-wider">v0.01</span>
                    </div>
                    @php
                        $userRoleTitle = 'SYSTEM';
                        if (Auth::check()) {
                            $currentUser = Auth::user();
                            if ($currentUser->hasAnyRole(['superadmin', 'admin'])) {
                                $userRoleTitle = 'ADMIN';
                            } elseif ($currentUser->hasRole('evaluator')) {
                                $userRoleTitle = 'EVALUATOR';
                            } elseif ($currentUser->hasRole('ou-head')) {
                                $userRoleTitle = 'DIVISION CHIEF';
                            } elseif ($currentUser->hasRole('encoder')) {
                                $userRoleTitle = 'ENCODER';
                            } elseif ($currentUser->hasRole('higher-up')) {
                                $userRoleTitle = 'EXECUTIVE';
                            } else {
                                $primaryRole = $currentUser->roles->first()?->name;
                                $userRoleTitle = $primaryRole
                                    ? strtoupper(str_replace(['-', '_'], ' ', $primaryRole))
                                    : 'USER';
                            }
                        }
                    @endphp
                    <p class="text-[10px] text-slate-400 font-semibold uppercase tracking-wider truncate">
                        {{ $userRoleTitle }} DASHBOARD
                    </p>
                </div>
            </a>

            <!-- Navigation Sections -->
            @php
                $sidebarUser = Auth::user();
                $isSuperadminOrAdmin = $sidebarUser && $sidebarUser->hasAnyRole(['superadmin', 'admin']);
                $isEvaluator = $sidebarUser && $sidebarUser->hasRole('evaluator');
                $isStandardRole =
                    $sidebarUser &&
                    $sidebarUser->hasAnyRole(['superadmin', 'admin', 'evaluator', 'ou-head', 'encoder', 'higher-up']);

                // Workspace Permissions: Accessible to standard roles or users with direct permission
                $canViewBed2 =
                    $sidebarUser &&
                    ($isStandardRole || $sidebarUser->can('bed2.view') || $sidebarUser->can('bed2.create'));
                $reportsPermsSeeded = \App\Models\Permission::query()->where('name', 'reports.view')->exists();
                $canViewReports =
                    $sidebarUser &&
                    ($sidebarUser->hasRole('superadmin') ||
                        ($reportsPermsSeeded
                            ? ($sidebarUser->can('reports.view') || $sidebarUser->can('reports.create'))
                            : ($isStandardRole || $sidebarUser->can('reports.view') || $sidebarUser->can('reports.create'))));
                $canViewUnlockRequests =
                    $sidebarUser &&
                    ($isStandardRole ||
                        $sidebarUser->can('unlock_requests.view') ||
                        $sidebarUser->can('unlock_requests.create') ||
                        $sidebarUser->can('unlock_requests.review'));

                // PMO Governance Permissions (Dynamic & Role-Aware):
                // Evaluators have operating units, PAPs, reporting periods, and audit logs by default.
                // Evaluators DO NOT have users or roles & permissions by default unless explicitly granted.
                $canManageOus =
                    $sidebarUser &&
                    ($isSuperadminOrAdmin || $isEvaluator || $sidebarUser->can('operating_units.manage'));
                $canManageFundSources =
                    $sidebarUser &&
                    ($isSuperadminOrAdmin || $isEvaluator || $sidebarUser->can('fund_sources.manage'));
                $canViewPaps =
                    $sidebarUser &&
                    ($isSuperadminOrAdmin ||
                        $isEvaluator ||
                        ($sidebarUser->can('paps.create') && $sidebarUser->can('paps.edit')));
                $canManageUsers =
                    $sidebarUser &&
                    ($isSuperadminOrAdmin || $sidebarUser->can('users.view') || $sidebarUser->can('users.manage'));
                $canManageRoles = $sidebarUser && ($isSuperadminOrAdmin || $sidebarUser->can('roles.manage'));
                $canManageReporting =
                    $sidebarUser &&
                    ($isSuperadminOrAdmin || $isEvaluator || $sidebarUser->can('reporting_periods.manage'));
                $canManageHighlights =
                    $sidebarUser &&
                    ($isSuperadminOrAdmin || $isEvaluator || $sidebarUser->can('highlights.manage'));
                $canViewAuditLogs =
                    $sidebarUser && ($isSuperadminOrAdmin || $isEvaluator || $sidebarUser->can('audit_logs.view'));

                $hasAnyGovernanceAccess =
                    $canManageOus ||
                    $canManageFundSources ||
                    $canViewPaps ||
                    $canManageUsers ||
                    $canManageRoles ||
                    $canManageReporting ||
                    $canManageHighlights ||
                    $canViewAuditLogs;
            @endphp
            <div class="p-3.5 space-y-5">
                <!-- Section 1: Executive Space -->
                <div>
                    <p class="px-3 text-[10px] font-extrabold uppercase tracking-widest text-slate-400 mb-1.5">Workspace
                    </p>
                    <nav class="space-y-1">
                        <a href="{{ route('dashboard') }}"
                            class="flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition {{ request()->routeIs('*.dashboard') || request()->routeIs('dashboard') ? 'bg-emerald-50 text-emerald-800 shadow-sm border border-emerald-200/50' : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100' }}">
                            <div class="flex items-center gap-2.5">
                                <svg class="w-4 h-4 {{ request()->routeIs('*.dashboard') ? 'text-emerald-600' : 'text-slate-400' }}"
                                    fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" />
                                </svg>
                                <span>Command Center</span>
                            </div>
                            @if (request()->routeIs('*.dashboard'))
                                <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                            @endif
                        </a>

                        @if ($sidebarUser && ($sidebarUser->hasRole('ou-head') || $sidebarUser->can('bed2.head_endorse')))
                            @php
                                $pendingHeadCount = 0;
                                if ($sidebarUser->operating_unit_id) {
                                    $pendingHeadCount = \App\Models\Bed2Plan::where(
                                        'operating_unit_id',
                                        $sidebarUser->operating_unit_id,
                                    )
                                        ->where('status', 'submitted_to_head')
                                        ->select(['year', 'fund_source_id'])
                                        ->distinct()
                                        ->get()
                                        ->count();
                                }
                            @endphp
                            <a href="{{ route('head.reviews.index') }}"
                                class="flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition {{ request()->routeIs('head.reviews.*') ? 'bg-emerald-50 text-emerald-800 shadow-sm border border-emerald-200/50' : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100' }}">
                                <div class="flex items-center gap-2.5">
                                    <svg class="w-4 h-4 {{ request()->routeIs('head.reviews.*') ? 'text-emerald-600' : 'text-slate-400' }}"
                                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                                    </svg>
                                    <span>For Review</span>
                                </div>
                                @if ($pendingHeadCount > 0)
                                    <span
                                        class="px-2 py-0.5 text-[10px] font-extrabold bg-amber-500 text-white rounded-full animate-pulse">
                                        {{ $pendingHeadCount }}
                                    </span>
                                @endif
                            </a>
                        @endif

                        @if ($canViewBed2)
                            <a href="{{ route('bed2-plans.index') }}"
                                class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-xs font-bold transition {{ request()->routeIs('bed2-plans.*') ? 'bg-emerald-50 text-emerald-800 shadow-sm border border-emerald-200/50' : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100' }}">
                                <svg class="w-4 h-4 {{ request()->routeIs('bed2-plans.*') ? 'text-emerald-600' : 'text-slate-400' }}"
                                    fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                                <span>BED-2 Target Plans</span>
                            </a>
                        @endif

                        @if ($canViewReports)
                            @php
                                \App\Models\ReportingPeriod::syncWindowStatuses();
                                $sidebarActivePeriod = \App\Models\ReportingPeriod::where('status', 'open')
                                    ->orderByDesc('is_active')
                                    ->orderByDesc('year')
                                    ->orderByDesc('month')
                                    ->first();
                                $sidebarMonthBadge = $sidebarActivePeriod
                                    ? \Illuminate\Support\Carbon::create()->month($sidebarActivePeriod->month)->format('M')
                                    : 'Closed';
                            @endphp
                            <a href="{{ route('monthly-reports.index') }}"
                                class="flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition {{ request()->routeIs('monthly-reports.*') ? 'bg-emerald-50 text-emerald-800 shadow-sm border border-emerald-200/50' : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100' }}">
                                <div class="flex items-center gap-2.5">
                                    <svg class="w-4 h-4 {{ request()->routeIs('monthly-reports.*') ? 'text-emerald-600' : 'text-slate-400' }}"
                                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                                    </svg>
                                    <span>Monthly Reports</span>
                                </div>
                                <span
                                    class="px-2 py-0.5 text-[10px] font-extrabold rounded-full {{ $sidebarActivePeriod ? 'bg-blue-100 text-blue-700' : 'bg-slate-100 text-slate-500' }}">{{ $sidebarMonthBadge }}</span>
                            </a>
                            <a href="{{ route('quarterly-reports.index') }}"
                                class="flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition {{ request()->routeIs('quarterly-reports.*') ? 'bg-emerald-50 text-emerald-800 shadow-sm border border-emerald-200/50' : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100' }}">
                                <div class="flex items-center gap-2.5">
                                    <svg class="w-4 h-4 {{ request()->routeIs('quarterly-reports.*') ? 'text-emerald-600' : 'text-slate-400' }}"
                                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                    </svg>
                                    <span>Quarterly BAR-1</span>
                                </div>
                                <span class="px-1.5 py-0.5 text-[9.5px] font-extrabold rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200/60">BAR-1</span>
                            </a>
                        @endif

                        @if ($canViewUnlockRequests)
                            @php
                                $sidebarUnlockQuery = \App\Models\UnlockRequest::where('status', 'pending');
                                if ($sidebarUser && ! ($isSuperadminOrAdmin || $isEvaluator || $sidebarUser->hasRole('higher-up') || $sidebarUser->can('unlock_requests.review') || $sidebarUser->can('bed2.manage_all_units'))) {
                                    $sidebarUnlockQuery->where('operating_unit_id', $sidebarUser->operating_unit_id);
                                }
                                $pendingUnlockSidebarCount = $sidebarUnlockQuery->count();
                            @endphp
                            <a href="{{ route('unlock-requests.index') }}"
                                class="flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition {{ request()->routeIs('unlock-requests.*') ? 'bg-emerald-50 text-emerald-800 shadow-sm border border-emerald-200/50' : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100' }}">
                                <div class="flex items-center gap-2.5">
                                    <svg class="w-4 h-4 {{ request()->routeIs('unlock-requests.*') ? 'text-emerald-600' : 'text-slate-400' }}"
                                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z" />
                                    </svg>
                                    <span>Unlock Requests</span>
                                </div>
                                @if ($pendingUnlockSidebarCount > 0)
                                    <span
                                        class="px-2 py-0.5 text-[10px] font-extrabold bg-amber-100 text-amber-800 rounded-full">{{ $pendingUnlockSidebarCount }}</span>
                                @endif
                            </a>
                        @endif
                    </nav>
                </div>

                <!-- Section 2: PMO Administration & Governance (Dynamic Permission-Based) -->
                @if ($hasAnyGovernanceAccess)
                    <div>
                        <p class="px-3 text-[10px] font-extrabold uppercase tracking-widest text-slate-400 mb-1.5">PMO
                            Governance</p>
                        <nav class="space-y-1">
                            <!-- Operating Units Link -->
                            @if ($canManageOus)
                                <a href="{{ route('admin.operating-units.index') }}"
                                    class="flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition {{ request()->routeIs('admin.operating-units.*')
                                        ? 'bg-emerald-50 text-emerald-800 shadow-sm border border-emerald-200/50'
                                        : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100' }}">
                                    <div class="flex items-center gap-2.5">
                                        <svg class="w-4 h-4 {{ request()->routeIs('admin.operating-units.*') ? 'text-emerald-600' : 'text-slate-400' }}"
                                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                                        </svg>
                                        <span>Operating Units</span>
                                    </div>
                                    <span
                                        class="px-2 py-0.5 text-[10px] font-extrabold bg-slate-100 text-slate-700 rounded-full">
                                        {{ \App\Models\OperatingUnit::count() }}
                                    </span>
                                </a>
                            @endif

                            <!-- Funding Sources Link -->
                            @if ($canManageFundSources)
                                <a href="{{ route('admin.fund-sources.index') }}"
                                    class="flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition {{ request()->routeIs('admin.fund-sources.*')
                                        ? 'bg-emerald-50 text-emerald-800 shadow-sm border border-emerald-200/50'
                                        : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100' }}">
                                    <div class="flex items-center gap-2.5">
                                        <svg class="w-4 h-4 {{ request()->routeIs('admin.fund-sources.*') ? 'text-emerald-600' : 'text-slate-400' }}"
                                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" />
                                        </svg>
                                        <span>Funding Sources</span>
                                    </div>
                                    <span
                                        class="px-2 py-0.5 text-[10px] font-extrabold bg-slate-100 text-slate-700 rounded-full">
                                        {{ \App\Models\FundSource::where('is_active', true)->count() }}
                                    </span>
                                </a>
                            @endif

                            <!-- Programs / PAPs Management Link -->
                            @if ($canViewPaps)
                                <a href="{{ route('admin.paps.index') }}"
                                    class="flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition {{ request()->routeIs('admin.paps.*') ? 'bg-emerald-50 text-emerald-800 shadow-sm border border-emerald-200/50' : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100' }}">
                                    <div class="flex items-center gap-2.5">
                                        <svg class="w-4 h-4 {{ request()->routeIs('admin.paps.*') ? 'text-emerald-600' : 'text-slate-400' }}"
                                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" />
                                        </svg>
                                        <span>Programs &amp; PAPs</span>
                                    </div>
                                    <span
                                        class="px-2 py-0.5 text-[10px] font-extrabold bg-slate-100 text-slate-700 rounded-full">
                                        {{ \App\Models\PAP::count() }}
                                    </span>
                                </a>
                            @endif

                            <!-- User Management Link -->
                            @if ($canManageUsers)
                                <a href="{{ route('admin.users.index') }}"
                                    class="flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition {{ request()->routeIs('admin.users.*') ? 'bg-emerald-50 text-emerald-800 shadow-sm border border-emerald-200/50' : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100' }}">
                                    <div class="flex items-center gap-2.5">
                                        <svg class="w-4 h-4 {{ request()->routeIs('admin.users.*') ? 'text-emerald-600' : 'text-slate-400' }}"
                                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                                        </svg>
                                        <span>User Management</span>
                                    </div>
                                    @php
                                        $pendingApprovals = 0;
                                        try {
                                            if (
                                                \Illuminate\Support\Facades\Schema::hasColumn(
                                                    'users',
                                                    'approval_status',
                                                )
                                            ) {
                                                $pendingApprovals = \App\Models\User::where(
                                                    'approval_status',
                                                    'pending',
                                                )->count();
                                            }
                                        } catch (\Throwable $e) {
                                            $pendingApprovals = 0;
                                        }
                                    @endphp
                                    @if ($pendingApprovals > 0)
                                        <span
                                            class="px-2 py-0.5 text-[10px] font-extrabold bg-amber-500 text-white rounded-full">{{ $pendingApprovals }}</span>
                                    @endif
                                </a>
                            @endif

                            <!-- Dynamic Roles & Permissions Matrix Link -->
                            @if ($canManageRoles)
                                <a href="{{ route('admin.roles-permissions.index') }}"
                                    class="flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition {{ request()->routeIs('admin.roles-permissions.*') ? 'bg-emerald-50 text-emerald-800 shadow-sm border border-emerald-200/50' : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100' }}">
                                    <div class="flex items-center gap-2.5">
                                        <svg class="w-4 h-4 {{ request()->routeIs('admin.roles-permissions.*') ? 'text-emerald-600' : 'text-slate-400' }}"
                                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                                        </svg>
                                        <span>Roles &amp; Permissions</span>
                                    </div>
                                    <span
                                        class="px-2 py-0.5 text-[10px] font-extrabold bg-emerald-100 text-emerald-800 rounded-full">
                                        Matrix
                                    </span>
                                </a>
                            @endif

                            @if ($canManageReporting)
                                <a href="{{ route('admin.reporting-periods.index') }}"
                                    class="flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition {{ request()->routeIs('admin.reporting-periods.*') ? 'bg-emerald-50 text-emerald-800 shadow-sm border border-emerald-200/50' : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100' }}">
                                    <div class="flex items-center gap-2.5">
                                        <svg class="w-4 h-4 {{ request()->routeIs('admin.reporting-periods.*') ? 'text-emerald-600' : 'text-slate-400' }}"
                                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                        </svg>
                                        <span>Reporting Cycle Rules</span>
                                    </div>
                                    @php
                                        $hasActiveCycle = false;
                                        try {
                                            $hasActiveCycle = \App\Models\ReportingPeriod::where(
                                                'is_active',
                                                true,
                                            )->exists();
                                        } catch (\Throwable $e) {
                                            $hasActiveCycle = false;
                                        }
                                    @endphp
                                    @if ($hasActiveCycle)
                                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"
                                            title="Active Cycle Open"></span>
                                    @else
                                        <span
                                            class="px-1.5 py-0.5 text-[9px] font-black bg-rose-100 text-rose-700 rounded-md"
                                            title="No Active Cycle Configured">OFF</span>
                                    @endif
                                </a>
                            @endif

                            @if ($canManageHighlights)
                                <a href="{{ route('admin.ou-highlights.index') }}"
                                    class="flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition {{ request()->routeIs('admin.ou-highlights.*') ? 'bg-emerald-50 text-emerald-800 shadow-sm border border-emerald-200/50' : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100' }}">
                                    <div class="flex items-center gap-2.5">
                                        <svg class="w-4 h-4 {{ request()->routeIs('admin.ou-highlights.*') ? 'text-emerald-600' : 'text-slate-400' }}"
                                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z" />
                                        </svg>
                                        <span>OU Highlights</span>
                                    </div>
                                    @php
                                        $publishedHighlightsCount = 0;
                                        try {
                                            $publishedHighlightsCount = \App\Models\OuHighlight::visibleOnLanding()->count();
                                        } catch (\Throwable $e) {
                                            $publishedHighlightsCount = 0;
                                        }
                                    @endphp
                                    @if ($publishedHighlightsCount > 0)
                                        <span class="px-1.5 py-0.5 text-[10px] font-black bg-emerald-100 text-emerald-800 rounded-md">
                                            {{ $publishedHighlightsCount }}
                                        </span>
                                    @endif
                                </a>
                            @endif

                            @if ($canViewAuditLogs)
                                <a href="{{ route('admin.audit-logs.index') }}"
                                    class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-xs font-bold transition {{ request()->routeIs('admin.audit-logs.*') ? 'bg-emerald-50 text-emerald-800 shadow-sm border border-emerald-200/50' : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100' }}">
                                    <svg class="w-4 h-4 {{ request()->routeIs('admin.audit-logs.*') ? 'text-emerald-600' : 'text-slate-400' }}"
                                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                                    </svg>
                                    <span>Audit & Security Logs</span>
                                </a>
                            @endif

                            @if ($sidebarUser?->hasAnyRole(['superadmin', 'admin']))
                                <a href="{{ route('admin.system-health.index') }}"
                                    class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-xs font-bold transition {{ request()->routeIs('admin.system-health.*') ? 'bg-emerald-50 text-emerald-800 shadow-sm border border-emerald-200/50' : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100' }}">
                                    <svg class="w-4 h-4 {{ request()->routeIs('admin.system-health.*') ? 'text-emerald-600' : 'text-slate-400' }}"
                                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M9 3v2m6-2v2M9 19v2m6-2v2M5 9H3m2 6H3m18-6h-2m2 6h-2M7 19h10a2 2 0 002-2V7a2 2 0 00-2-2H7a2 2 0 00-2 2v10a2 2 0 002 2zM9 9h6v6H9V9z" />
                                    </svg>
                                    <span>System Health &amp; Ops</span>
                                </a>
                            @endif
                        </nav>
                    </div>
                @endif

                <!-- Section 3: Account -->
                <div>
                    <p class="px-3 text-[10px] font-extrabold uppercase tracking-widest text-slate-400 mb-1.5">My
                        Account</p>
                    <nav class="space-y-1">
                        <a href="{{ route('profile.show') }}"
                            class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-xs font-bold transition {{ request()->routeIs('profile.show') ? 'bg-emerald-50 text-emerald-800 shadow-sm border border-emerald-200/50' : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100' }}">
                            <svg class="w-4 h-4 {{ request()->routeIs('profile.show') ? 'text-emerald-600' : 'text-slate-400' }}"
                                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                            </svg>
                            <span>My Profile & Password</span>
                        </a>
                    </nav>
                </div>
            </div>
        </div>

        <!-- Bottom-Left Corner User Profile Pill & Logout -->
        <div class="p-3.5 border-t border-slate-100 bg-slate-50/70">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2.5 overflow-hidden">
                    @if (Auth::user()->avatarUrl())
                        <img src="{{ Auth::user()->avatarUrl() }}" alt="{{ Auth::user()->name }}"
                            class="w-9 h-9 rounded-xl object-cover shadow-sm shrink-0 border border-emerald-500/20">
                    @else
                        <div
                            class="w-9 h-9 rounded-xl bg-gradient-to-tr from-emerald-600 to-botanic-800 text-white font-extrabold text-xs flex items-center justify-center shadow-sm shrink-0">
                            {{ Auth::user()->initials() }}
                        </div>
                    @endif
                    <div class="overflow-hidden">
                        <p class="text-xs font-bold text-slate-900 truncate">{{ Auth::user()->name }}</p>
                        <p class="text-[10px] text-slate-500 font-medium truncate">
                            {{ Auth::user()->roles->pluck('name')->first() ?? 'User' }} &bull;
                            {{ Auth::user()->operatingUnit?->code ?? 'Central' }}
                        </p>
                    </div>
                </div>

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" title="Logout"
                        class="text-slate-400 hover:text-rose-600 p-1.5 rounded-lg hover:bg-white transition">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                        </svg>
                    </button>
                </form>
            </div>
        </div>
        </div>
    </aside>

    <!-- Border Lid Handle to Hide / Unhide Sidebar -->
    <button type="button" id="sidebarToggleBtn" onclick="toggleAppSidebar()"
        data-tooltip="Hide sidebar"
        aria-label="Toggle sidebar"
        aria-controls="appSidebar"
        aria-expanded="true"
        class="absolute left-full -ml-px top-1/2 -translate-y-1/2 w-5 h-14 bg-white hover:bg-emerald-50 border border-l-0 border-slate-200/90 hover:border-emerald-300 rounded-r-xl shadow-sm text-slate-400 hover:text-emerald-700 flex items-center justify-center transition focus:outline-none focus:ring-2 focus:ring-emerald-500/30">
        <svg id="sidebarIconHide" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7" />
        </svg>
        <svg id="sidebarIconShow" class="w-3.5 h-3.5 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" />
        </svg>
    </button>
    </div>

    <!-- 2. MAIN WORKSPACE WITH CORNER-OPTIMIZED TOPBAR & CONTAINER -->
    <div class="flex-1 flex flex-col h-screen overflow-hidden min-w-0">

        <!-- Modern Floating Topbar (Anchored to Margins) -->
        <header
            class="h-16 bg-white/90 backdrop-blur-md border-b border-slate-200/80 px-5 lg:px-6 flex items-center justify-between shrink-0 z-10">
            <!-- Search & Cycle Indicator (Left Anchor) -->
            <div class="flex items-center gap-4">
                <button type="button" id="topbarSearchTrigger" onclick="openGlobalSearchModal()"
                    class="relative w-64 lg:w-80 flex items-center justify-between pl-9 pr-2.5 py-1.5 bg-slate-100/80 hover:bg-slate-100 border border-slate-200 rounded-xl text-xs text-slate-400 hover:text-slate-600 focus:outline-none focus:ring-2 focus:ring-emerald-500/30 focus:border-emerald-500 transition text-left cursor-text">
                    <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2" fill="none"
                        stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                    <span class="truncate">Search PAPs, indicators, units...</span>
                    <kbd class="hidden sm:inline-flex items-center px-1.5 py-0.5 rounded bg-white border border-slate-200 text-[10px] font-bold text-slate-500 shadow-2xs shrink-0">Ctrl+K</kbd>
                </button>

                <div class="h-5 w-px bg-slate-200 hidden md:block"></div>

                <!-- Active Cycle Pill -->
                @php
                    $topbarPeriod = \App\Models\ReportingPeriod::where('status', 'open')
                        ->orderByDesc('is_active')
                        ->orderByDesc('year')
                        ->orderByDesc('month')
                        ->first()
                        ?? \App\Models\ReportingPeriod::where('is_active', true)->first();
                @endphp
                @if ($topbarPeriod)
                    <div
                        class="hidden lg:flex items-center gap-2 px-3 py-1 bg-slate-100/80 border border-slate-200/80 rounded-xl text-xs">
                        <span class="w-2 h-2 rounded-full {{ $topbarPeriod->status === 'open' ? 'bg-emerald-500 animate-ping' : 'bg-slate-400' }}"></span>
                        <span class="font-bold text-slate-700">
                            {{ $topbarPeriod->name }}
                            @if ($topbarPeriod->window_start && $topbarPeriod->window_end)
                                ({{ $topbarPeriod->window_start->format('M d') }}–{{ $topbarPeriod->window_end->format('M d') }})
                            @endif
                        </span>
                        <span class="text-slate-400">&bull;</span>
                        <span class="{{ $topbarPeriod->status === 'open' ? 'text-emerald-700 font-semibold' : 'text-slate-500 font-semibold' }}">
                            {{ $topbarPeriod->status === 'open' ? 'Open Window' : ucfirst($topbarPeriod->status) }}
                        </span>
                    </div>
                @else
                    <div
                        class="hidden lg:flex items-center gap-2 px-3 py-1 bg-slate-100/80 border border-slate-200/80 rounded-xl text-xs text-slate-500 font-semibold">
                        <span class="w-2 h-2 rounded-full bg-slate-400"></span>
                        <span>No Open Reporting Period</span>
                    </div>
                @endif
            </div>

            <!-- Topbar Actions (Right Anchor) -->
            <div class="flex items-center gap-3">
                <div
                    class="hidden sm:flex items-center gap-2 text-xs text-slate-500 font-semibold pr-2 border-r border-slate-200">
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                    <span id="app-pst-clock">PST Manila</span>
                </div>

                @php
                    $topbarUnreadCount = 0;
                    $topbarNotifications = collect();
                    try {
                        $bellUser = Auth::user();
                        if ($bellUser && \Illuminate\Support\Facades\Schema::hasTable('notifications')) {
                            $topbarUnreadCount = $bellUser->unreadNotifications()->count();
                            $topbarNotifications = $bellUser->notifications()->latest()->limit(10)->get();
                        }
                    } catch (\Throwable) {
                        $topbarUnreadCount = 0;
                        $topbarNotifications = collect();
                    }
                @endphp
                <div class="relative" id="appNotificationBellShell">
                    <button type="button" id="appNotificationBellBtn" onclick="toggleNotificationDropdown()"
                        aria-haspopup="true"
                        aria-expanded="false"
                        title="Notifications"
                        class="relative w-9 h-9 rounded-xl bg-slate-100/80 hover:bg-slate-200/70 border border-slate-200/80 flex items-center justify-center text-slate-600 hover:text-emerald-700 transition focus:outline-none focus:ring-2 focus:ring-emerald-500/30">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                        </svg>
                        <span id="appNotificationUnreadBadge"
                            class="{{ $topbarUnreadCount > 0 ? '' : 'hidden ' }}absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-rose-600 text-white text-[9.5px] font-black flex items-center justify-center shadow-xs">
                            {{ $topbarUnreadCount > 99 ? '99+' : $topbarUnreadCount }}
                        </span>
                    </button>

                    <div id="appNotificationDropdown"
                        class="hidden absolute right-0 mt-2 w-80 sm:w-96 bg-white rounded-2xl border border-slate-200 shadow-2xl overflow-hidden z-50">
                        <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between bg-slate-50/70">
                            <div class="flex items-center gap-2">
                                <span class="text-xs font-black text-slate-900">Notifications</span>
                                <span id="appNotificationDropdownCount"
                                    class="px-2 py-0.5 rounded-full text-[10px] font-extrabold {{ $topbarUnreadCount > 0 ? 'bg-rose-100 text-rose-700' : 'bg-slate-200 text-slate-600' }}">
                                    {{ $topbarUnreadCount }} unread
                                </span>
                            </div>
                            <button type="button" id="appNotificationMarkAllBtn" onclick="markAllNotificationsRead()"
                                class="{{ $topbarUnreadCount > 0 ? '' : 'hidden ' }}text-[11px] font-bold text-emerald-700 hover:text-emerald-900 hover:underline">
                                Mark all read
                            </button>
                        </div>

                        <div id="appNotificationList" class="max-h-80 overflow-y-auto divide-y divide-slate-100">
                            @forelse ($topbarNotifications as $notif)
                                @php
                                    $nData = $notif->data ?? [];
                                    $nUnread = $notif->read_at === null;
                                    $nTone = $nData['tone'] ?? 'sky';
                                    $nDot = match ($nTone) {
                                        'emerald' => 'bg-emerald-500',
                                        'rose' => 'bg-rose-500',
                                        'amber' => 'bg-amber-500',
                                        'indigo' => 'bg-indigo-500',
                                        default => 'bg-sky-500',
                                    };
                                @endphp
                                <form method="POST" action="{{ route('notifications.read', $notif->id) }}">
                                    @csrf
                                    <button type="submit"
                                        class="w-full text-left px-4 py-3 flex items-start gap-2.5 transition {{ $nUnread ? 'bg-emerald-50/40 hover:bg-emerald-50/80' : 'bg-white hover:bg-slate-50' }}">
                                        <span class="w-2 h-2 rounded-full mt-1.5 shrink-0 {{ $nUnread ? $nDot : 'bg-slate-300' }}"></span>
                                        <div class="min-w-0 flex-1">
                                            <p class="text-xs font-extrabold text-slate-900 truncate">{{ $nData['title'] ?? 'Workflow Alert' }}</p>
                                            @if (! empty($nData['body']))
                                                <p class="text-[11px] text-slate-500 line-clamp-2 mt-0.5">{{ $nData['body'] }}</p>
                                            @endif
                                            <p class="text-[10px] text-slate-400 font-semibold mt-1">{{ $notif->created_at?->diffForHumans() }}</p>
                                        </div>
                                    </button>
                                </form>
                            @empty
                                <div class="p-6 text-center text-xs text-slate-400">
                                    No notifications yet.
                                </div>
                            @endforelse
                        </div>

                        <div class="px-4 py-2.5 border-t border-slate-100 bg-slate-50/60 text-center">
                            <a href="{{ route('notifications.index') }}"
                                class="text-[11px] font-extrabold text-emerald-700 hover:text-emerald-900 hover:underline">
                                View All Notifications &rarr;
                            </a>
                        </div>
                    </div>
                </div>

                <span
                    class="font-bold text-xs text-emerald-800 bg-emerald-50 border border-emerald-200 px-3 py-1.5 rounded-xl">
                    {{ Auth::user()->operatingUnit?->name ?? 'Central Planning Office' }}
                </span>
            </div>
        </header>

        <!-- Main Content Workspace (Corner-Optimized Padding) -->
        <main class="flex-1 overflow-y-auto p-5 lg:p-6 space-y-5">
            @yield('content')
        </main>
    </div>

    <!-- Live PST Clock & Sidebar Toggle Script -->
    <script>
        function syncSidebarToggleUi() {
            const isCollapsed = document.documentElement.classList.contains('sidebar-collapsed');
            const btn = document.getElementById('sidebarToggleBtn');
            const hideIcon = document.getElementById('sidebarIconHide');
            const showIcon = document.getElementById('sidebarIconShow');
            if (btn) {
                btn.setAttribute('aria-expanded', String(!isCollapsed));
                btn.setAttribute('data-tooltip', isCollapsed ? 'Show sidebar' : 'Hide sidebar');
            }
            if (hideIcon) hideIcon.classList.toggle('hidden', isCollapsed);
            if (showIcon) showIcon.classList.toggle('hidden', !isCollapsed);
        }

        function toggleAppSidebar() {
            const isCollapsed = document.documentElement.classList.toggle('sidebar-collapsed');
            try {
                localStorage.setItem('bpi_ims_sidebar_collapsed', isCollapsed ? '1' : '0');
            } catch (e) {}
            syncSidebarToggleUi();
        }

        document.addEventListener('DOMContentLoaded', syncSidebarToggleUi);

        function updatePST() {
            const options = {
                timeZone: 'Asia/Manila',
                weekday: 'short',
                month: 'short',
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                hour12: true
            };
            const formatter = new Intl.DateTimeFormat('en-US', options);
            const el = document.getElementById('app-pst-clock');
            if (el) el.textContent = formatter.format(new Date()) + ' PST';
        }
        setInterval(updatePST, 1000);
        updatePST();

        function toggleNotificationDropdown() {
            const panel = document.getElementById('appNotificationDropdown');
            const btn = document.getElementById('appNotificationBellBtn');
            if (!panel || !btn) return;
            const willOpen = panel.classList.contains('hidden');
            panel.classList.toggle('hidden', !willOpen);
            btn.setAttribute('aria-expanded', String(willOpen));
        }

        async function markAllNotificationsRead() {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || @json(csrf_token());
            try {
                const res = await fetch(@json(route('notifications.read-all')), {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                });
                if (!res.ok) return;
                document.getElementById('appNotificationUnreadBadge')?.classList.add('hidden');
                const countPill = document.getElementById('appNotificationDropdownCount');
                if (countPill) {
                    countPill.textContent = '0 unread';
                    countPill.className = 'px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-slate-200 text-slate-600';
                }
                document.getElementById('appNotificationMarkAllBtn')?.classList.add('hidden');
                document.querySelectorAll('#appNotificationList button').forEach((btn) => {
                    btn.classList.remove('bg-emerald-50/40', 'hover:bg-emerald-50/80');
                    btn.classList.add('bg-white', 'hover:bg-slate-50');
                });
            } catch (e) {}
        }

        document.addEventListener('click', function(e) {
            const shell = document.getElementById('appNotificationBellShell');
            const panel = document.getElementById('appNotificationDropdown');
            const btn = document.getElementById('appNotificationBellBtn');
            if (shell && panel && !panel.classList.contains('hidden') && !shell.contains(e.target)) {
                panel.classList.add('hidden');
                if (btn) btn.setAttribute('aria-expanded', 'false');
            }
        });
    </script>

    <!-- Universal Tooltip for Truncated Texts & Items with Tooltips -->
    <script>
        (function() {
            let tooltipEl = null;
            let tooltipTimer = null;
            let activeTarget = null;

            function getOrCreateTooltip() {
                if (!tooltipEl) {
                    tooltipEl = document.createElement('div');
                    tooltipEl.id = 'app-floating-tooltip';
                    tooltipEl.className = 'fixed hidden z-[9999] px-2.5 py-1.5 text-xs font-semibold text-white bg-slate-900/95 backdrop-blur-sm rounded-lg shadow-2xl border border-slate-700/80 pointer-events-none transition-opacity duration-150 max-w-sm whitespace-normal leading-snug break-words';
                    document.body.appendChild(tooltipEl);
                }
                return tooltipEl;
            }

            function isTruncated(el) {
                return (el.scrollWidth > el.clientWidth + 1) || (el.scrollHeight > el.clientHeight + 1);
            }

            function findTooltipTarget(target) {
                if (!target || target === document.body || target === document.documentElement) return null;

                // Priority 1: Explicit data-tooltip
                const dataTooltipEl = target.closest('[data-tooltip]');
                if (dataTooltipEl && dataTooltipEl.getAttribute('data-tooltip')?.trim()) {
                    return { el: dataTooltipEl, text: dataTooltipEl.getAttribute('data-tooltip').trim() };
                }

                // Priority 2: Truncated elements (.truncate, line-clamp)
                const truncateEl = target.closest('.truncate, [class*="line-clamp"], [style*="text-overflow: ellipsis"]');
                if (truncateEl) {
                    const text = truncateEl.getAttribute('title') || truncateEl.getAttribute('data-orig-title') || truncateEl.innerText.trim();
                    if (text && isTruncated(truncateEl)) {
                        return { el: truncateEl, text: text };
                    }
                }

                // Priority 3: Elements with native title
                const titleEl = target.closest('[title]');
                if (titleEl && titleEl.getAttribute('title')?.trim()) {
                    return { el: titleEl, text: titleEl.getAttribute('title').trim() };
                }

                return null;
            }

            document.addEventListener('mouseover', function(e) {
                const info = findTooltipTarget(e.target);
                if (!info || !info.text) return;

                activeTarget = info.el;
                const text = info.text;

                // Temporarily stash title to prevent double-tooltip with native browser tooltip
                if (activeTarget.hasAttribute('title')) {
                    activeTarget.setAttribute('data-orig-title', activeTarget.getAttribute('title'));
                    activeTarget.removeAttribute('title');
                }

                clearTimeout(tooltipTimer);
                tooltipTimer = setTimeout(() => {
                    if (activeTarget !== info.el) return;
                    const tip = getOrCreateTooltip();
                    tip.textContent = text;
                    tip.classList.remove('hidden');
                    tip.style.opacity = '1';

                    const rect = activeTarget.getBoundingClientRect();
                    const tipRect = tip.getBoundingClientRect();

                    let top = rect.top - tipRect.height - 8;
                    let left = rect.left + (rect.width - tipRect.width) / 2;

                    // If overflows top of viewport, flip below
                    if (top < 8) {
                        top = rect.bottom + 8;
                    }
                    // Keep horizontally within viewport
                    if (left < 8) left = 8;
                    if (left + tipRect.width > window.innerWidth - 8) {
                        left = window.innerWidth - tipRect.width - 8;
                    }

                    tip.style.top = `${top}px`;
                    tip.style.left = `${left}px`;
                }, 150);
            });

            function hideTooltip() {
                clearTimeout(tooltipTimer);
                if (activeTarget) {
                    if (activeTarget.hasAttribute('data-orig-title')) {
                        activeTarget.setAttribute('title', activeTarget.getAttribute('data-orig-title'));
                        activeTarget.removeAttribute('data-orig-title');
                    }
                    activeTarget = null;
                }
                if (tooltipEl) {
                    tooltipEl.classList.add('hidden');
                    tooltipEl.style.opacity = '0';
                }
            }

            document.addEventListener('mouseout', function(e) {
                if (activeTarget && (!activeTarget.contains(e.relatedTarget))) {
                    hideTooltip();
                }
            });

            window.addEventListener('scroll', hideTooltip, true);
        })();
    </script>

    @if (session('status') || session('error'))
        @php
            $toastIsError = (bool) session('error');
            $toastMessage = session('error') ?? session('status');
        @endphp
        <div id="appToastContainer"
            role="{{ $toastIsError ? 'alert' : 'status' }}"
            aria-live="polite"
            class="fixed top-5 right-5 z-[100] w-[min(420px,calc(100vw-2rem))] pointer-events-auto transition-all duration-300 ease-out transform translate-y-0 opacity-100">
            <div class="relative overflow-hidden rounded-2xl bg-white/95 backdrop-blur-md border {{ $toastIsError ? 'border-rose-200 shadow-lg shadow-rose-900/10' : 'border-emerald-200 shadow-lg shadow-emerald-900/10' }} p-4 flex items-start gap-3">
                <div class="w-8 h-8 rounded-xl {{ $toastIsError ? 'bg-rose-100 text-rose-600' : 'bg-emerald-100 text-emerald-600' }} flex items-center justify-center shrink-0">
                    @if ($toastIsError)
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    @else
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                        </svg>
                    @endif
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-[11px] font-black uppercase tracking-wider {{ $toastIsError ? 'text-rose-700' : 'text-emerald-700' }}">
                        {{ $toastIsError ? 'Action Required' : 'Success' }}
                    </p>
                    <p class="text-xs font-semibold text-slate-700 mt-0.5 leading-relaxed">{{ $toastMessage }}</p>
                </div>
                <button type="button" onclick="dismissAppToast()"
                    aria-label="Dismiss notification"
                    class="p-1 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
                <div id="appToastProgress"
                    class="absolute bottom-0 left-0 h-0.5 {{ $toastIsError ? 'bg-rose-500' : 'bg-emerald-500' }} transition-all ease-linear"
                    style="width: 100%; transition-duration: 5500ms;"></div>
            </div>
        </div>
        <script>
            function dismissAppToast() {
                const toast = document.getElementById('appToastContainer');
                if (!toast) return;
                toast.classList.add('opacity-0', '-translate-y-2');
                toast.classList.remove('opacity-100', 'translate-y-0');
                setTimeout(() => toast.remove(), 300);
            }
            document.addEventListener('DOMContentLoaded', function() {
                const progress = document.getElementById('appToastProgress');
                if (progress) {
                    requestAnimationFrame(() => {
                        progress.style.width = '0%';
                    });
                }
                setTimeout(dismissAppToast, 5500);
            });
        </script>
    @endif

    <!-- Modern App Confirm / Alert Modal -->
    <div id="appConfirmModal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="appConfirmTitle"
        class="hidden fixed inset-0 z-[110] items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs">
        <div id="appConfirmCard"
            class="bg-white rounded-2xl max-w-md w-full shadow-2xl border border-slate-200 overflow-hidden transform transition-all duration-150 scale-95 opacity-0">
            <div class="p-5 flex items-start gap-3.5">
                <div id="appConfirmIconWrap"
                    class="w-10 h-10 rounded-xl bg-amber-100 text-amber-600 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
                    </svg>
                </div>
                <div class="flex-1 min-w-0">
                    <h3 id="appConfirmTitle" class="font-extrabold text-slate-900 text-sm">Confirm Action</h3>
                    <p id="appConfirmMessage" class="text-xs text-slate-600 mt-1 leading-relaxed"></p>
                </div>
                <button type="button" onclick="resolveAppDialog(false)" aria-label="Close"
                    class="p-1 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            <div class="px-5 py-3.5 bg-slate-50 border-t border-slate-100 flex items-center justify-end gap-2">
                <button type="button" id="appConfirmCancelBtn" onclick="resolveAppDialog(false)"
                    class="px-3.5 py-2 rounded-xl bg-white border border-slate-200 text-slate-700 font-bold text-xs hover:bg-slate-100 transition">
                    Cancel
                </button>
                <button type="button" id="appConfirmOkBtn" onclick="resolveAppDialog(true)"
                    class="px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-extrabold text-xs shadow-sm transition">
                    Confirm
                </button>
            </div>
        </div>
    </div>

    <script>
        (function() {
            const modal = document.getElementById('appConfirmModal');
            const card = document.getElementById('appConfirmCard');
            const titleEl = document.getElementById('appConfirmTitle');
            const msgEl = document.getElementById('appConfirmMessage');
            const iconWrap = document.getElementById('appConfirmIconWrap');
            const okBtn = document.getElementById('appConfirmOkBtn');
            const cancelBtn = document.getElementById('appConfirmCancelBtn');

            const TONES = {
                amber: {
                    icon: 'w-10 h-10 rounded-xl bg-amber-100 text-amber-600 flex items-center justify-center shrink-0',
                    btn: 'px-4 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-extrabold text-xs shadow-sm transition',
                },
                emerald: {
                    icon: 'w-10 h-10 rounded-xl bg-emerald-100 text-emerald-600 flex items-center justify-center shrink-0',
                    btn: 'px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-xs shadow-sm transition',
                },
                indigo: {
                    icon: 'w-10 h-10 rounded-xl bg-indigo-100 text-indigo-600 flex items-center justify-center shrink-0',
                    btn: 'px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-extrabold text-xs shadow-sm transition',
                },
                rose: {
                    icon: 'w-10 h-10 rounded-xl bg-rose-100 text-rose-600 flex items-center justify-center shrink-0',
                    btn: 'px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-extrabold text-xs shadow-sm transition',
                },
            };

            let pendingResolver = null;

            function openDialog(opts) {
                if (!modal || !card) return Promise.resolve(false);

                const tone = TONES[opts.tone] || TONES.amber;
                titleEl.textContent = opts.title || (opts.alertOnly ? 'Notice' : 'Confirm Action');
                msgEl.textContent = opts.message || '';
                iconWrap.className = tone.icon;
                okBtn.className = tone.btn;
                okBtn.textContent = opts.confirmLabel || (opts.alertOnly ? 'Got it' : 'Confirm');
                cancelBtn.textContent = opts.cancelLabel || 'Cancel';
                cancelBtn.classList.toggle('hidden', Boolean(opts.alertOnly));

                modal.classList.remove('hidden');
                modal.classList.add('flex');
                requestAnimationFrame(() => {
                    card.classList.remove('scale-95', 'opacity-0');
                    card.classList.add('scale-100', 'opacity-100');
                });
                setTimeout(() => okBtn.focus(), 20);

                return new Promise(resolve => {
                    pendingResolver = resolve;
                });
            }

            window.resolveAppDialog = function(confirmed) {
                if (!modal || !card) return;
                card.classList.add('scale-95', 'opacity-0');
                card.classList.remove('scale-100', 'opacity-100');
                const resolve = pendingResolver;
                pendingResolver = null;
                setTimeout(() => {
                    modal.classList.add('hidden');
                    modal.classList.remove('flex');
                    if (resolve) resolve(Boolean(confirmed));
                }, 140);
            };

            window.appConfirm = function(opts) {
                return openDialog(typeof opts === 'string' ? { message: opts } : (opts || {}));
            };

            window.appAlert = function(message, title = 'Notice', tone = 'amber') {
                return openDialog({ title, message, tone, alertOnly: true }).then(() => undefined);
            };

            document.addEventListener('submit', function(e) {
                if (e.defaultPrevented) return;
                const form = e.target;
                if (!(form instanceof HTMLFormElement)) return;
                const submitter = e.submitter || form.querySelector('button[type="submit"], input[type="submit"]');
                if (submitter && submitter.disabled) {
                    e.preventDefault();
                    return;
                }
                const msg = form.getAttribute('data-confirm');
                if (!msg) return;
                e.preventDefault();
                openDialog({
                    title: form.getAttribute('data-confirm-title') || 'Confirm Action',
                    message: msg,
                    confirmLabel: form.getAttribute('data-confirm-button') || 'Confirm',
                    tone: form.getAttribute('data-confirm-tone') || 'amber',
                }).then(confirmed => {
                    if (confirmed) {
                        HTMLFormElement.prototype.submit.call(form);
                    }
                });
            });

            if (modal) {
                modal.addEventListener('click', function(e) {
                    if (e.target === modal) window.resolveAppDialog(false);
                });
            }

            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape' && modal && !modal.classList.contains('hidden')) {
                    window.resolveAppDialog(false);
                }
            });
        })();
    </script>

    <!-- Global Search Command Palette Modal (Ctrl+K) -->
    <div id="globalSearchModal"
        class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs items-start justify-center pt-16 sm:pt-24 px-4"
        role="dialog" aria-modal="true" aria-labelledby="globalSearchModalInput">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl w-full max-w-2xl overflow-hidden flex flex-col max-h-[75vh]">
            <div class="flex items-center gap-3 px-4 py-3 border-b border-slate-200/80 bg-slate-50/70">
                <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                        d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                </svg>
                <input type="text" id="globalSearchModalInput" autocomplete="off"
                    placeholder="Search PAPs, indicators, BED-2 plans, fund sources, operating units..."
                    class="flex-1 bg-transparent text-sm font-semibold text-slate-900 placeholder-slate-400 focus:outline-none">
                <button type="button" onclick="closeGlobalSearchModal()"
                    class="px-2 py-0.5 rounded-md bg-white border border-slate-200 text-[10px] font-bold text-slate-500 hover:text-slate-700">
                    ESC
                </button>
            </div>

            <div id="globalSearchResults" class="overflow-y-auto divide-y divide-slate-100 p-2 text-xs min-h-[180px]">
                <div class="py-8 text-center text-slate-400 font-semibold">
                    Type to search across BPI-IPMS or pick a quick action...
                </div>
            </div>

            <div class="px-4 py-2 border-t border-slate-100 bg-slate-50/80 flex items-center justify-between text-[10.5px] text-slate-400 font-semibold">
                <div class="flex items-center gap-3">
                    <span><kbd class="px-1.5 py-0.5 rounded bg-white border border-slate-200 text-slate-600">&uarr;&darr;</kbd> Navigate</span>
                    <span><kbd class="px-1.5 py-0.5 rounded bg-white border border-slate-200 text-slate-600">Enter</kbd> Open</span>
                    <span><kbd class="px-1.5 py-0.5 rounded bg-white border border-slate-200 text-slate-600">Esc</kbd> Close</span>
                </div>
                <span id="globalSearchStatus">Ready</span>
            </div>
        </div>
    </div>

    <script>
        (function() {
            const modal = document.getElementById('globalSearchModal');
            const input = document.getElementById('globalSearchModalInput');
            const resultsEl = document.getElementById('globalSearchResults');
            const statusEl = document.getElementById('globalSearchStatus');
            const searchEndpoint = @json(route('global-search'));

            if (!modal || !input || !resultsEl) {
                return;
            }

            let debounceTimer = null;
            let activeIndex = -1;
            let flatLinks = [];
            let activeController = null;

            const BADGE_CLASSES = {
                emerald: 'bg-emerald-50 text-emerald-700 border-emerald-200',
                indigo: 'bg-indigo-50 text-indigo-700 border-indigo-200',
                purple: 'bg-purple-50 text-purple-700 border-purple-200',
                sky: 'bg-sky-50 text-sky-700 border-sky-200',
                amber: 'bg-amber-50 text-amber-800 border-amber-200',
                slate: 'bg-slate-100 text-slate-600 border-slate-200',
            };

            function renderGroups(groups, query) {
                resultsEl.innerHTML = '';
                flatLinks = [];
                activeIndex = -1;

                if (!Array.isArray(groups) || groups.length === 0) {
                    const empty = document.createElement('div');
                    empty.className = 'py-10 text-center text-slate-400 font-semibold';
                    empty.textContent = query
                        ? `No matches found for "${query}".`
                        : 'No quick navigation items available.';
                    resultsEl.appendChild(empty);
                    if (statusEl) statusEl.textContent = '0 results';
                    return;
                }

                let totalCount = 0;
                groups.forEach((group) => {
                    if (!group.items || group.items.length === 0) {
                        return;
                    }
                    const section = document.createElement('div');
                    section.className = 'py-1.5';

                    const heading = document.createElement('div');
                    heading.className = 'px-3 py-1 text-[10px] font-black uppercase tracking-wider text-slate-400';
                    heading.textContent = group.group;
                    section.appendChild(heading);

                    group.items.forEach((item) => {
                        const rowIndex = flatLinks.length;
                        const link = document.createElement('a');
                        link.href = item.url;
                        link.dataset.index = String(rowIndex);
                        link.className = 'global-search-item flex items-center justify-between gap-3 px-3 py-2 rounded-xl hover:bg-emerald-50/70 transition group';

                        const left = document.createElement('div');
                        left.className = 'min-w-0';

                        const title = document.createElement('div');
                        title.className = 'font-bold text-slate-800 group-hover:text-emerald-800 truncate';
                        title.textContent = item.title;

                        const subtitle = document.createElement('div');
                        subtitle.className = 'text-[11px] text-slate-400 truncate mt-0.5';
                        subtitle.textContent = item.subtitle || '';

                        left.appendChild(title);
                        if (item.subtitle) {
                            left.appendChild(subtitle);
                        }

                        const right = document.createElement('div');
                        right.className = 'flex items-center gap-2 shrink-0';

                        if (item.badge) {
                            const badge = document.createElement('span');
                            const tone = BADGE_CLASSES[item.badge_tone] || BADGE_CLASSES.slate;
                            badge.className = `px-2 py-0.5 rounded-full text-[10px] font-extrabold border ${tone}`;
                            badge.textContent = item.badge;
                            right.appendChild(badge);
                        }

                        link.appendChild(left);
                        link.appendChild(right);
                        section.appendChild(link);
                        flatLinks.push(link);
                        totalCount++;
                    });

                    resultsEl.appendChild(section);
                });

                if (statusEl) {
                    statusEl.textContent = `${totalCount} ${totalCount === 1 ? 'result' : 'results'}`;
                }
                if (flatLinks.length > 0) {
                    setActiveIndex(0);
                }
            }

            function setActiveIndex(idx) {
                flatLinks.forEach((el, i) => {
                    const isSelected = i === idx;
                    el.classList.toggle('bg-emerald-50', isSelected);
                    el.classList.toggle('ring-1', isSelected);
                    el.classList.toggle('ring-emerald-300', isSelected);
                    el.setAttribute('aria-selected', isSelected ? 'true' : 'false');
                    if (isSelected) {
                        el.scrollIntoView({ block: 'nearest' });
                    }
                });
                activeIndex = idx;
            }

            async function performSearch(query) {
                if (activeController) {
                    activeController.abort();
                }
                activeController = new AbortController();
                if (statusEl) statusEl.textContent = 'Searching...';

                try {
                    const url = `${searchEndpoint}?q=${encodeURIComponent(query)}`;
                    const res = await fetch(url, {
                        headers: { 'Accept': 'application/json' },
                        signal: activeController.signal,
                    });
                    if (!res.ok) {
                        throw new Error('Search failed');
                    }
                    const data = await res.json();
                    renderGroups(data.groups || [], query);
                } catch (err) {
                    if (err && err.name === 'AbortError') {
                        return;
                    }
                    if (statusEl) statusEl.textContent = 'Error loading results';
                }
            }

            window.openGlobalSearchModal = function() {
                modal.classList.remove('hidden');
                modal.classList.add('flex');
                setTimeout(() => {
                    input.focus();
                    input.select();
                }, 10);
                performSearch(input.value.trim());
            };

            window.closeGlobalSearchModal = function() {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
            };

            input.addEventListener('input', function() {
                const q = input.value.trim();
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(() => performSearch(q), 160);
            });

            input.addEventListener('keydown', function(e) {
                if (e.key === 'ArrowDown') {
                    e.preventDefault();
                    if (flatLinks.length > 0) {
                        setActiveIndex((activeIndex + 1) % flatLinks.length);
                    }
                } else if (e.key === 'ArrowUp') {
                    e.preventDefault();
                    if (flatLinks.length > 0) {
                        setActiveIndex((activeIndex - 1 + flatLinks.length) % flatLinks.length);
                    }
                } else if (e.key === 'Enter' && activeIndex >= 0 && flatLinks[activeIndex]) {
                    e.preventDefault();
                    window.location.href = flatLinks[activeIndex].href;
                }
            });

            modal.addEventListener('click', function(e) {
                if (e.target === modal) {
                    window.closeGlobalSearchModal();
                }
            });

            document.addEventListener('keydown', function(e) {
                if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                    e.preventDefault();
                    if (modal.classList.contains('hidden')) {
                        window.openGlobalSearchModal();
                    } else {
                        window.closeGlobalSearchModal();
                    }
                } else if (e.key === 'Escape' && !modal.classList.contains('hidden')) {
                    window.closeGlobalSearchModal();
                }
            });
        })();
    </script>
</body>

</html>
