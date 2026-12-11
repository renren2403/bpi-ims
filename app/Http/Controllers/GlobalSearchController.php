<?php
#GlobalSearchController.php
namespace App\Http\Controllers;

use App\Models\Bed2Plan;
use App\Models\FundSource;
use App\Models\OperatingUnit;
use App\Models\PAP;
use App\Models\PerformanceIndicator;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class GlobalSearchController extends Controller
{
    /**
     * Handle global topbar / Ctrl+K command palette searches scoped to the current user.
     */
    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = Auth::user();
        $query = trim((string) $request->query('q', ''));
        $isAllUnits = $user->can('bed2.manage_all_units')
            || $user->hasAnyRole(['superadmin', 'admin', 'evaluator', 'higher-up']);
        $isPmoOrAdmin = $user->hasAnyRole(['superadmin', 'admin', 'evaluator']);
        $canManageUsers = $user->hasAnyRole(['superadmin', 'admin'])
            || $user->can('users.view')
            || $user->can('users.manage');

        $groups = [];

        // 1. Quick Navigation & Actions
        $navItems = $this->buildNavigationItems($user, $isPmoOrAdmin, $canManageUsers);
        if ($query !== '') {
            $needle = mb_strtolower($query);
            $navItems = array_values(array_filter($navItems, function (array $item) use ($needle): bool {
                $haystack = mb_strtolower($item['title'].' '.$item['subtitle'].' '.($item['keywords'] ?? ''));

                return str_contains($haystack, $needle);
            }));
        }
        if (! empty($navItems)) {
            $groups[] = [
                'group' => $query === '' ? 'Quick Navigation' : 'Pages & Actions',
                'items' => $query === '' ? $navItems : array_slice($navItems, 0, 6),
            ];
        }

        if ($query === '') {
            return response()->json([
                'query' => $query,
                'groups' => $groups,
            ]);
        }

        // 2. Programs & PAPs
        if ($user->can('paps.view') || $user->can('bed2.view') || $isAllUnits || $user->hasAnyRole(['encoder', 'ou-head'])) {
            $paps = PAP::query()
                ->where('is_active', true)
                ->where(function ($q) use ($query): void {
                    $q->where('code', 'like', "%{$query}%")
                        ->orWhere('name', 'like', "%{$query}%")
                        ->orWhere('category', 'like', "%{$query}%");
                })
                ->orderBy('code')
                ->limit(5)
                ->get();

            if ($paps->isNotEmpty()) {
                $canOpenPapsAdmin = $isPmoOrAdmin || ($user->can('paps.create') && $user->can('paps.edit'));
                $groups[] = [
                    'group' => 'Programs & PAPs',
                    'items' => $paps->map(function (PAP $pap) use ($canOpenPapsAdmin): array {
                        return [
                            'title' => Str::limit($pap->name, 75),
                            'subtitle' => trim(($pap->code ? "{$pap->code} • " : '').($pap->category ?? 'Program')),
                            'badge' => $pap->code ?: 'PAP',
                            'badge_tone' => 'purple',
                            'url' => $canOpenPapsAdmin
                                ? route('admin.paps.index', ['search' => $pap->code ?: $pap->name])
                                : route('bed2-plans.index', ['pap_id' => $pap->id]),
                        ];
                    })->all(),
                ];
            }
        }

        // 3. Performance Indicators (OU-scoped for non-privileged roles)
        $indicatorsQuery = PerformanceIndicator::with('pap')
            ->where('is_active', true)
            ->where(function ($q) use ($query): void {
                $q->where('code', 'like', "%{$query}%")
                    ->orWhere('name', 'like', "%{$query}%")
                    ->orWhere('activity', 'like', "%{$query}%")
                    ->orWhere('sub_program', 'like', "%{$query}%")
                    ->orWhere('sub_group', 'like', "%{$query}%");
            });

        if (! $isAllUnits && $user->operating_unit_id) {
            $indicatorsQuery->where(function ($q) use ($user): void {
                $q->whereNull('operating_unit_id')
                    ->orWhere('operating_unit_id', $user->operating_unit_id);
            });
        }

        $indicators = $indicatorsQuery->orderBy('code')->limit(5)->get();
        if ($indicators->isNotEmpty()) {
            $groups[] = [
                'group' => 'Performance Indicators',
                'items' => $indicators->map(function (PerformanceIndicator $ind): array {
                    $contextParts = array_filter([$ind->code, $ind->activity, $ind->pap?->code]);

                    return [
                        'title' => Str::limit($ind->name, 80),
                        'subtitle' => ! empty($contextParts) ? implode(' • ', $contextParts) : 'Indicator',
                        'badge' => strtoupper($ind->type ?? 'output'),
                        'badge_tone' => $ind->type === 'outcome' ? 'purple' : 'sky',
                        'url' => route('bed2-plans.index', ['search' => $ind->code ?: Str::limit($ind->name, 40, '')]),
                    ];
                })->all(),
            ];
        }

        // 4. BED-2 Target Plans (strictly OU-isolated for encoders / heads)
        $plansQuery = Bed2Plan::with(['operatingUnit', 'fundSource', 'performanceIndicator'])
            ->where(function ($q) use ($query): void {
                $q->whereHas('performanceIndicator', function ($iq) use ($query): void {
                    $iq->where('name', 'like', "%{$query}%")
                        ->orWhere('code', 'like', "%{$query}%");
                })
                    ->orWhereHas('fundSource', function ($fq) use ($query): void {
                        $fq->where('code', 'like', "%{$query}%")
                            ->orWhere('name', 'like', "%{$query}%");
                    })
                    ->orWhereHas('operatingUnit', function ($oq) use ($query): void {
                        $oq->where('code', 'like', "%{$query}%")
                            ->orWhere('name', 'like', "%{$query}%");
                    });

                if (ctype_digit($query) && strlen($query) === 4) {
                    $q->orWhere('year', (int) $query);
                }
            });

        if (! $isAllUnits && $user->operating_unit_id) {
            $plansQuery->where('operating_unit_id', $user->operating_unit_id);
        } elseif (! $isAllUnits) {
            $plansQuery->whereRaw('1 = 0');
        }

        $plans = $plansQuery->orderByDesc('year')->limit(5)->get();
        if ($plans->isNotEmpty()) {
            $groups[] = [
                'group' => 'BED-2 Target Plans',
                'items' => $plans->map(function (Bed2Plan $plan): array {
                    $ouCode = $plan->operatingUnit?->code ?? 'OU';
                    $fsCode = $plan->fundSource?->code ?? FundSource::DEFAULT_CODE;

                    return [
                        'title' => Str::limit($plan->performanceIndicator?->name ?? "BED-2 #{$plan->id}", 75),
                        'subtitle' => "FY {$plan->year} • {$ouCode} • {$fsCode} • Target: ".number_format((float) $plan->annual_target, 2),
                        'badge' => $plan->statusLabel(),
                        'badge_tone' => $plan->status === 'approved' ? 'emerald' : 'amber',
                        'url' => route('bed2-plans.show', $plan),
                    ];
                })->all(),
            ];
        }

        // 5. Funding Sources
        $fundSources = FundSource::query()
            ->where('is_active', true)
            ->where(function ($q) use ($query): void {
                $q->where('code', 'like', "%{$query}%")
                    ->orWhere('name', 'like', "%{$query}%");
            })
            ->orderBy('code')
            ->limit(4)
            ->get();

        if ($fundSources->isNotEmpty()) {
            $groups[] = [
                'group' => 'Funding Sources',
                'items' => $fundSources->map(function (FundSource $fs) use ($isPmoOrAdmin): array {
                    return [
                        'title' => "[{$fs->code}] {$fs->name}",
                        'subtitle' => $isPmoOrAdmin ? 'Filter BED-2 plans or manage in Governance' : 'View BED-2 plans for this fund source',
                        'badge' => $fs->code,
                        'badge_tone' => 'indigo',
                        'url' => route('bed2-plans.index', ['fund_source_id' => $fs->id]),
                    ];
                })->all(),
            ];
        }

        // 6. Operating Units (All units for privileged roles; own unit only otherwise)
        $ouQuery = OperatingUnit::query()
            ->where('is_active', true)
            ->where(function ($q) use ($query): void {
                $q->where('code', 'like', "%{$query}%")
                    ->orWhere('name', 'like', "%{$query}%")
                    ->orWhere('type', 'like', "%{$query}%");
            });

        if (! $isAllUnits && $user->operating_unit_id) {
            $ouQuery->where('id', $user->operating_unit_id);
        } elseif (! $isAllUnits) {
            $ouQuery->whereRaw('1 = 0');
        }

        $units = $ouQuery->orderBy('code')->limit(5)->get();
        if ($units->isNotEmpty()) {
            $groups[] = [
                'group' => 'Operating Units',
                'items' => $units->map(function (OperatingUnit $ou) use ($isPmoOrAdmin): array {
                    return [
                        'title' => "{$ou->name} ({$ou->code})",
                        'subtitle' => $ou->type ?: 'Operating Unit',
                        'badge' => $ou->code,
                        'badge_tone' => 'emerald',
                        'url' => $isPmoOrAdmin
                            ? route('admin.operating-units.index', ['search' => $ou->code])
                            : route('bed2-plans.index', ['operating_unit_id' => $ou->id]),
                    ];
                })->all(),
            ];
        }

        // 7. User Directory (Strictly restricted to Admins / User Managers)
        if ($canManageUsers) {
            $users = User::with('operatingUnit')
                ->where(function ($q) use ($query): void {
                    $q->where('name', 'like', "%{$query}%")
                        ->orWhere('email', 'like', "%{$query}%")
                        ->orWhere('designation', 'like', "%{$query}%");
                })
                ->orderBy('name')
                ->limit(5)
                ->get();

            if ($users->isNotEmpty()) {
                $groups[] = [
                    'group' => 'Users Directory',
                    'items' => $users->map(function (User $u): array {
                        return [
                            'title' => $u->name,
                            'subtitle' => trim($u->email.($u->operatingUnit ? " • {$u->operatingUnit->code}" : '')),
                            'badge' => $u->is_active ? 'Active' : 'Inactive',
                            'badge_tone' => $u->is_active ? 'emerald' : 'slate',
                            'url' => route('admin.users.index', ['search' => $u->email]),
                        ];
                    })->all(),
                ];
            }
        }

        return response()->json([
            'query' => $query,
            'groups' => $groups,
        ]);
    }

    /**
     * Build permission-aware navigation shortcuts for the command palette.
     *
     * @return list<array<string, string>>
     */
    private function buildNavigationItems(User $user, bool $isPmoOrAdmin, bool $canManageUsers): array
    {
        $items = [
            [
                'title' => 'Command Center Dashboard',
                'subtitle' => 'Return to your role workspace home',
                'badge' => 'Page',
                'badge_tone' => 'slate',
                'keywords' => 'home overview summary',
                'url' => route('dashboard'),
            ],
            [
                'title' => 'BED-2 Physical Target Plans',
                'subtitle' => 'View, filter, export, or endorse annual BED-2 targets',
                'badge' => 'BED-2',
                'badge_tone' => 'emerald',
                'keywords' => 'targets baseline physical plan bed2',
                'url' => route('bed2-plans.index'),
            ],
            [
                'title' => 'BED-2 Baseline Amendments',
                'subtitle' => 'Review mid-year target revisions & v1/v2 version history',
                'badge' => 'v1/v2',
                'badge_tone' => 'amber',
                'keywords' => 'amendments baseline revision supplemental realignment version v1 v2 bed2',
                'url' => route('bed2-plans.amendments.index'),
            ],
            [
                'title' => 'Monthly Accomplishment Reports',
                'subtitle' => 'Encode actuals, RCA, and MOV proof files',
                'badge' => 'Reports',
                'badge_tone' => 'sky',
                'keywords' => 'monthly accomplishment variance rca mov actuals',
                'url' => route('monthly-reports.index'),
            ],
            [
                'title' => 'Quarterly DBM BAR-1 Report',
                'subtitle' => 'Q1-Q4 physical accomplishment rollup, variance & print',
                'badge' => 'BAR-1',
                'badge_tone' => 'indigo',
                'keywords' => 'bar-1 bar1 quarterly physical accomplishment q1 q2 q3 q4',
                'url' => route('quarterly-reports.index'),
            ],
            [
                'title' => 'Notifications Inbox',
                'subtitle' => 'View unread workflow alerts, approvals & reminders',
                'badge' => 'Alerts',
                'badge_tone' => 'amber',
                'keywords' => 'notifications bell inbox alerts unread',
                'url' => route('notifications.index'),
            ],
            [
                'title' => 'My Profile & Password',
                'subtitle' => 'Update account details, avatar, and password',
                'badge' => 'Account',
                'badge_tone' => 'slate',
                'keywords' => 'profile password security email avatar',
                'url' => route('profile.show'),
            ],
        ];

        if ($user->can('bed2.create') || $user->hasAnyRole(['superadmin', 'admin', 'evaluator', 'encoder'])) {
            $items[] = [
                'title' => 'Create / Import BED-2 Worksheet',
                'subtitle' => 'Open spreadsheet editor or import .xlsx / CSV',
                'badge' => 'Action',
                'badge_tone' => 'indigo',
                'keywords' => 'new create bed2 import xlsx excel csv fund source',
                'url' => route('bed2-plans.create'),
            ];
        }

        if ($user->hasAnyRole(['superadmin', 'admin', 'evaluator', 'higher-up'])) {
            $items[] = [
                'title' => 'Printable ManCom Briefing',
                'subtitle' => 'Generate A4 executive management briefing packet',
                'badge' => 'Print',
                'badge_tone' => 'emerald',
                'keywords' => 'mancom briefing executive print a4 packet summary director',
                'url' => route('executive.briefing.print'),
            ];
        }

        if ($user->hasRole('ou-head') || $user->can('bed2.head_endorse')) {
            $items[] = [
                'title' => 'Division Chief Review Inbox',
                'subtitle' => 'Inspect pending division BED-2 submissions',
                'badge' => 'Review',
                'badge_tone' => 'amber',
                'keywords' => 'for review head endorse comments',
                'url' => route('head.reviews.index'),
            ];
        }

        if (! $user->hasRole('higher-up')) {
            $items[] = [
                'title' => 'Unlock Requests Desk',
                'subtitle' => 'Request or review closed reporting window unlocks',
                'badge' => 'Locks',
                'badge_tone' => 'amber',
                'keywords' => 'unlock closed period request',
                'url' => route('unlock-requests.index'),
            ];
        }

        if ($isPmoOrAdmin || $user->can('operating_units.manage')) {
            $items[] = [
                'title' => 'Operating Units Registry',
                'subtitle' => 'Manage divisions, national centers, and research stations',
                'badge' => 'Governance',
                'badge_tone' => 'emerald',
                'keywords' => 'operating units divisions stations centers',
                'url' => route('admin.operating-units.index'),
            ];
        }

        if ($isPmoOrAdmin || $user->can('fund_sources.manage')) {
            $items[] = [
                'title' => 'Funding Sources Registry',
                'subtitle' => 'Add or edit BED-2 funding sources (GAA, Rice, Corn, HVCDP)',
                'badge' => 'Governance',
                'badge_tone' => 'indigo',
                'keywords' => 'funding sources fund source gaa rice corn hvcdp',
                'url' => route('admin.fund-sources.index'),
            ];
        }

        if ($isPmoOrAdmin || ($user->can('paps.create') && $user->can('paps.edit'))) {
            $items[] = [
                'title' => 'Programs & PAPs Catalog',
                'subtitle' => 'Manage programs and key performance indicators',
                'badge' => 'Governance',
                'badge_tone' => 'purple',
                'keywords' => 'paps programs indicators catalog',
                'url' => route('admin.paps.index'),
            ];
        }

        if ($isPmoOrAdmin || $user->can('reporting_periods.manage')) {
            $items[] = [
                'title' => 'Reporting Cycle Rules',
                'subtitle' => 'Open/close monthly cycles and broadcast reminders',
                'badge' => 'Governance',
                'badge_tone' => 'emerald',
                'keywords' => 'reporting periods cycle open close reminder broadcast',
                'url' => route('admin.reporting-periods.index'),
            ];
        }

        if ($isPmoOrAdmin || $user->can('highlights.manage')) {
            $items[] = [
                'title' => 'OU Highlights Bulletin',
                'subtitle' => 'Manage landing page division highlights, stories & photos',
                'badge' => 'Governance',
                'badge_tone' => 'amber',
                'keywords' => 'ou highlights news spotlight bulletin landing photo',
                'url' => route('admin.ou-highlights.index'),
            ];
        }

        if ($canManageUsers) {
            $items[] = [
                'title' => 'User Management Directory',
                'subtitle' => 'Approve registrations, manage staff accounts and resets',
                'badge' => 'Admin',
                'badge_tone' => 'slate',
                'keywords' => 'users accounts approvals reset password',
                'url' => route('admin.users.index'),
            ];
        }

        if ($user->hasAnyRole(['superadmin', 'admin']) || $user->can('roles.manage')) {
            $items[] = [
                'title' => 'Roles & Permissions Matrix',
                'subtitle' => 'Configure role capabilities and permissions',
                'badge' => 'Admin',
                'badge_tone' => 'slate',
                'keywords' => 'roles permissions rbac matrix',
                'url' => route('admin.roles-permissions.index'),
            ];
        }

        if ($isPmoOrAdmin || $user->can('audit_logs.view')) {
            $items[] = [
                'title' => 'Audit & Security Logs',
                'subtitle' => 'Review immutable activity and login history',
                'badge' => 'Security',
                'badge_tone' => 'slate',
                'keywords' => 'audit logs history security trail',
                'url' => route('admin.audit-logs.index'),
            ];
        }

        if ($user->hasAnyRole(['superadmin', 'admin'])) {
            $items[] = [
                'title' => 'System Health & Operations',
                'subtitle' => 'Monitor queues, scheduler heartbeat, reminders & backups',
                'badge' => 'Ops',
                'badge_tone' => 'emerald',
                'keywords' => 'system health backup queue failed jobs scheduler preflight reminders',
                'url' => route('admin.system-health.index'),
            ];
        }

        return $items;
    }
}
