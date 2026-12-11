<?php
#OuHighlightPhoto.php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OuHighlightPhoto extends Model
{
    protected $table = 'ou_highlight_photos';

    protected $fillable = [
        'ou_highlight_id',
        'photo_path',
        'sort_order',
    ];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    public function highlight(): BelongsTo
    {
        return $this->belongsTo(OuHighlight::class, 'ou_highlight_id');
    }

    public function photoUrl(): string
    {
        return asset(ltrim((string) $this->photo_path, '/'));
    }
}
