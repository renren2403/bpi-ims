<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $ouHighlight->title }} &bull; Bureau of Plant Industry (BPI-IPMS)</title>
    <link rel="icon" type="image/png" href="{{ asset('images/bpi-logo.png') }}">
    <link rel="shortcut icon" type="image/png" href="{{ asset('images/bpi-logo.png') }}">
    @vite(['resources/css/app.css'])
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
        }
    </style>
</head>

<body class="bg-slate-100 text-slate-800 flex flex-col min-h-screen antialiased selection:bg-dagreen-800 selection:text-white">
    @php
        $galleryUrls = $ouHighlight->allPhotoUrls();
    @endphp

    <!-- 1. OFFICIAL TOP BAR -->
    <div class="bg-dagreen-950 text-emerald-100/90 text-[11px] px-6 lg:px-12 xl:px-16 py-2 border-b-2 border-amber-500 w-full">
        <div class="w-full flex flex-col md:flex-row justify-between items-center gap-2">
            <div class="flex items-center gap-2.5">
                <a href="{{ route('landing') }}" class="font-extrabold text-white uppercase tracking-wider flex items-center gap-2 hover:text-amber-300 transition">
                    <img src="{{ asset('images/bpi-logo.png') }}" alt="DA-BPI Logo" class="w-5 h-5 object-contain shrink-0">
                    <span>Bureau of Plant Industry</span>
                </a>
                <span class="text-dagreen-700">&bull;</span>
                <span class="text-emerald-300 font-bold">PMO Bulletin &amp; OU Spotlights</span>
            </div>
            <div class="flex items-center gap-4 text-slate-300">
                <span class="hidden sm:inline">Planning &amp; Management Office (PMO)</span>
                <span class="hidden sm:inline text-dagreen-700">&bull;</span>
                <span id="pst-time" class="font-bold text-amber-400 tracking-wide">PST Manila</span>
            </div>
        </div>
    </div>

    <!-- 2. MASTHEAD -->
    <header class="bg-white border-b border-slate-200 shadow-2xs w-full">
        <div class="max-w-5xl mx-auto px-6 py-4 flex flex-wrap items-center justify-between gap-3">
            <a href="{{ route('landing') }}#ouHighlightsSection"
                class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border border-slate-200 bg-slate-50 hover:bg-dagreen-50 hover:border-dagreen-400 text-xs font-extrabold text-slate-700 hover:text-dagreen-900 transition">
                <span>&larr;</span>
                <span>Back to Bureau Homepage</span>
            </a>

            <div class="flex items-center gap-2">
                @if ($canPreviewNonLive ?? false)
                    <a href="{{ route('admin.ou-highlights.index') }}"
                        class="px-3.5 py-2 rounded-xl border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-extrabold transition">
                        Manage Highlights
                    </a>
                @endif
                @auth
                    <a href="{{ route('dashboard') }}"
                        class="px-4 py-2 rounded-xl bg-dagreen-800 hover:bg-dagreen-900 text-white text-xs font-extrabold transition">
                        Go to Dashboard &rarr;
                    </a>
                @else
                    <a href="{{ route('login') }}"
                        class="px-4 py-2 rounded-xl bg-dagreen-800 hover:bg-dagreen-900 text-white text-xs font-extrabold transition">
                        Personnel Sign In &rarr;
                    </a>
                @endauth
            </div>
        </div>
    </header>

    <!-- 3. ARTICLE CONTENT -->
    <main class="flex-1 py-8 px-6">
        <div class="max-w-5xl mx-auto space-y-8">
            @if ($ouHighlight->scheduleStatus() !== 'live')
                <div class="p-4 rounded-xl bg-amber-50 border border-amber-300 text-amber-950 text-xs font-bold flex items-center justify-between gap-3">
                    <span>
                        PMO Preview Notice: This highlight is currently <strong>{{ strtoupper($ouHighlight->scheduleStatus()) }}</strong> and is not visible to public visitors.
                    </span>
                    <span class="px-2 py-0.5 rounded bg-amber-200 text-amber-900 uppercase text-[10px] font-black">
                        {{ $ouHighlight->scheduleStatus() }}
                    </span>
                </div>
            @endif

            <article class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <!-- Cover / Active Photo -->
                @if ($ouHighlight->photoUrl())
                    <button type="button" id="heroPhotoBtn" onclick="openGalleryLightbox(activePhotoIndex)"
                        class="block w-full h-72 sm:h-96 bg-slate-100 border-b border-slate-200 overflow-hidden cursor-zoom-in group relative">
                        <img id="heroPhotoImg" src="{{ $ouHighlight->photoUrl() }}" alt="{{ $ouHighlight->title }}"
                            class="w-full h-full object-cover group-hover:scale-[1.02] transition duration-500">
                        @if (count($galleryUrls) > 1)
                            <span class="absolute bottom-3 right-3 px-3 py-1 rounded-lg bg-slate-900/80 text-white text-xs font-bold shadow">
                                📷 <span id="heroPhotoCounter">1 / {{ count($galleryUrls) }}</span> &bull; Click to enlarge
                            </span>
                        @endif
                    </button>
                @else
                    <div class="w-full h-56 bg-gradient-to-br from-emerald-50 via-slate-100 to-amber-50/70 border-b border-slate-200 flex flex-col items-center justify-center gap-2 text-center px-6">
                        <div class="w-14 h-14 rounded-full bg-white border border-slate-200 shadow-2xs flex items-center justify-center text-slate-400">
                            <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8"
                                    d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                        </div>
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-400">
                            {{ $ouHighlight->badgeCode() }} Spotlight
                        </span>
                    </div>
                @endif

                <div class="p-6 sm:p-9 space-y-6">
                    <!-- Metadata Badges (No public posting dates shown) -->
                    <div class="flex flex-wrap items-center gap-2.5">
                        <span class="px-3 py-1 rounded-md bg-dagreen-950 text-white text-[11px] font-black uppercase tracking-wider">
                            {{ $ouHighlight->operatingUnit ? $ouHighlight->operatingUnit->code.' — '.$ouHighlight->operatingUnit->name : 'BPI Bureau-Wide' }}
                        </span>
                        <span class="px-3 py-1 rounded-md bg-amber-50 text-amber-800 border border-amber-200 text-[11px] font-bold uppercase tracking-wider">
                            {{ $ouHighlight->category }}
                        </span>
                    </div>

                    <!-- Headline & Summary Callout -->
                    <div class="space-y-4">
                        <h1 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight leading-snug">
                            {{ $ouHighlight->title }}
                        </h1>
                        <p class="p-4 rounded-xl bg-emerald-50/80 border border-emerald-200/80 text-sm font-bold text-dagreen-900 leading-relaxed">
                            {{ $ouHighlight->summary }}
                        </p>
                    </div>

                    <!-- Full Story Body -->
                    <div class="text-sm sm:text-base text-slate-700 leading-relaxed space-y-4 border-t border-slate-100 pt-5">
                        {!! nl2br(e($ouHighlight->body)) !!}
                    </div>

                    <!-- Photo Gallery Grid (when multiple photos exist) -->
                    @if (count($galleryUrls) > 1)
                        <div class="pt-6 border-t border-slate-100 space-y-3">
                            <div class="flex items-center justify-between gap-2">
                                <h2 class="text-sm font-extrabold uppercase tracking-wider text-slate-800">
                                    Photo Gallery ({{ count($galleryUrls) }})
                                </h2>
                                <span class="text-[11px] text-slate-400 font-semibold">Click a photo to preview above</span>
                            </div>
                            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-3" id="galleryThumbGrid">
                                @foreach ($galleryUrls as $photoIdx => $photoUrl)
                                    <button type="button"
                                        data-gallery-thumb="{{ $photoIdx }}"
                                        onclick="selectHeroPhoto({{ $photoIdx }})"
                                        class="group relative aspect-4/3 rounded-xl border bg-slate-100 overflow-hidden cursor-pointer focus:outline-none focus:ring-2 focus:ring-dagreen-600/40 transition {{ $photoIdx === 0 ? 'border-dagreen-700 ring-2 ring-dagreen-700/60' : 'border-slate-200 hover:border-dagreen-500' }}">
                                        <img src="{{ $photoUrl }}" alt="{{ $ouHighlight->title }} photo {{ $photoIdx + 1 }}"
                                            class="w-full h-full object-cover group-hover:scale-105 transition duration-300">
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <!-- Footer Metadata -->
                    <div class="pt-5 border-t border-slate-100 flex flex-wrap items-center justify-between gap-3 text-xs text-slate-500">
                        <span>Published via <strong>BPI Planning &amp; Management Office (PMO)</strong></span>
                        <a href="{{ route('landing') }}#ouHighlightsSection"
                            class="font-extrabold text-dagreen-800 hover:underline">
                            &larr; View All Division Highlights
                        </a>
                    </div>
                </div>
            </article>

            @if ($otherHighlights->isNotEmpty())
                <section class="space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-200 pb-2">
                        <h2 class="text-base font-extrabold text-slate-900">More Division Highlights</h2>
                        <a href="{{ route('landing') }}#ouHighlightsSection" class="text-xs font-bold text-dagreen-800 hover:underline">
                            See all &rarr;
                        </a>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                        @foreach ($otherHighlights as $other)
                            @php $otherPhotoCount = $other->totalPhotoCount(); @endphp
                            <a href="{{ route('highlights.show', $other) }}"
                                class="group bg-white rounded-xl border border-slate-200 hover:border-dagreen-600 shadow-xs hover:shadow-md transition overflow-hidden flex flex-col justify-between">
                                <div>
                                    <div class="relative h-40 w-full bg-gradient-to-br from-emerald-50 via-slate-100 to-amber-50/70 border-b border-slate-200 overflow-hidden flex items-center justify-center">
                                        @if ($other->photoUrl())
                                            <img src="{{ $other->photoUrl() }}" alt="{{ $other->title }}"
                                                class="w-full h-full object-cover group-hover:scale-105 transition duration-500">
                                        @else
                                            <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                                {{ $other->badgeCode() }} Spotlight
                                            </span>
                                        @endif
                                        <span class="absolute top-2.5 left-2.5 px-2 py-0.5 rounded bg-dagreen-950/85 text-white text-[10px] font-black">
                                            {{ $other->badgeCode() }}
                                        </span>
                                        @if ($otherPhotoCount > 1)
                                            <span class="absolute bottom-2 right-2 px-2 py-0.5 rounded bg-slate-900/80 text-white text-[10px] font-bold">
                                                📷 {{ $otherPhotoCount }}
                                            </span>
                                        @endif
                                    </div>
                                    <div class="p-4 space-y-1.5">
                                        <h3 class="font-extrabold text-sm text-slate-900 group-hover:text-dagreen-800 transition leading-snug">
                                            {{ $other->title }}
                                        </h3>
                                        <p class="text-xs text-slate-500 line-clamp-2">{{ $other->summary }}</p>
                                    </div>
                                </div>
                                <div class="px-4 py-2.5 border-t border-slate-100 text-[11px] font-bold text-dagreen-800 flex items-center justify-end">
                                    <span>Read &rarr;</span>
                                </div>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>
    </main>

    <!-- Photo Gallery Lightbox Modal -->
    @if (count($galleryUrls) > 0)
        <div id="galleryLightbox"
            onclick="if (event.target === this) closeGalleryLightbox()"
            class="hidden fixed inset-0 z-50 bg-slate-950/90 backdrop-blur-xs items-center justify-center p-4">
            <button type="button" onclick="closeGalleryLightbox()"
                class="absolute top-4 right-4 w-10 h-10 rounded-full bg-white/10 hover:bg-white/20 text-white text-2xl font-bold flex items-center justify-center cursor-pointer"
                title="Close">&times;</button>

            @if (count($galleryUrls) > 1)
                <button type="button" onclick="stepGalleryLightbox(-1)"
                    class="absolute left-3 sm:left-6 w-11 h-11 rounded-full bg-white/15 hover:bg-white/25 text-white flex items-center justify-center cursor-pointer"
                    aria-label="Previous photo">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M15 19l-7-7 7-7" />
                    </svg>
                </button>
                <button type="button" onclick="stepGalleryLightbox(1)"
                    class="absolute right-3 sm:right-6 w-11 h-11 rounded-full bg-white/15 hover:bg-white/25 text-white flex items-center justify-center cursor-pointer"
                    aria-label="Next photo">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M9 5l7 7-7 7" />
                    </svg>
                </button>
            @endif

            <div class="max-w-4xl w-full flex flex-col items-center gap-3">
                <img id="galleryLightboxImg" src="" alt="{{ $ouHighlight->title }}"
                    class="max-h-[80vh] max-w-full rounded-xl object-contain shadow-2xl">
                <span id="galleryLightboxCounter" class="text-xs font-bold text-slate-300"></span>
            </div>
        </div>
    @endif

    <!-- 4. FOOTER -->
    <footer class="bg-dagreen-950 text-slate-300 text-xs mt-10 border-t-4 border-dagreen-700 w-full">
        <div class="max-w-5xl mx-auto px-6 py-5 flex flex-col sm:flex-row items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <img src="{{ asset('images/ph-coat-of-arms.svg') }}" alt="Coat of Arms of the Philippines" class="w-8 h-8 object-contain shrink-0">
                <img src="{{ asset('images/ph-flag.svg') }}" alt="Flag of the Philippines" class="w-5 h-3 object-cover rounded-[2px] border border-white/20 shrink-0">
                <span class="text-[11px] text-emerald-100/90 font-semibold">
                    &copy; {{ date('Y') }} Bureau of Plant Industry &bull; Department of Agriculture
                </span>
            </div>
            <span class="text-[10.5px] text-emerald-200/75">Integrated Performance Monitoring System</span>
        </div>
    </footer>

    <script>
        const galleryImages = @json($galleryUrls);
        let activePhotoIndex = 0;
        let lightboxIndex = 0;

        function selectHeroPhoto(index) {
            if (!galleryImages.length) return;
            activePhotoIndex = Math.max(0, Math.min(galleryImages.length - 1, index));

            const heroImg = document.getElementById('heroPhotoImg');
            const heroCounter = document.getElementById('heroPhotoCounter');
            if (heroImg) {
                heroImg.src = galleryImages[activePhotoIndex];
                heroImg.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
            if (heroCounter) {
                heroCounter.textContent = `${activePhotoIndex + 1} / ${galleryImages.length}`;
            }

            document.querySelectorAll('[data-gallery-thumb]').forEach((btn) => {
                const idx = Number(btn.getAttribute('data-gallery-thumb'));
                const isActive = idx === activePhotoIndex;
                btn.classList.toggle('border-dagreen-700', isActive);
                btn.classList.toggle('ring-2', isActive);
                btn.classList.toggle('ring-dagreen-700/60', isActive);
                btn.classList.toggle('border-slate-200', !isActive);
                btn.classList.toggle('hover:border-dagreen-500', !isActive);
            });
        }

        function openGalleryLightbox(index) {
            if (!galleryImages.length) return;
            lightboxIndex = Math.max(0, Math.min(galleryImages.length - 1, index));
            const box = document.getElementById('galleryLightbox');
            const img = document.getElementById('galleryLightboxImg');
            const counter = document.getElementById('galleryLightboxCounter');
            if (!box || !img) return;
            img.src = galleryImages[lightboxIndex];
            if (counter) {
                counter.textContent = `${lightboxIndex + 1} / ${galleryImages.length}`;
            }
            box.classList.remove('hidden');
            box.classList.add('flex');
        }

        function closeGalleryLightbox() {
            const box = document.getElementById('galleryLightbox');
            if (!box) return;
            box.classList.add('hidden');
            box.classList.remove('flex');
        }

        function stepGalleryLightbox(delta) {
            if (galleryImages.length <= 1) return;
            const next = (lightboxIndex + delta + galleryImages.length) % galleryImages.length;
            openGalleryLightbox(next);
        }

        document.addEventListener('keydown', function(e) {
            const box = document.getElementById('galleryLightbox');
            if (!box || box.classList.contains('hidden')) return;
            if (e.key === 'Escape') closeGalleryLightbox();
            if (e.key === 'ArrowRight') stepGalleryLightbox(1);
            if (e.key === 'ArrowLeft') stepGalleryLightbox(-1);
        });

        function updatePST() {
            const formatter = new Intl.DateTimeFormat('en-US', {
                timeZone: 'Asia/Manila',
                weekday: 'short',
                year: 'numeric',
                month: 'short',
                day: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                hour12: true
            });
            const el = document.getElementById('pst-time');
            if (el) el.textContent = formatter.format(new Date()) + ' PST';
        }
        setInterval(updatePST, 1000);
        updatePST();
    </script>
</body>

</html>
