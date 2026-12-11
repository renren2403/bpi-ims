<?php
#OuHighlightController.php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\OperatingUnit;
use App\Models\OuHighlight;
use App\Models\OuHighlightPhoto;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class OuHighlightController extends Controller
{
    /**
     * Enforce PMO Governance access for managing landing page OU highlights.
     */
    private function authorizeAccess(): User
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user || (! $user->hasAnyRole(['superadmin', 'admin', 'evaluator']) && ! $user->can('highlights.manage'))) {
            abort(403, 'Unauthorized. Only Administrators or PMO Evaluators may manage OU Highlights.');
        }

        return $user;
    }

    /**
     * Display the PMO Governance OU Highlights bulletin manager.
     */
    public function index(Request $request): View
    {
        $this->authorizeAccess();

        $query = OuHighlight::with(['operatingUnit', 'photos', 'createdBy', 'updatedBy']);

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search): void {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhere('summary', 'like', "%{$search}%")
                    ->orWhere('highlight_date', 'like', "%{$search}%")
                    ->orWhereHas('operatingUnit', function ($ouQuery) use ($search): void {
                        $ouQuery->where('code', 'like', "%{$search}%")
                            ->orWhere('name', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('operating_unit_id')) {
            $rawOu = (string) $request->input('operating_unit_id');
            if ($rawOu === 'bureau') {
                $query->whereNull('operating_unit_id');
            } else {
                $query->where('operating_unit_id', (int) $rawOu);
            }
        }

        $today = now()->toDateString();

        if ($request->filled('status')) {
            $status = (string) $request->input('status');
            if ($status === 'live') {
                $query->visibleOnLanding();
            } elseif ($status === 'scheduled') {
                $query->where('is_published', true)
                    ->whereDate('display_start_date', '>', $today);
            } elseif ($status === 'expired') {
                $query->where('is_published', true)
                    ->whereDate('display_end_date', '<', $today);
            } elseif ($status === 'published') {
                $query->where('is_published', true);
            } elseif ($status === 'draft') {
                $query->where('is_published', false);
            }
        }

        $highlights = $query->ordered()->paginate(12)->withQueryString();
        $totalCount = OuHighlight::count();
        $liveCount = OuHighlight::visibleOnLanding()->count();
        $scheduledCount = OuHighlight::where('is_published', true)
            ->whereDate('display_start_date', '>', $today)
            ->count();
        $inactiveCount = OuHighlight::where(function ($q) use ($today): void {
            $q->where('is_published', false)
                ->orWhereDate('display_end_date', '<', $today);
        })->count();
        $operatingUnits = OperatingUnit::where('is_active', true)->orderBy('code')->get();

        return view('admin.ou-highlights.index', compact(
            'highlights',
            'totalCount',
            'liveCount',
            'scheduledCount',
            'inactiveCount',
            'operatingUnits'
        ));
    }

    /**
     * Store a newly created OU highlight and optional cover photo.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $this->authorizeAccess();

        $validated = $request->validate([
            'operating_unit_id' => ['nullable', 'exists:operating_units,id'],
            'title' => ['required', 'string', 'max:200'],
            'category' => ['required', 'string', 'max:80'],
            'highlight_date' => ['nullable', 'string', 'max:80'],
            'display_start_date' => ['nullable', 'date'],
            'display_end_date' => ['nullable', 'date', 'after_or_equal:display_start_date'],
            'summary' => ['required', 'string', 'max:500'],
            'body' => ['required', 'string', 'max:10000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_published' => ['nullable', 'boolean'],
            'photo' => ['nullable', 'file', 'extensions:jpg,jpeg,png,webp', 'max:4096'],
            'photos' => ['nullable', 'array', 'max:20'],
            'photos.*' => ['file', 'extensions:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        $photoPath = null;
        if ($request->hasFile('photo')) {
            $photoPath = $this->storePhoto($request->file('photo'));
        }

        /** @var array<int, UploadedFile> $galleryFiles */
        $galleryFiles = $request->file('photos', []);
        if (! is_array($galleryFiles)) {
            $galleryFiles = [];
        }

        if ($photoPath === null && count($galleryFiles) > 0) {
            $firstFile = array_shift($galleryFiles);
            if ($firstFile instanceof UploadedFile) {
                $photoPath = $this->storePhoto($firstFile);
            }
        }

        $isPublished = $request->boolean('is_published', true);
        $startDate = $validated['display_start_date'] ?? null;
        $endDate = $validated['display_end_date'] ?? null;

        $highlight = OuHighlight::create([
            'operating_unit_id' => ! empty($validated['operating_unit_id']) ? (int) $validated['operating_unit_id'] : null,
            'title' => trim($validated['title']),
            'category' => trim($validated['category']),
            'highlight_date' => ($startDate || $endDate)
                ? null
                : (isset($validated['highlight_date']) && trim((string) $validated['highlight_date']) !== ''
                    ? trim((string) $validated['highlight_date'])
                    : null),
            'display_start_date' => $startDate,
            'display_end_date' => $endDate,
            'summary' => trim($validated['summary']),
            'body' => trim($validated['body']),
            'photo_path' => $photoPath,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_published' => $isPublished,
            'published_at' => $isPublished ? now() : null,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        $this->appendGalleryPhotos($highlight, $galleryFiles);
        $highlight->load('photos');

        try {
            AuditLog::record(
                action: 'ou_highlight.created',
                auditable: $highlight,
                newValues: [
                    'title' => $highlight->title,
                    'operating_unit' => $highlight->badgeCode(),
                    'category' => $highlight->category,
                    'display_start_date' => $highlight->display_start_date?->toDateString(),
                    'display_end_date' => $highlight->display_end_date?->toDateString(),
                    'sort_order' => $highlight->sort_order,
                    'is_published' => $highlight->is_published,
                    'has_photo' => $highlight->photo_path !== null,
                    'total_photos' => $highlight->totalPhotoCount(),
                ],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        return redirect()->route('admin.ou-highlights.index')
            ->with('status', "OU highlight \"{$highlight->title}\" saved successfully.");
    }

    /**
     * Update an existing OU highlight and optionally replace/remove its cover photo.
     */
    public function update(Request $request, OuHighlight $ouHighlight): RedirectResponse
    {
        $user = $this->authorizeAccess();

        $validated = $request->validate([
            'operating_unit_id' => ['nullable', 'exists:operating_units,id'],
            'title' => ['required', 'string', 'max:200'],
            'category' => ['required', 'string', 'max:80'],
            'highlight_date' => ['nullable', 'string', 'max:80'],
            'display_start_date' => ['nullable', 'date'],
            'display_end_date' => ['nullable', 'date', 'after_or_equal:display_start_date'],
            'summary' => ['required', 'string', 'max:500'],
            'body' => ['required', 'string', 'max:10000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_published' => ['nullable', 'boolean'],
            'remove_photo' => ['nullable', 'boolean'],
            'photo' => ['nullable', 'file', 'extensions:jpg,jpeg,png,webp', 'max:4096'],
            'photos' => ['nullable', 'array', 'max:20'],
            'photos.*' => ['file', 'extensions:jpg,jpeg,png,webp', 'max:4096'],
            'remove_gallery_ids' => ['nullable', 'array'],
            'remove_gallery_ids.*' => ['integer'],
        ]);

        $ouHighlight->loadMissing(['operatingUnit', 'photos']);
        $oldValues = [
            'title' => $ouHighlight->title,
            'operating_unit' => $ouHighlight->badgeCode(),
            'category' => $ouHighlight->category,
            'highlight_date' => $ouHighlight->highlight_date,
            'display_start_date' => $ouHighlight->display_start_date?->toDateString(),
            'display_end_date' => $ouHighlight->display_end_date?->toDateString(),
            'sort_order' => $ouHighlight->sort_order,
            'is_published' => $ouHighlight->is_published,
            'photo_path' => $ouHighlight->photo_path,
            'total_photos' => $ouHighlight->totalPhotoCount(),
        ];

        $photoPath = $ouHighlight->photo_path;
        if ($request->boolean('remove_photo') && $photoPath) {
            $this->deletePhotoFile($photoPath);
            $photoPath = null;
        }
        if ($request->hasFile('photo')) {
            if ($photoPath) {
                $this->deletePhotoFile($photoPath);
            }
            $photoPath = $this->storePhoto($request->file('photo'));
        }

        $removeGalleryIds = array_map('intval', (array) ($validated['remove_gallery_ids'] ?? []));
        if ($removeGalleryIds !== []) {
            $photosToDelete = $ouHighlight->photos()->whereIn('id', $removeGalleryIds)->get();
            foreach ($photosToDelete as $galleryPhoto) {
                $this->deletePhotoFile($galleryPhoto->photo_path);
                $galleryPhoto->delete();
            }
        }

        /** @var array<int, UploadedFile> $galleryFiles */
        $galleryFiles = $request->file('photos', []);
        if (! is_array($galleryFiles)) {
            $galleryFiles = [];
        }
        if ($photoPath === null && count($galleryFiles) > 0) {
            $firstFile = array_shift($galleryFiles);
            if ($firstFile instanceof UploadedFile) {
                $photoPath = $this->storePhoto($firstFile);
            }
        }

        $isPublished = $request->boolean('is_published', false);
        $publishedAt = $isPublished
            ? ($ouHighlight->published_at ?? now())
            : $ouHighlight->published_at;
        $startDate = $validated['display_start_date'] ?? null;
        $endDate = $validated['display_end_date'] ?? null;

        $ouHighlight->update([
            'operating_unit_id' => ! empty($validated['operating_unit_id']) ? (int) $validated['operating_unit_id'] : null,
            'title' => trim($validated['title']),
            'category' => trim($validated['category']),
            'highlight_date' => ($startDate || $endDate)
                ? null
                : (isset($validated['highlight_date']) && trim((string) $validated['highlight_date']) !== ''
                    ? trim((string) $validated['highlight_date'])
                    : null),
            'display_start_date' => $startDate,
            'display_end_date' => $endDate,
            'summary' => trim($validated['summary']),
            'body' => trim($validated['body']),
            'photo_path' => $photoPath,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_published' => $isPublished,
            'published_at' => $publishedAt,
            'updated_by' => $user->id,
        ]);

        $this->appendGalleryPhotos($ouHighlight, $galleryFiles);
        $ouHighlight->load(['operatingUnit', 'photos']);

        try {
            AuditLog::record(
                action: 'ou_highlight.updated',
                auditable: $ouHighlight,
                oldValues: $oldValues,
                newValues: [
                    'title' => $ouHighlight->title,
                    'operating_unit' => $ouHighlight->badgeCode(),
                    'category' => $ouHighlight->category,
                    'highlight_date' => $ouHighlight->highlight_date,
                    'display_start_date' => $ouHighlight->display_start_date?->toDateString(),
                    'display_end_date' => $ouHighlight->display_end_date?->toDateString(),
                    'sort_order' => $ouHighlight->sort_order,
                    'is_published' => $ouHighlight->is_published,
                    'photo_path' => $ouHighlight->photo_path,
                    'total_photos' => $ouHighlight->totalPhotoCount(),
                ],
                request: $request
            );
        } catch (Throwable $e) {
            report($e);
        }

        return redirect()->route('admin.ou-highlights.index')
            ->with('status', "OU highlight \"{$ouHighlight->title}\" updated successfully.");
    }

    /**
     * Toggle whether an OU highlight is published on the landing page carousel.
     */
    public function togglePublish(OuHighlight $ouHighlight): RedirectResponse
    {
        $user = $this->authorizeAccess();

        $oldPublished = (bool) $ouHighlight->is_published;
        $newPublished = ! $oldPublished;

        $ouHighlight->update([
            'is_published' => $newPublished,
            'published_at' => $newPublished ? ($ouHighlight->published_at ?? now()) : $ouHighlight->published_at,
            'updated_by' => $user->id,
        ]);

        try {
            AuditLog::record(
                action: 'ou_highlight.publish_toggled',
                auditable: $ouHighlight,
                oldValues: ['is_published' => $oldPublished],
                newValues: ['is_published' => $newPublished],
                request: request()
            );
        } catch (Throwable $e) {
            report($e);
        }

        $label = $newPublished ? 'published to landing page' : 'hidden from landing page';

        return redirect()->route('admin.ou-highlights.index')
            ->with('status', "OU highlight \"{$ouHighlight->title}\" {$label}.");
    }

    /**
     * Remove an OU highlight and delete its uploaded photo if present.
     */
    public function destroy(OuHighlight $ouHighlight): RedirectResponse
    {
        $this->authorizeAccess();

        $ouHighlight->loadMissing(['operatingUnit', 'photos']);
        $oldValues = [
            'id' => $ouHighlight->id,
            'title' => $ouHighlight->title,
            'operating_unit' => $ouHighlight->badgeCode(),
            'category' => $ouHighlight->category,
            'photo_path' => $ouHighlight->photo_path,
            'gallery_count' => $ouHighlight->photos->count(),
        ];
        $title = $ouHighlight->title;

        if ($ouHighlight->photo_path) {
            $this->deletePhotoFile($ouHighlight->photo_path);
        }
        foreach ($ouHighlight->photos as $galleryPhoto) {
            $this->deletePhotoFile($galleryPhoto->photo_path);
        }

        try {
            AuditLog::record(
                action: 'ou_highlight.deleted',
                auditable: $ouHighlight,
                oldValues: $oldValues,
                request: request()
            );
        } catch (Throwable $e) {
            report($e);
        }

        $ouHighlight->delete();

        return redirect()->route('admin.ou-highlights.index')
            ->with('status', "OU highlight \"{$title}\" deleted.");
    }

    /**
     * @param  array<int, UploadedFile>  $files
     */
    private function appendGalleryPhotos(OuHighlight $highlight, array $files): void
    {
        if ($files === []) {
            return;
        }

        $nextOrder = (int) ($highlight->photos()->max('sort_order') ?? 0);
        foreach ($files as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }
            $nextOrder++;
            OuHighlightPhoto::create([
                'ou_highlight_id' => $highlight->id,
                'photo_path' => $this->storePhoto($file),
                'sort_order' => $nextOrder,
            ]);
        }
    }

    private function storePhoto(UploadedFile $file): string
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $fileName = 'highlight-'.time().'-'.Str::lower(Str::random(8)).'.'.$ext;
        $destinationDir = public_path('uploads/highlights');
        File::ensureDirectoryExists($destinationDir);

        $targetPath = $destinationDir.DIRECTORY_SEPARATOR.$fileName;
        copy($file->getRealPath(), $targetPath);

        return 'uploads/highlights/'.$fileName;
    }

    private function deletePhotoFile(string $relativePath): void
    {
        $normalized = ltrim(str_replace('\\', '/', $relativePath), '/');
        if (! str_starts_with($normalized, 'uploads/highlights/')) {
            return;
        }

        $fullPath = public_path($normalized);
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }
}
