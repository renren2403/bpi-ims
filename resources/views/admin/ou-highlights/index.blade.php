@extends('layouts.app')
@section('title', 'OU Highlights Bulletin')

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
                    <span class="text-slate-800">OU Highlights</span>
                </div>
                <h2 class="text-2xl font-extrabold text-slate-900 tracking-tight">OU Highlights &amp; Spotlights Bulletin</h2>
                <p class="text-xs text-slate-500 mt-0.5">
                    Curate notable division accomplishments, stories, and field photos displayed on the public landing page carousel.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2.5 self-start sm:self-auto">
                <a href="{{ url('/') }}#ouHighlightsSection" target="_blank" rel="noopener noreferrer"
                    class="px-4 py-2.5 bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 font-bold text-xs rounded-xl shadow-xs transition inline-flex items-center gap-1.5">
                    <span>Preview Landing Carousel</span>
                    <span>&nearr;</span>
                </a>
                <button type="button" onclick="openCreateHighlightModal()"
                    class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-xs rounded-xl shadow-md shadow-emerald-600/20 transition flex items-center gap-2 cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    <span>Add OU Highlight</span>
                </button>
            </div>
        </div>

        <!-- Status Alerts -->
        @if (session('status'))
            <div class="p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold rounded-2xl flex items-center gap-2">
                <span>✓</span>
                <span>{{ session('status') }}</span>
            </div>
        @endif

        @if ($errors->any())
            <div class="p-4 bg-rose-50 border border-rose-200 text-rose-800 text-xs font-bold rounded-2xl space-y-1">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <!-- Metric KPI Strip -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-sm flex items-center justify-between">
                <div>
                    <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Total Highlights</p>
                    <h3 class="text-2xl font-extrabold text-slate-900 mt-0.5">{{ $totalCount }}</h3>
                </div>
                <div class="w-10 h-10 rounded-xl bg-slate-100 flex items-center justify-center text-slate-600 font-extrabold text-sm">
                    📰
                </div>
            </div>
            <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-sm flex items-center justify-between">
                <div>
                    <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Live on Landing</p>
                    <h3 class="text-2xl font-extrabold text-emerald-600 mt-0.5">{{ $liveCount }}</h3>
                </div>
                <div class="w-10 h-10 rounded-xl bg-emerald-50 flex items-center justify-center text-emerald-600 font-extrabold text-sm">
                    ✓
                </div>
            </div>
            <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-sm flex items-center justify-between">
                <div>
                    <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Scheduled (Upcoming)</p>
                    <h3 class="text-2xl font-extrabold text-sky-600 mt-0.5">{{ $scheduledCount }}</h3>
                </div>
                <div class="w-10 h-10 rounded-xl bg-sky-50 flex items-center justify-center text-sky-600 font-extrabold text-sm">
                    🕒
                </div>
            </div>
            <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-sm flex items-center justify-between">
                <div>
                    <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Expired / Hidden</p>
                    <h3 class="text-2xl font-extrabold text-amber-600 mt-0.5">{{ $inactiveCount }}</h3>
                </div>
                <div class="w-10 h-10 rounded-xl bg-amber-50 flex items-center justify-center text-amber-600 font-extrabold text-sm">
                    ⏸
                </div>
            </div>
        </div>

        <!-- Filters Bar -->
        <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-sm">
            <form method="GET" action="{{ route('admin.ou-highlights.index') }}"
                class="grid grid-cols-1 sm:grid-cols-5 gap-3 text-xs">
                <div class="sm:col-span-2">
                    <input type="text" name="search" value="{{ request('search') }}"
                        placeholder="Search headline, category, summary, or OU..."
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/30 focus:border-emerald-500 font-semibold transition">
                </div>

                <select name="operating_unit_id"
                    class="px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/30 focus:border-emerald-500 font-semibold transition">
                    <option value="">All Operating Units</option>
                    <option value="bureau" {{ request('operating_unit_id') === 'bureau' ? 'selected' : '' }}>Bureau-Wide / PMO</option>
                    @foreach ($operatingUnits as $ou)
                        <option value="{{ $ou->id }}" {{ (string) request('operating_unit_id') === (string) $ou->id ? 'selected' : '' }}>
                            {{ $ou->code }} &mdash; {{ $ou->name }}
                        </option>
                    @endforeach
                </select>

                <select name="status"
                    class="px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/30 focus:border-emerald-500 font-semibold transition">
                    <option value="">All Statuses</option>
                    <option value="live" {{ request('status') === 'live' ? 'selected' : '' }}>Live Now</option>
                    <option value="scheduled" {{ request('status') === 'scheduled' ? 'selected' : '' }}>Scheduled (Upcoming)</option>
                    <option value="expired" {{ request('status') === 'expired' ? 'selected' : '' }}>Expired</option>
                    <option value="draft" {{ request('status') === 'draft' ? 'selected' : '' }}>Hidden / Draft</option>
                </select>

                <div class="flex gap-2">
                    <button type="submit"
                        class="flex-1 px-4 py-2.5 bg-slate-900 hover:bg-slate-800 text-white font-bold rounded-xl transition cursor-pointer">
                        Filter
                    </button>
                    @if (request()->hasAny(['search', 'operating_unit_id', 'status']))
                        <a href="{{ route('admin.ou-highlights.index') }}"
                            class="px-3.5 py-2.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-xl transition inline-flex items-center">
                            Clear
                        </a>
                    @endif
                </div>
            </form>
        </div>

        <!-- Highlights Table -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-[10px] font-black uppercase tracking-wider text-slate-500">
                            <th class="px-5 py-3.5">Photo &amp; Order</th>
                            <th class="px-5 py-3.5">OU / Category</th>
                            <th class="px-5 py-3.5">Headline &amp; Summary</th>
                            <th class="px-5 py-3.5 text-center">Status</th>
                            <th class="px-5 py-3.5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @forelse ($highlights as $highlight)
                            @php
                                $scheduleState = $highlight->scheduleStatus();
                                $galleryPayload = $highlight->photos->map(fn ($p): array => [
                                    'id' => $p->id,
                                    'url' => $p->photoUrl(),
                                ])->values()->all();
                                $totalPhotos = $highlight->totalPhotoCount();
                                $editPayload = [
                                    'id' => $highlight->id,
                                    'operating_unit_id' => $highlight->operating_unit_id ? (string) $highlight->operating_unit_id : '',
                                    'title' => $highlight->title,
                                    'category' => $highlight->category,
                                    'display_start_date' => $highlight->display_start_date?->toDateString() ?? '',
                                    'display_end_date' => $highlight->display_end_date?->toDateString() ?? '',
                                    'summary' => $highlight->summary,
                                    'body' => $highlight->body,
                                    'sort_order' => $highlight->sort_order,
                                    'is_published' => (bool) $highlight->is_published,
                                    'photo_url' => $highlight->photoUrl() ?? '',
                                    'gallery_photos' => $galleryPayload,
                                ];
                            @endphp
                            <tr class="hover:bg-slate-50/80 transition">
                                <td class="px-5 py-4 align-top w-40">
                                    <div class="flex items-center gap-3">
                                        <span class="w-7 h-7 rounded-lg bg-slate-100 border border-slate-200 text-slate-700 font-black text-[11px] flex items-center justify-center shrink-0">
                                            #{{ $highlight->sort_order }}
                                        </span>
                                        <div class="relative w-20 h-14 rounded-lg border border-slate-200 bg-slate-100 overflow-hidden flex items-center justify-center shrink-0">
                                            @if ($highlight->photoUrl())
                                                <img src="{{ $highlight->photoUrl() }}" alt="{{ $highlight->title }}"
                                                    class="w-full h-full object-cover">
                                            @else
                                                <span class="text-[10px] font-bold text-slate-400">No Photo</span>
                                            @endif
                                            @if ($totalPhotos > 1)
                                                <span class="absolute bottom-1 right-1 px-1.5 py-0.5 rounded bg-slate-900/80 text-white text-[9px] font-black leading-none">
                                                    {{ $totalPhotos }}
                                                </span>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td class="px-5 py-4 align-top whitespace-nowrap">
                                    <div class="space-y-1">
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-md bg-slate-100 text-slate-800 border border-slate-200 font-black text-[10.5px]">
                                            {{ $highlight->badgeCode() }}
                                        </span>
                                        <div>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200 font-bold text-[10px]">
                                                {{ $highlight->category }}
                                            </span>
                                        </div>
                                        <p class="text-[10.5px] text-slate-400 font-semibold">{{ $highlight->displayDate() }}</p>
                                    </div>
                                </td>
                                <td class="px-5 py-4 align-top max-w-md">
                                    <p class="font-extrabold text-slate-900 text-sm leading-snug">{{ $highlight->title }}</p>
                                    <p class="text-[11.5px] text-slate-500 mt-1 line-clamp-2">{{ $highlight->summary }}</p>
                                </td>
                                <td class="px-5 py-4 text-center align-top whitespace-nowrap">
                                    @if ($scheduleState === 'live')
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-extrabold uppercase">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                            Live Now
                                        </span>
                                    @elseif ($scheduleState === 'scheduled')
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-sky-50 text-sky-700 border border-sky-200 text-[10px] font-extrabold uppercase">
                                            Scheduled
                                        </span>
                                    @elseif ($scheduleState === 'expired')
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-extrabold uppercase">
                                            Expired
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-slate-100 text-slate-500 border border-slate-200 text-[10px] font-extrabold uppercase">
                                            Hidden
                                        </span>
                                    @endif
                                </td>
                                <td class="px-5 py-4 text-right align-top whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5">
                                        <button type="button"
                                            data-highlight='@json($editPayload)'
                                            data-update-url="{{ route('admin.ou-highlights.update', $highlight) }}"
                                            onclick="openEditHighlightModal(this)"
                                            class="px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-lg text-[11px] transition cursor-pointer">
                                            Edit
                                        </button>

                                        <form method="POST" action="{{ route('admin.ou-highlights.toggle-publish', $highlight) }}" class="inline">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit"
                                                class="px-2.5 py-1.5 {{ $highlight->is_published ? 'bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200' : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200' }} font-bold rounded-lg text-[11px] transition cursor-pointer">
                                                {{ $highlight->is_published ? 'Hide' : 'Publish' }}
                                            </button>
                                        </form>

                                        <form method="POST" action="{{ route('admin.ou-highlights.destroy', $highlight) }}"
                                            class="inline"
                                            data-confirm="Delete highlight &quot;{{ $highlight->title }}&quot;?"
                                            data-confirm-title="Delete OU Highlight"
                                            data-confirm-button="Delete"
                                            data-confirm-tone="rose">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                class="px-2.5 py-1.5 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold rounded-lg text-[11px] transition cursor-pointer">
                                                Delete
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-5 py-10 text-center text-slate-400 text-xs font-semibold">
                                    No OU highlights added yet. Click <strong>Add OU Highlight</strong> to publish your first division spotlight on the landing page.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($highlights->hasPages())
                <div class="px-5 py-3 border-t border-slate-100 bg-slate-50/50">
                    {{ $highlights->links() }}
                </div>
            @endif
        </div>
    </div>

    <!-- Create / Edit OU Highlight Modal -->
    <div id="ouHighlightFormModal"
        onclick="if (event.target === this) closeHighlightFormModal()"
        class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 backdrop-blur-xs p-4 overflow-y-auto">
        <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-2xl overflow-hidden my-auto">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50">
                <h3 id="highlightFormModalTitle" class="text-sm font-extrabold text-slate-900">Add New OU Highlight</h3>
                <button type="button" onclick="closeHighlightFormModal()"
                    class="text-slate-400 hover:text-slate-700 font-bold text-lg leading-none cursor-pointer">&times;</button>
            </div>
            <form id="ouHighlightForm" method="POST" action="{{ route('admin.ou-highlights.store') }}"
                enctype="multipart/form-data" class="p-6 space-y-4 text-xs">
                @csrf
                <input type="hidden" name="_method" id="highlightFormMethod" value="POST">

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Operating Unit</label>
                        <select name="operating_unit_id" id="highlightOuInput"
                            class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/30 font-semibold">
                            <option value="">Bureau-Wide / PMO (BPI)</option>
                            @foreach ($operatingUnits as $ou)
                                <option value="{{ $ou->id }}">{{ $ou->code }} &mdash; {{ $ou->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Category <span class="text-rose-500">*</span></label>
                        <input type="text" name="category" id="highlightCategoryInput" required maxlength="80"
                            list="highlightCategoryOptions" placeholder="e.g. Field Operations"
                            class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/30 font-semibold">
                        <datalist id="highlightCategoryOptions">
                            <option value="Field Operations"></option>
                            <option value="Seed Quality"></option>
                            <option value="Quarantine"></option>
                            <option value="Research & Crops"></option>
                            <option value="Engineering"></option>
                            <option value="Milestone"></option>
                        </datalist>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Display Order</label>
                        <input type="number" name="sort_order" id="highlightSortOrderInput" min="0" max="9999" value="0"
                            class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/30 font-semibold">
                    </div>
                </div>

                <div class="p-3.5 rounded-xl border border-slate-200 bg-slate-50/60 space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-bold text-slate-700">Display Date Range (Auto-Publish &amp; Auto-Expire)</span>
                        <span class="text-[10.5px] text-slate-400 font-semibold">Leave blank for immediate / indefinite display</span>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Start Date</label>
                            <input type="date" name="display_start_date" id="highlightStartDateInput"
                                onchange="syncHighlightDateBounds()"
                                class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/30 font-semibold">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">End Date</label>
                            <input type="date" name="display_end_date" id="highlightEndDateInput"
                                class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/30 font-semibold">
                        </div>
                    </div>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Headline / Title <span class="text-rose-500">*</span></label>
                    <input type="text" name="title" id="highlightTitleInput" required maxlength="200"
                        placeholder="e.g. CPMD Surpasses Q1 Pest Surveillance Coverage Across 14 Regions"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/30 font-semibold">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Card Summary (Teaser) <span class="text-rose-500">*</span></label>
                    <textarea name="summary" id="highlightSummaryInput" rows="2" required maxlength="500"
                        placeholder="Short 1-2 sentence highlight shown on the carousel card..."
                        class="w-full px-3.5 py-2 rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/30 font-medium"></textarea>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">Full Story / Accomplishment Details <span class="text-rose-500">*</span></label>
                    <textarea name="body" id="highlightBodyInput" rows="4" required maxlength="10000"
                        placeholder="Detailed accomplishment story displayed when visitors click the card..."
                        class="w-full px-3.5 py-2 rounded-xl border border-slate-200 bg-slate-50/70 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500/30 font-medium"></textarea>
                </div>

                <div class="p-3.5 rounded-xl border border-slate-200 bg-slate-50/60 space-y-2.5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <label class="block font-bold text-slate-700">Cover Photo (JPG, PNG, WEBP &bull; max 4 MB)</label>
                            <p class="text-[11px] text-slate-400">Shown at the top of the carousel card and inside the reader modal.</p>
                        </div>
                        <label id="highlightRemovePhotoWrap" class="hidden inline-flex items-center gap-1.5 text-[11px] font-bold text-rose-700 cursor-pointer">
                            <input type="checkbox" name="remove_photo" id="highlightRemovePhotoInput" value="1"
                                class="rounded border-slate-300 text-rose-600 focus:ring-rose-500">
                            <span>Remove current photo</span>
                        </label>
                    </div>
                    <div class="flex flex-col sm:flex-row items-start sm:items-center gap-3">
                        <div id="highlightPhotoPreviewBox"
                            class="w-28 h-20 rounded-xl border border-slate-200 bg-white overflow-hidden flex items-center justify-center shrink-0">
                            <img id="highlightPhotoPreviewImg" src="" alt="Cover Preview" class="hidden w-full h-full object-cover">
                            <span id="highlightPhotoPreviewPlaceholder" class="text-[10px] font-bold text-slate-400 text-center px-2">No Photo</span>
                        </div>
                        <input type="file" name="photo" id="highlightPhotoInput" accept=".jpg,.jpeg,.png,.webp"
                            onchange="previewHighlightPhoto(this)"
                            class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-emerald-50 file:text-emerald-800 hover:file:bg-emerald-100">
                    </div>

                    <div class="pt-3 border-t border-slate-200/80 space-y-2">
                        <div>
                            <label class="block font-bold text-slate-700">Additional Gallery Photos (Select multiple &bull; up to 20)</label>
                            <p class="text-[11px] text-slate-400">Visitors can browse all gallery photos on the highlight detail page.</p>
                        </div>
                        <input type="file" name="photos[]" id="highlightGalleryInput" multiple accept=".jpg,.jpeg,.png,.webp"
                            onchange="previewHighlightGallerySelection(this)"
                            class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-slate-200/80 file:text-slate-800 hover:file:bg-slate-300/80">
                        <div id="highlightGalleryNewPreview" class="hidden grid grid-cols-4 sm:grid-cols-6 gap-2 pt-1"></div>
                        <div id="highlightExistingGalleryWrap" class="hidden space-y-1.5 pt-2">
                            <p class="text-[11px] font-bold text-slate-600">Existing Gallery Photos (check to remove):</p>
                            <div id="highlightExistingGalleryGrid" class="grid grid-cols-3 sm:grid-cols-5 gap-2"></div>
                        </div>
                    </div>
                </div>

                <label class="inline-flex items-center gap-2 font-bold text-slate-700 cursor-pointer">
                    <input type="checkbox" name="is_published" id="highlightPublishedInput" value="1" checked
                        class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                    <span>Publish immediately on the landing page carousel</span>
                </label>

                <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
                    <button type="button" onclick="closeHighlightFormModal()"
                        class="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-slate-700 font-bold transition cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit" id="highlightFormSubmitBtn"
                        class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold shadow-xs transition cursor-pointer">
                        Save Highlight
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function syncHighlightDateBounds() {
            const startInput = document.getElementById('highlightStartDateInput');
            const endInput = document.getElementById('highlightEndDateInput');
            if (!startInput || !endInput) return;
            endInput.min = startInput.value || '';
            if (startInput.value && endInput.value && endInput.value < startInput.value) {
                endInput.value = startInput.value;
            }
        }

        function setHighlightModalPhotoPreview(url) {
            const img = document.getElementById('highlightPhotoPreviewImg');
            const placeholder = document.getElementById('highlightPhotoPreviewPlaceholder');
            if (!img || !placeholder) return;
            if (url) {
                img.src = url;
                img.classList.remove('hidden');
                placeholder.classList.add('hidden');
            } else {
                img.removeAttribute('src');
                img.classList.add('hidden');
                placeholder.classList.remove('hidden');
            }
        }

        function previewHighlightPhoto(input) {
            const file = input.files?.[0];
            if (!file) return;
            const reader = new FileReader();
            reader.onload = (e) => setHighlightModalPhotoPreview(e.target?.result || '');
            reader.readAsDataURL(file);
        }

        function previewHighlightGallerySelection(input) {
            const container = document.getElementById('highlightGalleryNewPreview');
            if (!container) return;
            container.innerHTML = '';
            const files = Array.from(input.files || []);
            if (files.length === 0) {
                container.classList.add('hidden');
                return;
            }
            container.classList.remove('hidden');
            files.forEach((file) => {
                const box = document.createElement('div');
                box.className = 'h-14 rounded-lg border border-slate-200 bg-white overflow-hidden';
                const img = document.createElement('img');
                img.className = 'w-full h-full object-cover';
                img.alt = file.name;
                const reader = new FileReader();
                reader.onload = (e) => { img.src = e.target?.result || ''; };
                reader.readAsDataURL(file);
                box.appendChild(img);
                container.appendChild(box);
            });
        }

        function renderExistingGalleryPhotos(photos) {
            const wrap = document.getElementById('highlightExistingGalleryWrap');
            const grid = document.getElementById('highlightExistingGalleryGrid');
            if (!wrap || !grid) return;
            grid.innerHTML = '';
            const list = Array.isArray(photos) ? photos : [];
            if (list.length === 0) {
                wrap.classList.add('hidden');
                return;
            }
            wrap.classList.remove('hidden');
            list.forEach((item) => {
                const label = document.createElement('label');
                label.className = 'relative block rounded-lg border border-slate-200 bg-white overflow-hidden cursor-pointer group';

                const img = document.createElement('img');
                img.src = item.url;
                img.alt = 'Gallery photo';
                img.className = 'w-full h-16 object-cover';

                const overlay = document.createElement('span');
                overlay.className = 'flex items-center justify-center gap-1 py-1 bg-slate-50 border-t border-slate-200 text-[10px] font-bold text-rose-700';

                const cb = document.createElement('input');
                cb.type = 'checkbox';
                cb.name = 'remove_gallery_ids[]';
                cb.value = String(item.id);
                cb.className = 'rounded border-slate-300 text-rose-600';

                const txt = document.createElement('span');
                txt.textContent = 'Remove';

                overlay.appendChild(cb);
                overlay.appendChild(txt);
                label.appendChild(img);
                label.appendChild(overlay);
                grid.appendChild(label);
            });
        }

        function openCreateHighlightModal() {
            const form = document.getElementById('ouHighlightForm');
            const methodInput = document.getElementById('highlightFormMethod');
            const titleEl = document.getElementById('highlightFormModalTitle');
            const submitBtn = document.getElementById('highlightFormSubmitBtn');
            const removeWrap = document.getElementById('highlightRemovePhotoWrap');
            const removeInput = document.getElementById('highlightRemovePhotoInput');

            form.action = @json(route('admin.ou-highlights.store'));
            methodInput.value = 'POST';
            titleEl.textContent = 'Add New OU Highlight';
            submitBtn.textContent = 'Publish Highlight';

            document.getElementById('highlightOuInput').value = '';
            document.getElementById('highlightCategoryInput').value = 'Field Operations';
            document.getElementById('highlightStartDateInput').value = '';
            document.getElementById('highlightEndDateInput').value = '';
            syncHighlightDateBounds();
            document.getElementById('highlightSortOrderInput').value = '0';
            document.getElementById('highlightTitleInput').value = '';
            document.getElementById('highlightSummaryInput').value = '';
            document.getElementById('highlightBodyInput').value = '';
            document.getElementById('highlightPhotoInput').value = '';
            document.getElementById('highlightGalleryInput').value = '';
            const newGalPreview = document.getElementById('highlightGalleryNewPreview');
            if (newGalPreview) {
                newGalPreview.innerHTML = '';
                newGalPreview.classList.add('hidden');
            }
            renderExistingGalleryPhotos([]);
            document.getElementById('highlightPublishedInput').checked = true;
            if (removeInput) removeInput.checked = false;
            if (removeWrap) removeWrap.classList.add('hidden');
            setHighlightModalPhotoPreview('');

            const modal = document.getElementById('ouHighlightFormModal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function openEditHighlightModal(btn) {
            const payload = JSON.parse(btn.dataset.highlight || '{}');
            const form = document.getElementById('ouHighlightForm');
            const methodInput = document.getElementById('highlightFormMethod');
            const titleEl = document.getElementById('highlightFormModalTitle');
            const submitBtn = document.getElementById('highlightFormSubmitBtn');
            const removeWrap = document.getElementById('highlightRemovePhotoWrap');
            const removeInput = document.getElementById('highlightRemovePhotoInput');

            form.action = btn.dataset.updateUrl;
            methodInput.value = 'PUT';
            titleEl.textContent = 'Edit OU Highlight';
            submitBtn.textContent = 'Update Highlight';

            document.getElementById('highlightOuInput').value = payload.operating_unit_id || '';
            document.getElementById('highlightCategoryInput').value = payload.category || '';
            document.getElementById('highlightStartDateInput').value = payload.display_start_date || '';
            document.getElementById('highlightEndDateInput').value = payload.display_end_date || '';
            syncHighlightDateBounds();
            document.getElementById('highlightSortOrderInput').value = payload.sort_order ?? 0;
            document.getElementById('highlightTitleInput').value = payload.title || '';
            document.getElementById('highlightSummaryInput').value = payload.summary || '';
            document.getElementById('highlightBodyInput').value = payload.body || '';
            document.getElementById('highlightPhotoInput').value = '';
            document.getElementById('highlightGalleryInput').value = '';
            const newGalPreview = document.getElementById('highlightGalleryNewPreview');
            if (newGalPreview) {
                newGalPreview.innerHTML = '';
                newGalPreview.classList.add('hidden');
            }
            renderExistingGalleryPhotos(payload.gallery_photos || []);
            document.getElementById('highlightPublishedInput').checked = Boolean(payload.is_published);

            if (removeInput) removeInput.checked = false;
            if (removeWrap) removeWrap.classList.toggle('hidden', !payload.photo_url);
            setHighlightModalPhotoPreview(payload.photo_url || '');

            const modal = document.getElementById('ouHighlightFormModal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        function closeHighlightFormModal() {
            const modal = document.getElementById('ouHighlightFormModal');
            if (!modal) return;
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }
    </script>
@endsection
