<?php
#Bed2DraftComment.php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Bed2DraftComment extends Model
{
    protected static function booted(): void
    {
        static::creating(function (self $comment): void {
            if ($comment->fund_source_id === null) {
                $comment->fund_source_id = FundSource::defaultId();
            }
        });
    }

    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'operating_unit_id',
        'year',
        'fund_source_id',
        'user_id',
        'comment',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
        ];
    }

    public function operatingUnit(): BelongsTo
    {
        return $this->belongsTo(OperatingUnit::class);
    }

    public function fundSource(): BelongsTo
    {
        return $this->belongsTo(FundSource::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
