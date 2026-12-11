<?php
#OuHighlight.php
namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OuHighlight extends Model
{
    use HasFactory;

    protected $table = 'ou_highlights';

    protected $fillable = [
        'operating_unit_id',
        'title',
        'category',
        'highlight_date',
        'display_start_date',
        'display_end_date',
        'summary',
        'body',
        'photo_path',
        'sort_order',
        'is_published',
        'published_at',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'is_published' => 'boolean',
        'sort_order' => 'integer',
        'display_start_date' => 'date',
        'display_end_date' => 'date',
        'published_at' => 'datetime',
    ];

    public function operatingUnit(): BelongsTo
    {
        return $this->belongsTo(OperatingUnit::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(OuHighlightPhoto::class, 'ou_highlight_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    public function scopeVisibleOnLanding(Builder $query, ?CarbonInterface $at = null): Builder
    {
        $today = ($at ?? now())->toDateString();

        return $query
            ->where('is_published', true)
            ->where(function (Builder $q) use ($today): void {
                $q->whereNull('display_start_date')
                    ->orWhereDate('display_start_date', '<=', $today);
            })
            ->where(function (Builder $q) use ($today): void {
                $q->whereNull('display_end_date')
                    ->orWhereDate('display_end_date', '>=', $today);
            });
    }

    public function scheduleStatus(?CarbonInterface $at = null): string
    {
        if (! $this->is_published) {
            return 'hidden';
        }

        $today = ($at ?? now())->toDateString();

        if ($this->display_start_date !== null && $this->display_start_date->toDateString() > $today) {
            return 'scheduled';
        }

        if ($this->display_end_date !== null && $this->display_end_date->toDateString() < $today) {
            return 'expired';
        }

        return 'live';
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query
            ->orderBy('sort_order')
            ->orderByDesc('published_at')
            ->orderByDesc('id');
    }

    public function badgeCode(): string
    {
        return $this->operatingUnit?->code ?? 'BPI';
    }

    public function photoUrl(): ?string
    {
        if (! $this->photo_path) {
            return null;
        }

        return asset(ltrim((string) $this->photo_path, '/'));
    }

    /**
     * Return all photo URLs (cover photo first, followed by gallery photos).
     *
     * @return list<string>
     */
    public function allPhotoUrls(): array
    {
        $urls = [];
        $cover = $this->photoUrl();
        if ($cover !== null) {
            $urls[] = $cover;
        }

        $gallery = $this->relationLoaded('photos') ? $this->photos : $this->photos()->get();
        foreach ($gallery as $photo) {
            $url = $photo->photoUrl();
            if (! in_array($url, $urls, true)) {
                $urls[] = $url;
            }
        }

        return $urls;
    }

    public function totalPhotoCount(): int
    {
        return count($this->allPhotoUrls());
    }

    public function displayDate(): string
    {
        $start = $this->display_start_date;
        $end = $this->display_end_date;

        if ($start !== null && $end !== null) {
            if ($start->isSameDay($end)) {
                return $start->format('M j, Y');
            }

            if ($start->year === $end->year && $start->month === $end->month) {
                return $start->format('M j').'–'.$end->format('j, Y');
            }

            if ($start->year === $end->year) {
                return $start->format('M j').' – '.$end->format('M j, Y');
            }

            return $start->format('M j, Y').' – '.$end->format('M j, Y');
        }

        if ($start !== null) {
            return 'From '.$start->format('M j, Y');
        }

        if ($end !== null) {
            return 'Until '.$end->format('M j, Y');
        }

        if ($this->highlight_date) {
            return $this->highlight_date;
        }

        if ($this->published_at !== null) {
            return $this->published_at->format('F Y');
        }

        if ($this->created_at !== null) {
            return $this->created_at->format('F Y');
        }

        return 'FY '.date('Y');
    }
}
