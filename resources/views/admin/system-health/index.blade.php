@extends('layouts.app')
@section('title', 'System Health & Production Operations')

@section('content')
    <div class="space-y-4">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row justify-between sm:items-center gap-3">
            <div>
                <div class="flex items-center gap-2">
                    <h2 class="text-xl font-black text-slate-900 tracking-tight">System Health &amp; Operations</h2>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider {{ $appEnv === 'production' ? 'bg-emerald-100 text-emerald-800 border border-emerald-200' : 'bg-amber-100 text-amber-800 border border-amber-200' }}">
                        {{ strtoupper($appEnv) }}
                    </span>
                </div>
                <p class="text-xs text-slate-500 mt-0.5">
                    Runtime diagnostics, queue monitoring, automated reporting reminders, and database backup management.
                </p>
            </div>
            <div class="flex items-center gap-2 text-[11px] font-bold text-slate-500">
                <span class="px-2.5 py-1 rounded-lg bg-white border border-slate-200">PHP {{ $phpVersion }}</span>
                <span class="px-2.5 py-1 rounded-lg bg-white border border-slate-200">Laravel {{ $laravelVersion }}</span>
                <span class="px-2.5 py-1 rounded-lg bg-white border border-slate-200">Disk Free: {{ $diskFreeHuman }}</span>
            </div>
        </div>

        @if (session('status'))
            <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs font-bold">
                {{ session('status') }}
            </div>
        @endif

        @if (session('error'))
            <div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-900 text-xs font-bold">
                {{ session('error') }}
            </div>
        @endif

        <!-- KPI Strip -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <div class="bg-white p-4 rounded-xl border border-slate-200/80 shadow-2xs">
                <p class="text-[10px] font-black uppercase tracking-wider text-slate-400">Database Connectivity</p>
                <div class="flex items-center gap-2 mt-1.5">
                    <span class="w-2.5 h-2.5 rounded-full {{ $dbConnected ? 'bg-emerald-500' : 'bg-rose-500' }}"></span>
                    <span class="text-base font-black text-slate-900">{{ $dbConnected ? 'Connected' : 'Error' }}</span>
                </div>
                <p class="text-[11px] text-slate-500 mt-1">Driver: <strong class="uppercase">{{ $dbDriver }}</strong></p>
            </div>

            <div class="bg-white p-4 rounded-xl border border-slate-200/80 shadow-2xs">
                <p class="text-[10px] font-black uppercase tracking-wider text-slate-400">Queue &amp; Failed Jobs</p>
                <div class="flex items-baseline gap-2 mt-1">
                    <span class="text-xl font-black font-mono text-slate-900">{{ $pendingJobsCount }}</span>
                    <span class="text-xs text-slate-400">/</span>
                    <span class="text-xl font-black font-mono {{ $failedJobsCount > 0 ? 'text-rose-600' : 'text-emerald-700' }}">{{ $failedJobsCount }}</span>
                </div>
                <p class="text-[11px] text-slate-500 mt-0.5">Pending / Failed ({{ $queueConnection }} &bull; Mail: {{ $mailMailer }})</p>
            </div>

            <div class="bg-white p-4 rounded-xl border border-slate-200/80 shadow-2xs">
                <p class="text-[10px] font-black uppercase tracking-wider text-slate-400">Scheduler Heartbeat</p>
                <div class="flex items-center gap-2 mt-1.5">
                    <span class="w-2.5 h-2.5 rounded-full {{ $schedulerHealthy ? 'bg-emerald-500 animate-pulse' : 'bg-amber-500' }}"></span>
                    <span class="text-base font-black text-slate-900">{{ $schedulerHealthy ? 'Active' : 'Waiting' }}</span>
                </div>
                <p class="text-[11px] text-slate-500 mt-1">
                    {{ $heartbeatAt ? 'Last tick '.$heartbeatAt->diffForHumans() : 'No tick recorded yet' }}
                </p>
            </div>

            <div class="bg-white p-4 rounded-xl border border-slate-200/80 shadow-2xs">
                <p class="text-[10px] font-black uppercase tracking-wider text-slate-400">Stored Backups</p>
                <p class="text-xl font-black font-mono text-indigo-700 mt-1">{{ $backups->count() }}</p>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    {{ $activePeriod ? 'Active Cycle: '.$activePeriod->name : $openPeriodsCount.' open cycle(s)' }}
                </p>
            </div>
        </div>

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
            <!-- One-Click Operations -->
            <div class="xl:col-span-2 bg-white p-4 rounded-xl border border-slate-200/80 shadow-2xs space-y-3">
                <div>
                    <h3 class="text-sm font-black text-slate-900">One-Click Operations &amp; Maintenance</h3>
                    <p class="text-[11px] text-slate-500">Trigger cycle synchronization, targeted deadline alerts, or an immediate compressed snapshot.</p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <form method="POST" action="{{ route('admin.system-health.sync-periods') }}" class="p-3 rounded-xl bg-slate-50 border border-slate-200/80 flex flex-col justify-between gap-2.5">
                        @csrf
                        <div>
                            <p class="text-xs font-extrabold text-slate-800">Sync Reporting Windows</p>
                            <p class="text-[11px] text-slate-500 mt-0.5">Open due upcoming cycles and close expired deadlines now.</p>
                        </div>
                        <button type="submit" class="w-full px-3 py-2 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition">
                            Run Period Sync
                        </button>
                    </form>

                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200/80 flex flex-col justify-between gap-2.5">
                        <div>
                            <p class="text-xs font-extrabold text-slate-800">48h Deadline Reminders</p>
                            <p class="text-[11px] text-slate-500 mt-0.5">Email only operating units with pending monthly sheets.</p>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <form method="POST" action="{{ route('admin.system-health.send-reminders') }}" class="flex-1">
                                @csrf
                                <input type="hidden" name="hours" value="48">
                                <input type="hidden" name="dry_run" value="1">
                                <button type="submit" class="w-full px-2.5 py-2 rounded-lg border border-slate-300 bg-white hover:bg-slate-100 text-slate-700 text-xs font-bold transition">
                                    Dry Run
                                </button>
                            </form>
                            <form method="POST" action="{{ route('admin.system-health.send-reminders') }}" class="flex-1">
                                @csrf
                                <input type="hidden" name="hours" value="48">
                                <button type="submit" class="w-full px-2.5 py-2 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold transition">
                                    Send Now
                                </button>
                            </form>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('admin.system-health.backup') }}" class="p-3 rounded-xl bg-slate-50 border border-slate-200/80 flex flex-col justify-between gap-2.5">
                        @csrf
                        <div>
                            <p class="text-xs font-extrabold text-slate-800">Create DB Snapshot</p>
                            <p class="text-[11px] text-slate-500 mt-0.5">Save a compressed backup archive (retains latest 14).</p>
                        </div>
                        <button type="submit" class="w-full px-3 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition">
                            Create Backup Now
                        </button>
                    </form>
                </div>
            </div>

            <!-- Environment & Readiness Checklist -->
            <div class="bg-white p-4 rounded-xl border border-slate-200/80 shadow-2xs space-y-2.5">
                <h3 class="text-sm font-black text-slate-900">Production Readiness Checklist</h3>
                <div class="space-y-2">
                    @foreach ($checks as $check)
                        <div class="flex items-start justify-between gap-2 p-2.5 rounded-lg border {{ $check['ok'] ? 'bg-emerald-50/50 border-emerald-200/70' : 'bg-amber-50/70 border-amber-200' }}">
                            <div>
                                <p class="text-xs font-bold text-slate-800">{{ $check['label'] }}</p>
                                <p class="text-[11px] text-slate-500">{{ $check['detail'] }}</p>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-black {{ $check['ok'] ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                {{ $check['ok'] ? 'PASS' : 'WARN' }}
                            </span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <!-- Stored Backups & Failed Queue Jobs -->
        <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
            <div class="bg-white rounded-xl border border-slate-200/80 shadow-2xs overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between">
                    <h3 class="text-sm font-black text-slate-900">Database Backup Archives</h3>
                    <span class="text-[11px] font-semibold text-slate-400">storage/app/private/backups</span>
                </div>
                @if ($backups->isEmpty())
                    <p class="p-6 text-center text-xs text-slate-400">No backup archives created yet. Click <strong>Create Backup Now</strong> above.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-xs">
                            <thead class="bg-slate-50 text-[10px] uppercase tracking-wider text-slate-500 font-black">
                                <tr>
                                    <th class="px-4 py-2.5 text-left">Filename</th>
                                    <th class="px-4 py-2.5 text-right">Size</th>
                                    <th class="px-4 py-2.5 text-left">Created</th>
                                    <th class="px-4 py-2.5 text-right">Download</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($backups as $backup)
                                    <tr class="hover:bg-slate-50/70">
                                        <td class="px-4 py-2 font-mono font-bold text-slate-800">{{ $backup['filename'] }}</td>
                                        <td class="px-4 py-2 text-right font-mono text-slate-600">{{ $backup['size_human'] }}</td>
                                        <td class="px-4 py-2 text-slate-500">{{ $backup['modified_at']->format('M d, Y H:i') }}</td>
                                        <td class="px-4 py-2 text-right">
                                            <a href="{{ route('admin.system-health.backups.download', $backup['filename']) }}"
                                                class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-emerald-100 text-slate-700 hover:text-emerald-800 font-bold transition">
                                                Download
                                            </a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            <div class="bg-white rounded-xl border border-slate-200/80 shadow-2xs overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between gap-2">
                    <h3 class="text-sm font-black text-slate-900">Failed Queue Jobs Monitor</h3>
                    @if ($failedJobsCount > 0)
                        <div class="flex items-center gap-2">
                            <form method="POST" action="{{ route('admin.system-health.retry-failed-jobs') }}">
                                @csrf
                                <button type="submit" class="px-2.5 py-1 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-[11px] font-bold transition">
                                    Retry All
                                </button>
                            </form>
                            <form method="POST" action="{{ route('admin.system-health.flush-failed-jobs') }}" onsubmit="return confirm('Flush all failed queue job logs?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="px-2.5 py-1 rounded-lg bg-rose-100 hover:bg-rose-200 text-rose-800 text-[11px] font-bold transition">
                                    Flush Failed
                                </button>
                            </form>
                        </div>
                    @endif
                </div>
                @if ($recentFailedJobs->isEmpty())
                    <p class="p-6 text-center text-xs text-slate-400">No failed queue jobs recorded. Mail and background delivery queues are clean.</p>
                @else
                    <div class="divide-y divide-slate-100">
                        @foreach ($recentFailedJobs as $job)
                            <div class="p-3 text-xs space-y-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-mono font-bold text-slate-800">{{ $job->uuid }}</span>
                                    <span class="text-[11px] text-slate-400">{{ $job->failed_at }}</span>
                                </div>
                                <p class="text-[11px] text-rose-700 font-mono truncate">{{ $job->exception }}</p>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        <!-- Scheduler Setup Reference -->
        <div class="bg-slate-900 text-slate-100 p-4 rounded-xl space-y-2">
            <h3 class="text-xs font-black uppercase tracking-wider text-emerald-400">Production Server Setup Commands</h3>
            <p class="text-[11px] text-slate-300">Configure Task Scheduler (Windows Server) or Cron (Linux) and a supervised Queue Worker before rollout:</p>
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3 text-[11px] font-mono">
                <div class="p-3 rounded-lg bg-slate-800/80 border border-slate-700">
                    <p class="text-emerald-300 font-bold mb-1">1. Laravel Scheduler (Run every 1 minute)</p>
                    <code>php artisan schedule:run</code>
                </div>
                <div class="p-3 rounded-lg bg-slate-800/80 border border-slate-700">
                    <p class="text-emerald-300 font-bold mb-1">2. Queue Worker (Mail &amp; Notifications)</p>
                    <code>php artisan queue:work --sleep=3 --tries=3 --timeout=60</code>
                </div>
            </div>
        </div>
    </div>
@endsection
