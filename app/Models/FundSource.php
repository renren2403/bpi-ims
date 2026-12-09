<?php
#FundSource.php
namespace App\Models;

use Database\Factories\FundSourceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FundSource extends Model
{
    /** @use HasFactory<FundSourceFactory> */
    use HasFactory;

    public const DEFAULT_CODE = 'GAA';

    protected $fillable = [
        'code',
        'name',
        'description',
        'is_active',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function bed2Plans(): HasMany
    {
        return $this->hasMany(Bed2Plan::class);
    }

    public function monthlyReports(): HasMany
    {
        return $this->hasMany(MonthlyReport::class);
    }

    /**
     * Return the default funding source ID (GAA), creating it on demand if needed.
     */
    public static function defaultId(): int
    {
        $existingId = static::query()
            ->where('code', self::DEFAULT_CODE)
            ->value('id');

        if ($existingId !== null) {
            return (int) $existingId;
        }

        $firstActiveId = static::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->value('id');

        if ($firstActiveId !== null) {
            return (int) $firstActiveId;
        }

        return (int) static::query()->create([
            'code' => self::DEFAULT_CODE,
            'name' => 'Regular / General Appropriations Act (GAA)',
            'description' => 'Regular agency appropriation under the General Appropriations Act (GAA).',
            'is_active' => true,
        ])->id;
    }

    /**
     * Resolve an optional fund source ID, falling back to the default GAA fund source.
     */
    public static function resolveId(?int $fundSourceId = null): int
    {
        if ($fundSourceId !== null && $fundSourceId > 0) {
            return $fundSourceId;
        }

        return static::defaultId();
    }
}
