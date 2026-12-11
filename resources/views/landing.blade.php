<!--landing.blade.php profile-->
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Integrated Performance Monitoring System (BPI-IPMS) &bull; Bureau of Plant Industry</title>
    <link rel="icon" type="image/png" href="{{ asset('images/bpi-logo.png') }}">
    <link rel="shortcut icon" type="image/png" href="{{ asset('images/bpi-logo.png') }}">
    @vite(['resources/css/app.css'])
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
        }

        .highlights-carousel-track {
            scrollbar-width: none;
            -ms-overflow-style: none;
        }

        .highlights-carousel-track::-webkit-scrollbar {
            display: none;
        }
    </style>
</head>

<body
    class="bg-slate-100 text-slate-800 flex flex-col min-h-screen antialiased selection:bg-dagreen-800 selection:text-white">
    @php
        $currentReportingPeriod = $currentReportingPeriod ?? null;
        if ($currentReportingPeriod === null) {
            try {
                $currentReportingPeriod = \App\Models\ReportingPeriod::where('is_active', true)
                    ->orWhere('status', 'open')
                    ->orderByDesc('is_active')
                    ->orderByDesc('year')
                    ->orderByDesc('month')
                    ->first();
            } catch (\Throwable $e) {
                $currentReportingPeriod = null;
            }
        }
        $operatingUnits = $operatingUnits ?? null;
        if ($operatingUnits === null) {
            try {
                $operatingUnits = \App\Models\OperatingUnit::coveredDirectoryUnits();
            } catch (\Throwable $e) {
                $operatingUnits = collect();
            }
        }
        $operatingUnitsCount = $operatingUnitsCount ?? $operatingUnits->count();
        $now = \Illuminate\Support\Carbon::now();
        $windowStart = $currentReportingPeriod
            ? \Illuminate\Support\Carbon::parse($currentReportingPeriod->window_start)
            : null;
        $windowEnd = $currentReportingPeriod
            ? \Illuminate\Support\Carbon::parse($currentReportingPeriod->window_end)
            : null;
    @endphp
    <!-- 1. OFFICIAL TOP BAR (FULL WIDTH) -->
    <div
        class="bg-dagreen-950 text-emerald-100/90 text-[11px] px-6 lg:px-12 xl:px-16 py-2 border-b-2 border-amber-500 w-full">
        <div class="w-full flex flex-col md:flex-row justify-between items-center gap-2">
            <div class="flex items-center gap-2.5">

                <span class="font-extrabold text-white uppercase tracking-wider flex items-center gap-2">
                    <img src="{{ asset('images/bpi-logo.png') }}" alt="DA-BPI Logo"
                        class="w-5 h-5 object-contain shrink-0">
                    <span>Bureau of Plant Industry</span>
                </span>
                <span class="text-dagreen-700">&bull;</span>
                <span class="text-emerald-300 font-bold flex items-center gap-1.5">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                    Integrated Performance Monitoring System
                </span>
            </div>
            <div class="flex items-center gap-4 text-slate-300">
                <span class="hidden sm:inline">Planning & Management Office (PMO)</span>
                <span class="hidden sm:inline text-dagreen-700">&bull;</span>
                <span class="text-emerald-200/75">Philippine Standard Time:</span>
                <span id="pst-time" class="font-bold text-amber-400 tracking-wide">PST Manila</span>
            </div>
        </div>
    </div>
    <!-- 2. OFFICIAL AGENCY MASTHEAD (FULL WIDTH) -->
    <header class="bg-white border-b-2 border-dagreen-800/20 shadow-sm w-full">
        <div class="w-full px-6 lg:px-12 xl:px-16 py-4 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <!-- Agency Title and Crests -->
            <div class="flex items-center gap-4">
                <!-- Official BPI Seal -->
                <div
                    class="w-20 h-20 rounded-full bg-white border-2 border-dagreen-800 p-1 flex items-center justify-center shrink-0 shadow-sm">
                    <img src="{{ asset('images/bpi-logo.png') }}"
                        alt="Bureau of Plant Industry Official Seal" class="w-full h-full object-contain">
                </div>
                <div class="border-l border-dagreen-200 pl-4 space-y-0.5">
                    <p class="text-[11px] uppercase tracking-widest text-slate-500 font-bold">Republic of the
                        Philippines</p>
                    <p class="text-xs uppercase tracking-wider text-dagreen-800 font-extrabold">Department of
                        Agriculture
                    </p>
                    <h1 class="text-xl sm:text-2xl font-black text-dagreen-950 tracking-tight leading-tight">
                        BUREAU OF PLANT INDUSTRY
                    </h1>
                    <p class="text-[11px] font-bold text-slate-600 uppercase tracking-wider">
                        Integrated Performance Monitoring System (BPI-IPMS)
                    </p>
                </div>
            </div>
            <!-- Header Action Portal Gateway -->
        </div>
    </header>
    <!-- 3. OFFICIAL ADVISORY BULLETIN STRIP (DYNAMIC REPORTING CYCLE / ERROR STATE) -->
    @if ($currentReportingPeriod)
        <div
            class="bg-amber-50 border-b border-amber-200 px-6 lg:px-12 xl:px-16 py-2.5 text-xs text-amber-950 w-full transition-all">
            <div class="w-full flex flex-col sm:flex-row items-start sm:items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2 sm:gap-2.5">
                    <span
                        class="px-2 py-0.5 rounded bg-amber-200 text-amber-900 font-extrabold text-[10px] uppercase tracking-wider">Official
                        Advisory</span>
                    <span class="font-bold text-slate-800">FY {{ $currentReportingPeriod->year }} Monthly Physical
                        Accomplishment Reporting Window:</span>
                    <span class="text-amber-900 font-semibold">
                        {{ $currentReportingPeriod->name }}
                        ({{ $windowStart->format('F d') }}–{{ $windowEnd->format('d, Y') }})
                        &bull;
                        @if ($now->lt($windowStart))
                            <span class="text-blue-800 font-bold">Opens in
                                {{ $now->diffForHumans($windowStart, ['parts' => 2, 'syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE]) }}
                                ({{ $windowStart->format('M d, g:i A') }})</span>
                        @elseif ($now->between($windowStart, $windowEnd))
                            <span class="text-amber-950 font-bold">Closes in
                                {{ $now->diffForHumans($windowEnd, ['parts' => 2, 'syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE]) }}
                                ({{ $windowEnd->format('M d, g:i A') }})</span>
                        @else
                            <span class="text-slate-600 font-bold">Closed on
                                {{ $windowEnd->format('M d, Y g:i A') }}</span>
                        @endif
                    </span>
                </div>
                <div class="flex items-center gap-2 text-[11px] text-amber-900 font-semibold shrink-0">
                    <span class="w-2 h-2 rounded-full bg-emerald-600 animate-ping"></span>
                    <span>BED-2 Physical Performance Monitoring</span>
                </div>
            </div>
        </div>
    @else
        <!-- ERROR STATE: NO ACTIVE REPORTING PERIOD CONFIGURED BY PMO ADMIN -->
        <div class="bg-rose-50 border-b-2 border-rose-300 px-6 lg:px-12 xl:px-16 py-2.5 text-xs text-rose-950 w-full shadow-inner"
            role="alert">
            <div class="w-full flex flex-col sm:flex-row items-start sm:items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2 sm:gap-2.5">
                    <span
                        class="px-2.5 py-0.5 rounded bg-rose-600 text-white font-black text-[10px] uppercase tracking-wider flex items-center gap-1 shadow-sm">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5"
                                d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                        System Advisory Error
                    </span>
                    <span class="font-extrabold text-rose-950">No Active Reporting Period Configured:</span>
                    <span class="text-rose-800 font-medium">Physical accomplishment submission is currently locked. The
                        PMO System Administrator has not opened an active reporting cycle for FY
                        {{ date('Y') }}.</span>
                </div>
                <div
                    class="flex items-center gap-2 text-[11px] font-bold text-rose-900 bg-rose-100 border border-rose-300 px-2.5 py-1 rounded-md shrink-0">
                    <span class="w-2 h-2 rounded-full bg-rose-600 animate-pulse"></span>
                    <span class="uppercase tracking-wider">Submissions Suspended (0 Active Cycles)</span>
                </div>
            </div>
        </div>
    @endif
    <!-- 4. MAIN INSTITUTIONAL HERO SECTION (FULL SCREEN WIDTH) -->
    <main class="flex-1 py-8 px-6 lg:px-12 xl:px-16 w-full">
        <div class="w-full space-y-7">
            <!-- Government Portal Banner & Dual Action Gateway (Maximized Grid) -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-stretch">
                <!-- Left: Mandate, System Purpose & Regulatory Framework (8 cols on lg, 9 cols on 2xl) -->
                <div
                    class="lg:col-span-8 2xl:col-span-9 bg-white rounded-xl border border-slate-300 border-t-4 border-t-dagreen-800 p-7 lg:p-9 shadow-sm flex flex-col justify-between space-y-6">
                    <div class="space-y-4">
                        <div class="flex flex-wrap items-center gap-2.5">
                            <span
                                class="px-3 py-1 rounded bg-dagreen-100 text-dagreen-900 text-xs font-black border border-dagreen-200 uppercase tracking-wider">
                                Official Portal
                            </span>
                            <span class="text-slate-400 text-xs">&bull;</span>
                            <span class="text-slate-600 text-xs font-bold">Physical Performance Monitoring</span>
                            <span class="text-slate-400 text-xs">&bull;</span>
                            <span class="text-slate-500 text-xs font-semibold">DA-BPI Planning &amp; Management Office</span>
                        </div>
                        <h2
                            class="text-2xl sm:text-3xl xl:text-4xl font-black text-dagreen-950 tracking-tight leading-snug">
                            Bureau of Plant Industry Integrated Performance Monitoring System
                        </h2>
                        <p class="text-sm xl:text-base text-slate-600 leading-relaxed font-normal">
                            The official digital accountability platform of the Department of Agriculture &ndash; Bureau of
                            Plant Industry (DA-BPI) for formulating annual DBM BED Form No. 2 physical targets, encoding
                            monthly division accomplishments with Means of Verification (MOV) and Root Cause Analysis
                            (RCA), generating Quarterly DBM BAR Form No. 1 reports, and delivering real-time executive
                            oversight across all operating units and funding sources.
                        </p>
                    </div>
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 pt-5 border-t border-slate-200">
                        <div class="p-4 bg-slate-50 rounded-xl border border-slate-200">
                            <p class="text-[11px] uppercase font-bold text-slate-500 tracking-wider">Covered Units</p>
                            <p class="text-2xl font-black text-dagreen-950 mt-1">{{ $operatingUnitsCount }}<span
                                    class="text-xs font-bold text-slate-600"> Operating Units</span></p>
                            <p class="text-[11px] text-slate-500 mt-0.5">Divisions, Centers &amp; Stations</p>
                        </div>
                        <div class="p-4 bg-slate-50 rounded-xl border border-slate-200">
                            <p class="text-[11px] uppercase font-bold text-slate-500 tracking-wider">Submission Window
                            </p>
                            @if ($currentReportingPeriod)
                                <p class="text-2xl font-black text-slate-900 mt-1">
                                    {{ $windowStart->format('jS') }}–{{ $windowEnd->format('jS') }}
                                    <span
                                        class="text-xs font-bold text-slate-600">{{ $windowStart->format('M') }}</span>
                                </p>
                                <p class="text-[11px] text-emerald-700 font-bold mt-0.5">
                                    {{ $currentReportingPeriod->status === 'open' ? 'Active Window Open' : ucfirst($currentReportingPeriod->status) }}
                                </p>
                            @else
                                <p class="text-2xl font-black text-rose-700 mt-1">
                                    Locked
                                    <span class="text-xs font-bold text-rose-600">Inactive</span>
                                </p>
                                <p class="text-[11px] text-rose-600 font-bold mt-0.5">No Active Cycle Set</p>
                            @endif
                        </div>
                        <div class="p-4 bg-slate-50 rounded-xl border border-slate-200">
                            <p class="text-[11px] uppercase font-bold text-slate-500 tracking-wider">FY {{ $activeYear ?? date('Y') }} Target Baselines
                            </p>
                            <p class="text-2xl font-black text-dagreen-900 mt-1">{{ number_format($approvedIndicatorsCount ?? 0) }} <span
                                    class="text-xs font-bold text-slate-600">{{ ($approvedIndicatorsCount ?? 0) === 1 ? 'Indicator' : 'Indicators' }}</span></p>
                            <p class="text-[11px] text-emerald-700 font-bold mt-0.5">
                                Across {{ $activeFundSourcesCount ?? 0 }} Active {{ ($activeFundSourcesCount ?? 0) === 1 ? 'Fund Source' : 'Fund Sources' }}
                            </p>
                        </div>
                        <div class="p-4 bg-slate-50 rounded-xl border border-slate-200">
                            <p class="text-[11px] uppercase font-bold text-slate-500 tracking-wider">
                                {{ $currentReportingPeriod ? $currentReportingPeriod->name.' Submissions' : 'FY '.($activeYear ?? date('Y')).' Validated' }}
                            </p>
                            @if ($currentReportingPeriod)
                                <p class="text-2xl font-black text-blue-900 mt-1">{{ $submittedUnitsCount ?? 0 }}/{{ $operatingUnitsCount }} <span
                                        class="text-xs font-bold text-slate-600">Units</span></p>
                                <p class="text-[11px] text-blue-700 font-bold mt-0.5">
                                    {{ number_format($validatedReportsCount ?? 0) }} PMO-Validated {{ ($validatedReportsCount ?? 0) === 1 ? 'Report' : 'Reports' }}
                                </p>
                            @else
                                <p class="text-2xl font-black text-blue-900 mt-1">{{ number_format($validatedReportsCount ?? 0) }} <span
                                        class="text-xs font-bold text-slate-600">{{ ($validatedReportsCount ?? 0) === 1 ? 'Report' : 'Reports' }}</span></p>
                                <p class="text-[11px] text-blue-700 font-bold mt-0.5">PMO-Validated This Fiscal Year</p>
                            @endif
                        </div>
                    </div>
                </div>
                <div
                    class="lg:col-span-4 2xl:col-span-3 bg-white rounded-xl border-2 border-dagreen-800 shadow-sm flex flex-col justify-between p-7 space-y-6">
                    <div>
                        <div class="flex items-center pb-3 border-b border-slate-200">
                            <div class="flex items-center gap-2">
                                <span class="w-3 h-3 rounded-full bg-emerald-600 animate-pulse"></span>
                                <h3 class="font-extrabold text-sm uppercase tracking-wider text-slate-900">Personnel
                                    Gateway</h3>
                            </div>
                        </div>
                        <div class="mt-4 space-y-4">
                            <p class="text-xs text-slate-600 leading-relaxed">
                                Access is restricted to authorized Bureau of Plant Industry personnel, division
                                encoders, and designated PMO evaluators.
                            </p>
                            <div class="p-3.5 rounded-lg bg-slate-50 border border-slate-200 space-y-2 text-xs">
                                <p class="font-bold text-slate-800 uppercase tracking-wider text-[11px]">Authorized
                                    Portal Roles:</p>
                                <ul class="list-disc list-inside text-slate-600 space-y-1 text-xs">
                                    <li><strong class="text-slate-800">OU Encoders:</strong> Actuals & MOVs</li>
                                    <li><strong class="text-slate-800">Division Chiefs:</strong> Endorsement</li>
                                    <li><strong class="text-slate-800">PMO Evaluators:</strong> Validation</li>
                                    <li><strong class="text-slate-800">Directorate:</strong> Executive Briefings</li>
                                </ul>
                            </div>
                        </div>
                    </div>
                    <div class="space-y-3 pt-2">
                        <a href="{{ route('login') }}"
                            class="w-full py-3 bg-dagreen-800 hover:bg-dagreen-900 text-white font-extrabold text-xs rounded-lg shadow transition flex items-center justify-center gap-2">
                            <span>Access Secure Portal</span>
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M14 5l7 7m0 0l-7 7m7-7H3" />
                            </svg>
                        </a>
                        <div class="text-center pt-1">
                            <span class="text-xs text-slate-500">First time using?</span>
                            <a href="{{ route('register') }}"
                                class="text-xs font-extrabold text-dagreen-800 hover:text-dagreen-950 hover:underline ml-1">
                                Request Personnel Access &rarr;
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            <!-- 5. PMO OU ACCOMPLISHMENT HIGHLIGHTS & NEWS SECTION -->
            @php
                $ouHighlights = ($publishedHighlights ?? collect())->values()->map(function ($highlight, int $idx): array {
                    return [
                        'id' => $highlight->id,
                        'num' => str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT),
                        'ou' => $highlight->badgeCode(),
                        'category' => $highlight->category,
                        'date' => $highlight->displayDate(),
                        'title' => $highlight->title,
                        'summary' => $highlight->summary,
                        'body' => $highlight->body,
                        'photo_url' => $highlight->photoUrl() ?? '',
                        'photo_count' => $highlight->totalPhotoCount(),
                    ];
                })->all();
            @endphp
            <section id="ouHighlightsSection" aria-labelledby="ou-highlights-heading">
                <div class="border-b-2 border-dagreen-800/20 pb-2.5 mb-5 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <span class="text-xs font-black text-dagreen-800 uppercase tracking-widest">PMO Bulletin &bull; OU Spotlights</span>
                        <h3 id="ou-highlights-heading" class="text-lg font-extrabold text-slate-900 mt-0.5">
                            Notable Accomplishments &amp; Division Highlights
                        </h3>
                    </div>
                    <span class="px-2.5 py-1 rounded bg-emerald-50 text-dagreen-900 font-bold text-xs border border-emerald-200">
                        Curated by PMO
                    </span>
                </div>
                @if (count($ouHighlights) > 0)
                <div class="flex items-center gap-2.5 sm:gap-4">
                    <button type="button" id="highlightsPrevBtn"
                        onclick="scrollHighlightsCarousel(-1)"
                        aria-label="Previous highlight"
                        class="shrink-0 w-9 h-9 sm:w-10 sm:h-10 rounded-full bg-white hover:bg-dagreen-800 text-slate-700 hover:text-white border border-slate-200 hover:border-dagreen-800 shadow-sm flex items-center justify-center transition cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M15 19l-7-7 7-7" />
                        </svg>
                    </button>
                    <div id="ouHighlightsTrack"
                        class="highlights-carousel-track flex-1 min-w-0 flex gap-5 overflow-x-auto scroll-smooth snap-x snap-mandatory pb-2">
                    @foreach ($ouHighlights as $index => $item)
                        <a href="{{ route('highlights.show', $item['id']) }}"
                            data-slide-index="{{ $index }}"
                            class="highlight-slide-card group snap-start shrink-0 w-full md:w-[calc((100%-1.25rem)/2)] xl:w-[calc((100%-2.5rem)/3)] text-left bg-white rounded-xl border border-slate-200 hover:border-dagreen-600 shadow-sm hover:shadow-md transition flex flex-col justify-between overflow-hidden focus:outline-none focus:ring-2 focus:ring-dagreen-600/30">
                            <div>
                                <!-- Photo / Placeholder Area -->
                                <div class="relative h-56 w-full bg-gradient-to-br from-emerald-50 via-slate-100 to-amber-50/70 border-b border-slate-200 flex flex-col items-center justify-center gap-2 text-center overflow-hidden">
                                    @if (! empty($item['photo_url']))
                                        <img src="{{ $item['photo_url'] }}" alt="{{ $item['title'] }}"
                                            class="w-full h-full object-cover group-hover:scale-105 transition duration-500">
                                    @else
                                        <div class="px-4 flex flex-col items-center justify-center gap-2">
                                            <div class="w-12 h-12 rounded-full bg-white/90 border border-slate-200/90 shadow-2xs flex items-center justify-center text-slate-400 group-hover:text-dagreen-700 group-hover:scale-105 transition">
                                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                                        d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                                </svg>
                                            </div>
                                            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                                Photo Placeholder &bull; {{ $item['ou'] }}
                                            </span>
                                        </div>
                                    @endif
                                    <span class="absolute top-3 left-3 z-10 px-2 py-0.5 rounded-md bg-dagreen-950/85 text-white text-[10px] font-black tracking-wider">
                                        {{ $item['num'] }} &bull; {{ $item['ou'] }}
                                    </span>
                                    <span class="absolute top-3 right-3 z-10 text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded-md bg-white/95 text-amber-800 border border-amber-200 shadow-2xs">
                                        {{ $item['category'] }}
                                    </span>
                                    @if (($item['photo_count'] ?? 0) > 1)
                                        <span class="absolute bottom-2.5 right-2.5 z-10 px-2 py-0.5 rounded-md bg-slate-900/80 text-white text-[10px] font-bold">
                                            📷 {{ $item['photo_count'] }} Photos
                                        </span>
                                    @endif
                                </div>

                                <!-- News Summary Content -->
                                <div class="p-5 space-y-2">
                                    <h4 class="font-extrabold text-sm text-slate-900 group-hover:text-dagreen-800 transition leading-snug">
                                        {{ $item['title'] }}
                                    </h4>
                                    <p class="text-xs text-slate-600 leading-relaxed line-clamp-3">
                                        {{ $item['summary'] }}
                                    </p>
                                </div>
                            </div>
                            <div class="px-5 py-3 border-t border-slate-100 bg-slate-50/40 flex items-center justify-end text-[11px] font-bold w-full">
                                <span class="text-dagreen-800 group-hover:translate-x-0.5 transition inline-flex items-center gap-1">
                                    <span>Read highlight</span>
                                    <span>&rarr;</span>
                                </span>
                            </div>
                        </a>
                    @endforeach
                    </div>
                    <button type="button" id="highlightsNextBtn"
                        onclick="scrollHighlightsCarousel(1)"
                        aria-label="Next highlight"
                        class="shrink-0 w-9 h-9 sm:w-10 sm:h-10 rounded-full bg-white hover:bg-dagreen-800 text-slate-700 hover:text-white border border-slate-200 hover:border-dagreen-800 shadow-sm flex items-center justify-center transition cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M9 5l7 7-7 7" />
                        </svg>
                    </button>
                </div>
                <div id="ouHighlightsDots" class="mt-3 flex items-center justify-center gap-2" aria-label="Highlights carousel pagination">
                    @foreach ($ouHighlights as $index => $item)
                        <button type="button"
                            onclick="goToHighlightSlide({{ $index }})"
                            data-dot-index="{{ $index }}"
                            aria-label="Go to slide {{ $item['num'] }}"
                            class="highlight-dot h-2 rounded-full transition-all cursor-pointer {{ $index === 0 ? 'w-6 bg-dagreen-800' : 'w-2 bg-slate-300 hover:bg-slate-400' }}">
                        </button>
                    @endforeach
                </div>
                @else
                    <div class="bg-white rounded-xl border border-slate-200 p-8 text-center shadow-sm">
                        <p class="text-sm font-extrabold text-slate-800">No Active Division Highlights Currently Posted</p>
                        <p class="text-xs text-slate-500 mt-1">
                            PMO-curated Operating Unit accomplishments and scheduled spotlights will appear here automatically once published.
                        </p>
                    </div>
                @endif
            </section>
            <!-- 6. OPERATING DIVISIONS COVERAGE DIRECTORY -->
            <div
                class="bg-white p-6 lg:p-7 rounded-xl border border-slate-200 border-t-4 border-t-dagreen-700 shadow-sm space-y-5">
                <div
                    class="flex flex-col sm:flex-row sm:items-center justify-between border-b border-slate-200 pb-3.5 gap-2">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
                            <h4 class="font-extrabold text-sm text-slate-900 uppercase tracking-wider">Covered Bureau
                                Operating Units & National Centers</h4>
                        </div>
                        <p class="text-xs text-slate-500 mt-1">Operating units reporting under BPI-IPMS.</p>
                    </div>
                    <span
                        class="px-3 py-1 rounded-full bg-dagreen-50 text-dagreen-800 font-bold text-xs border border-dagreen-200 shrink-0 self-start sm:self-auto">
                        {{ $operatingUnitsCount }} Units Active
                    </span>
                </div>

                @php
                    [$nationalCenters, $centralUnits] = $operatingUnits->partition(function ($u) {
                        return strcasecmp($u->type ?? '', 'Center') === 0 ||
                            stripos($u->code, 'CRDC') !== false ||
                            stripos($u->name, 'Center') !== false;
                    });
                @endphp

                @if ($nationalCenters->isNotEmpty() && $centralUnits->isNotEmpty())
                    <!-- Categorized Layout (Accommodates 9 Central Divisions/Offices + 4 National Centers) -->
                    <div class="space-y-6">
                        <!-- Central Technical & Administrative Divisions -->
                        <div class="space-y-3">
                            <div class="flex items-center gap-2">
                                <span class="text-[11px] font-black uppercase tracking-wider text-slate-700">Central
                                    Office Technical Divisions & Offices</span>
                                <span
                                    class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 border border-slate-200">
                                    {{ $centralUnits->count() }}
                                </span>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                                @foreach ($centralUnits as $unit)
                                    <div
                                        class="group p-3.5 rounded-xl bg-slate-50 hover:bg-white border border-slate-200 hover:border-dagreen-700 hover:shadow-sm transition-all duration-150 flex flex-col justify-between space-y-2">
                                        <div>
                                            <div class="flex items-center justify-between gap-1.5 mb-1">
                                                <span
                                                    class="font-black text-dagreen-800 text-xs tracking-tight group-hover:text-dagreen-950">
                                                    {{ $unit->code }}
                                                </span>
                                                <span
                                                    class="text-[9px] font-bold uppercase tracking-wider px-1.5 py-0.5 rounded {{ strcasecmp($unit->type ?? '', 'Office') === 0 ? 'bg-blue-50 text-blue-800 border border-blue-200' : 'bg-white text-slate-500 border border-slate-200' }}">
                                                    {{ $unit->type ?? 'Division' }}
                                                </span>
                                            </div>
                                            <p
                                                class="text-slate-800 font-bold text-xs leading-snug group-hover:text-slate-900">
                                                {{ $unit->name }}
                                            </p>
                                        </div>
                                        <div
                                            class="flex items-center gap-1.5 text-[10px] text-slate-500 group-hover:text-dagreen-800 pt-1.5 border-t border-slate-200/60 mt-auto">
                                            <svg class="w-3 h-3 text-slate-400 group-hover:text-dagreen-700 shrink-0"
                                                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                                            </svg>
                                            <span class="truncate font-medium">{{ $unit->location }}</span>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        <!-- National Research & Development Centers -->
                        <div class="space-y-3 pt-3 border-t border-slate-100">
                            <div class="flex items-center gap-2">
                                <span class="text-[11px] font-black uppercase tracking-wider text-amber-900">National
                                    Crop Research & Development Centers</span>
                                <span
                                    class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-200">
                                    {{ $nationalCenters->count() }}
                                </span>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                                @foreach ($nationalCenters as $unit)
                                    <div
                                        class="group p-3.5 rounded-xl bg-amber-50/40 hover:bg-white border border-amber-200/70 hover:border-amber-600 hover:shadow-sm transition-all duration-150 flex flex-col justify-between space-y-2">
                                        <div>
                                            <div class="flex items-center justify-between gap-1.5 mb-1">
                                                <span class="font-black text-amber-900 text-xs tracking-tight">
                                                    {{ $unit->code }}
                                                </span>
                                                <span
                                                    class="text-[9px] font-bold uppercase tracking-wider px-1.5 py-0.5 rounded bg-white text-amber-800 border border-amber-200">
                                                    National Center
                                                </span>
                                            </div>
                                            <p
                                                class="text-slate-800 font-bold text-xs leading-snug group-hover:text-amber-950">
                                                {{ $unit->name }}
                                            </p>
                                        </div>
                                        <div
                                            class="flex items-center gap-1.5 text-[10px] text-amber-800/80 group-hover:text-amber-900 pt-1.5 border-t border-amber-200/50 mt-auto">
                                            <svg class="w-3 h-3 text-amber-600 shrink-0" fill="none"
                                                stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                                            </svg>
                                            <span class="truncate font-medium">{{ $unit->location }}</span>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @else
                    <!-- Unified Responsive Grid (Optimized for 7 to 13 units) -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3.5 text-xs">
                        @forelse ($operatingUnits as $unit)
                            <div
                                class="group p-3.5 rounded-xl bg-slate-50 hover:bg-white border border-slate-200 hover:border-dagreen-700 hover:shadow-sm transition-all duration-150 flex flex-col justify-between space-y-2">
                                <div>
                                    <div class="flex items-center justify-between gap-1.5 mb-1">
                                        <span
                                            class="font-black text-dagreen-800 text-xs tracking-tight group-hover:text-dagreen-950">
                                            {{ $unit->code }}
                                        </span>
                                        <span
                                            class="text-[9px] font-bold uppercase tracking-wider px-1.5 py-0.5 rounded {{ strcasecmp($unit->type ?? '', 'Center') === 0 || str_contains($unit->code, 'CRDC') ? 'bg-amber-100 text-amber-800 border border-amber-200' : (strcasecmp($unit->type ?? '', 'Office') === 0 ? 'bg-blue-100 text-blue-800 border border-blue-200' : 'bg-white text-slate-500 border border-slate-200') }}">
                                            {{ $unit->type ?? 'Division' }}
                                        </span>
                                    </div>
                                    <p
                                        class="text-slate-800 font-bold text-xs leading-snug group-hover:text-slate-900">
                                        {{ $unit->name }}
                                    </p>
                                </div>
                                <div
                                    class="flex items-center gap-1.5 text-[10px] text-slate-500 group-hover:text-dagreen-800 pt-1.5 border-t border-slate-200/60 mt-auto">
                                    <svg class="w-3 h-3 text-slate-400 group-hover:text-dagreen-700 shrink-0"
                                        fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
                                    </svg>
                                    <span class="truncate font-medium">{{ $unit->location }}</span>
                                </div>
                            </div>
                        @empty
                            <div
                                class="col-span-full p-6 text-center text-slate-500 text-xs bg-slate-50 rounded-xl border border-dashed border-slate-300">
                                No operating units currently configured.
                            </div>
                        @endforelse
                    </div>
                @endif
            </div>

        </div>
    </main>
    <!-- 7. OFFICIAL STANDARD GOVPH FOOTER (FULL WIDTH) -->
    <footer class="bg-dagreen-950 text-slate-300 text-xs mt-10 border-t-4 border-dagreen-700 w-full">
        <div class="w-full px-6 lg:px-12 xl:px-16 py-10 grid grid-cols-1 md:grid-cols-4 gap-8 xl:gap-12">
            <!-- Column 1: Republic Seal & Agency Mandate -->
            <div class="space-y-4">
                <div class="flex items-center gap-3.5">
                    <!-- Official Republic Coat of Arms (Great Seal) -->
                    <img src="{{ asset('images/ph-coat-of-arms.svg') }}"
                        alt="Coat of Arms of the Philippines"
                        class="w-14 h-14 object-contain shrink-0 filter drop-shadow">

                    <div class="space-y-1">
                        <div class="flex items-center gap-2">
                            <img src="{{ asset('images/ph-flag.svg') }}"
                                alt="Flag of the Philippines"
                                class="w-6 h-3.5 object-cover rounded-[2px] shadow-sm border border-white/20 shrink-0">
                            <p class="font-black text-white text-xs uppercase tracking-wider leading-snug">
                                Republic of the Philippines
                            </p>
                        </div>
                        <p class="text-[10px] text-emerald-200/70 leading-tight">
                            All content is in the public domain unless otherwise stated.
                        </p>
                    </div>
                </div>

                <!-- Agency Portal Description -->
                <p class="text-[11px] text-emerald-200/70 leading-relaxed border-t border-dagreen-800/80 pt-3">
                    Official portal of the Bureau of Plant Industry, Department of Agriculture for physical
                    accountability reporting, BED-2 execution, and MOV verification.
                </p>
            </div>
            <!-- Column 2: Government Links -->
            <div class="space-y-2">
                <p class="font-black text-white uppercase tracking-wider text-xs border-b border-dagreen-800 pb-1.5">
                    Government Links</p>
                <ul class="space-y-1.5 text-[11px] text-slate-300">
                    <li><a href="https://da.gov.ph" target="_blank" class="hover:text-amber-400 transition">&bull;
                            Department of Agriculture</a></li>
                    <li><a href="https://buplant.da.gov.ph/" target="_blank"
                            class="hover:text-amber-400 transition">&bull;
                            Bureau of Plant Industry</a></li>
                    <li><a href="https://da.gov.ph" target="_blank" class="hover:text-amber-400 transition">&bull;
                            Another link placeholder</a></li>
                    <li><a href="https://da.gov.ph" target="_blank" class="hover:text-amber-400 transition">&bull;
                            Another link placeholder</a></li>
                </ul>
            </div>
            <!-- Column 3: Bureau Office Directory -->
            <div class="space-y-2">
                <p class="font-black text-white uppercase tracking-wider text-xs border-b border-dagreen-800 pb-1.5">
                    Bureau of Plant Industry</p>
                <div class="text-[11px] text-slate-300 space-y-1 leading-relaxed">
                    <p class="font-bold text-white">Central Office:</p>
                    <p>692 San Andres Street, Malate, Manila, 1004 Metro Manila, Philippines</p>
                    <p><span class="text-emerald-200/70">PMO Inquiries:</span> (02) 67-67676</p>
                    <p><span class="text-emerald-200/70">Email:</span> pmo@bpi.gov.ph</p>
                </div>
            </div>
            <!-- Column 4: Compliance & FOI -->
            <div class="space-y-2">
                <p class="font-black text-white uppercase tracking-wider text-xs border-b border-dagreen-800 pb-1.5">
                    System Governance</p>
                <div class="space-y-2 text-[11px] text-slate-300">
                    <div class="flex items-center gap-2">
                        <span
                            class="w-6 h-6 rounded bg-dagreen-900 border border-dagreen-800 flex items-center justify-center text-xs font-bold text-amber-400">🛡️</span>
                        <span>Data Privacy Act of 2012 (RA 10173)</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span
                            class="w-6 h-6 rounded bg-dagreen-900 border border-dagreen-800 flex items-center justify-center text-xs font-bold text-amber-400">⚖️</span>
                        <span>DBM Budget Execution Guidelines</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span
                            class="w-6 h-6 rounded bg-dagreen-900 border border-dagreen-800 flex items-center justify-center text-xs font-bold text-amber-400">📋</span>
                        <span>Freedom of Information (FOI)</span>
                    </div>
                </div>
            </div>
        </div>
        <div
            class="bg-[#031d0e] py-3.5 px-6 lg:px-12 xl:px-16 text-center text-[10px] text-emerald-200/70 border-t border-dagreen-900 w-full">
            <p>&copy; {{ date('Y') }} Bureau of Plant Industry &bull; Department of Agriculture. All Rights
                Reserved.</p>
        </div>
    </footer>
    <!-- Official PST Clock & Highlight Carousel Script -->
    <script>
        let highlightCarouselPaused = false;
        let highlightScrollRaf = null;

        function getHighlightSlideStep() {
            const track = document.getElementById('ouHighlightsTrack');
            const firstCard = track?.querySelector('.highlight-slide-card');
            if (!track || !firstCard) return 360;
            const gap = parseFloat(getComputedStyle(track).columnGap || getComputedStyle(track).gap || '20') || 20;
            return firstCard.getBoundingClientRect().width + gap;
        }

        function getHighlightMaxIndex() {
            const track = document.getElementById('ouHighlightsTrack');
            if (!track) return 0;
            const step = getHighlightSlideStep();
            const maxScroll = Math.max(0, track.scrollWidth - track.clientWidth);
            if (step <= 0 || maxScroll <= 4) return 0;
            return Math.max(0, Math.round(maxScroll / step));
        }

        function renderHighlightDots() {
            const dotsContainer = document.getElementById('ouHighlightsDots');
            const prevBtn = document.getElementById('highlightsPrevBtn');
            const nextBtn = document.getElementById('highlightsNextBtn');
            if (!dotsContainer) return;
            const maxIndex = getHighlightMaxIndex();
            const totalDots = maxIndex + 1;
            const hasOverflow = maxIndex > 0;

            if (prevBtn) prevBtn.classList.toggle('hidden', !hasOverflow);
            if (nextBtn) nextBtn.classList.toggle('hidden', !hasOverflow);

            if (totalDots <= 1) {
                dotsContainer.innerHTML = '';
                return;
            }

            dotsContainer.innerHTML = '';
            for (let i = 0; i < totalDots; i++) {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.dataset.dotIndex = String(i);
                btn.setAttribute('aria-label', `Go to carousel position ${i + 1}`);
                btn.className = i === 0
                    ? 'highlight-dot h-2 w-6 rounded-full bg-dagreen-800 transition-all cursor-pointer'
                    : 'highlight-dot h-2 w-2 rounded-full bg-slate-300 hover:bg-slate-400 transition-all cursor-pointer';
                btn.onclick = () => goToHighlightSlide(i);
                dotsContainer.appendChild(btn);
            }
            syncHighlightDots();
        }

        function setActiveHighlightDot(activeIndex) {
            document.querySelectorAll('#ouHighlightsDots .highlight-dot').forEach((dot, idx) => {
                if (idx === activeIndex) {
                    dot.className = 'highlight-dot h-2 w-6 rounded-full bg-dagreen-800 transition-all cursor-pointer';
                } else {
                    dot.className = 'highlight-dot h-2 w-2 rounded-full bg-slate-300 hover:bg-slate-400 transition-all cursor-pointer';
                }
            });
        }

        function syncHighlightDots() {
            const track = document.getElementById('ouHighlightsTrack');
            if (!track) return;
            const step = getHighlightSlideStep();
            const maxIndex = getHighlightMaxIndex();
            const maxScroll = Math.max(0, track.scrollWidth - track.clientWidth);

            let idx = step > 0 ? Math.round(track.scrollLeft / step) : 0;
            if (maxScroll > 0 && track.scrollLeft >= maxScroll - 4) {
                idx = maxIndex;
            }
            setActiveHighlightDot(Math.max(0, Math.min(maxIndex, idx)));
        }

        function goToHighlightSlide(index) {
            const track = document.getElementById('ouHighlightsTrack');
            if (!track) return;
            const step = getHighlightSlideStep();
            const maxIndex = getHighlightMaxIndex();
            const targetIdx = Math.max(0, Math.min(maxIndex, index));
            const maxScroll = Math.max(0, track.scrollWidth - track.clientWidth);
            const targetLeft = targetIdx === maxIndex ? maxScroll : targetIdx * step;
            track.scrollTo({ left: targetLeft, behavior: 'smooth' });
            setActiveHighlightDot(targetIdx);
        }

        function scrollHighlightsCarousel(direction) {
            const track = document.getElementById('ouHighlightsTrack');
            if (!track) return;
            const step = getHighlightSlideStep();
            const maxScroll = Math.max(0, track.scrollWidth - track.clientWidth);

            if (direction > 0) {
                if (track.scrollLeft >= maxScroll - 4) {
                    track.scrollTo({ left: 0, behavior: 'smooth' });
                } else {
                    track.scrollBy({ left: step, behavior: 'smooth' });
                }
            } else {
                if (track.scrollLeft <= 4) {
                    track.scrollTo({ left: maxScroll, behavior: 'smooth' });
                } else {
                    track.scrollBy({ left: -step, behavior: 'smooth' });
                }
            }
        }

        const highlightTrack = document.getElementById('ouHighlightsTrack');
        const highlightSection = document.getElementById('ouHighlightsSection');
        if (highlightTrack) {
            highlightTrack.addEventListener('scroll', function() {
                if (highlightScrollRaf !== null) return;
                highlightScrollRaf = requestAnimationFrame(() => {
                    highlightScrollRaf = null;
                    syncHighlightDots();
                });
            }, { passive: true });
        }
        if (highlightSection) {
            highlightSection.addEventListener('mouseenter', () => { highlightCarouselPaused = true; });
            highlightSection.addEventListener('mouseleave', () => { highlightCarouselPaused = false; });
            highlightSection.addEventListener('focusin', () => { highlightCarouselPaused = true; });
            highlightSection.addEventListener('focusout', () => { highlightCarouselPaused = false; });
        }
        document.addEventListener('DOMContentLoaded', renderHighlightDots);
        window.addEventListener('resize', renderHighlightDots);
        setInterval(() => {
            if (!highlightCarouselPaused && getHighlightMaxIndex() > 0) {
                scrollHighlightsCarousel(1);
            }
        }, 6000);

        function updatePST() {
            const options = {
                timeZone: 'Asia/Manila',
                weekday: 'short',
                year: 'numeric',
                month: 'short',
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                hour12: true
            };
            const formatter = new Intl.DateTimeFormat('en-US', options);
            const el = document.getElementById('pst-time');
            if (el) el.textContent = formatter.format(new Date()) + ' PST';
        }
        setInterval(updatePST, 1000);
        updatePST();
    </script>
</body>

</html>
