@extends('layouts.app')
@section('title', 'Notifications Inbox')

@section('content')
    <div class="space-y-4">
        <div class="flex flex-col sm:flex-row justify-between sm:items-center gap-3">
            <div>
                <div class="flex items-center gap-2">
                    <h2 class="text-xl font-black text-slate-900 tracking-tight">Notifications Inbox</h2>
                    @if ($unreadCount > 0)
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-rose-100 text-rose-700 border border-rose-200">
                            {{ $unreadCount }} Unread
                        </span>
                    @else
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black bg-emerald-100 text-emerald-800 border border-emerald-200">
                            All Caught Up
                        </span>
                    @endif
                </div>
                <p class="text-xs text-slate-500 mt-0.5">
                    Real-time workflow alerts for BED-2 submissions, endorsements, monthly accomplishments, unlock requests, and deadlines.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <div class="inline-flex rounded-xl p-0.5 bg-slate-100 border border-slate-200/80 text-xs font-bold">
                    <a href="{{ route('notifications.index') }}"
                        class="px-3 py-1.5 rounded-lg transition {{ $filter === 'all' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-500 hover:text-slate-800' }}">
                        All
                    </a>
                    <a href="{{ route('notifications.index', ['filter' => 'unread']) }}"
                        class="px-3 py-1.5 rounded-lg transition {{ $filter === 'unread' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-500 hover:text-slate-800' }}">
                        Unread ({{ $unreadCount }})
                    </a>
                </div>

                @if ($unreadCount > 0)
                    <form method="POST" action="{{ route('notifications.read-all') }}">
                        @csrf
                        <button type="submit"
                            class="px-3.5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition shadow-2xs">
                            Mark All as Read
                        </button>
                    </form>
                @endif
            </div>
        </div>

        @if (session('status'))
            <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs font-bold">
                {{ session('status') }}
            </div>
        @endif

        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden divide-y divide-slate-100">
            @forelse ($notifications as $notification)
                @php
                    $data = $notification->data ?? [];
                    $tone = $data['tone'] ?? 'sky';
                    $isUnread = $notification->read_at === null;
                    $toneBadge = match ($tone) {
                        'emerald' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                        'rose' => 'bg-rose-100 text-rose-800 border-rose-200',
                        'amber' => 'bg-amber-100 text-amber-800 border-amber-200',
                        'indigo' => 'bg-indigo-100 text-indigo-800 border-indigo-200',
                        default => 'bg-sky-100 text-sky-800 border-sky-200',
                    };
                @endphp
                <div class="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 {{ $isUnread ? 'bg-emerald-50/35' : 'bg-white' }} hover:bg-slate-50/70 transition">
                    <div class="space-y-1 min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            @if ($isUnread)
                                <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0" title="Unread"></span>
                            @endif
                            <span class="px-2 py-0.5 rounded-full text-[9.5px] font-black uppercase border {{ $toneBadge }}">
                                {{ str_replace('.', ' / ', $data['event_key'] ?? 'alert') }}
                            </span>
                            <span class="text-[11px] font-semibold text-slate-400">
                                {{ $notification->created_at?->format('M d, Y g:i A') }} &bull; {{ $notification->created_at?->diffForHumans() }}
                            </span>
                        </div>
                        <h3 class="text-sm font-extrabold text-slate-900">{{ $data['title'] ?? 'Workflow Notification' }}</h3>
                        @if (! empty($data['body']))
                            <p class="text-xs text-slate-600 leading-relaxed">{{ $data['body'] }}</p>
                        @endif
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <form method="POST" action="{{ route('notifications.read', $notification->id) }}">
                            @csrf
                            <button type="submit"
                                class="px-3.5 py-2 rounded-xl {{ $isUnread ? 'bg-emerald-600 hover:bg-emerald-700 text-white' : 'bg-slate-100 hover:bg-slate-200 text-slate-700' }} text-xs font-bold transition whitespace-nowrap">
                                {{ $data['action_label'] ?? 'Open' }} &rarr;
                            </button>
                        </form>
                    </div>
                </div>
            @empty
                <div class="p-10 text-center space-y-2">
                    <p class="text-sm font-extrabold text-slate-700">No notifications to show</p>
                    <p class="text-xs text-slate-400">
                        {{ $filter === 'unread' ? 'You have read all of your notifications.' : 'Workflow submissions, approvals, and deadline alerts will appear here.' }}
                    </p>
                </div>
            @endforelse
        </div>

        @if ($notifications->hasPages())
            <div>
                {{ $notifications->links() }}
            </div>
        @endif
    </div>
@endsection
