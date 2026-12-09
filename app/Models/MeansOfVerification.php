<?php
#MeansOfVerification.php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeansOfVerification extends Model
{
    /**
     * Supported inline preview extensions mapped to explicit MIME types.
     *
     * @var array<string, string>
     */
    private const PREVIEW_MIME_MAP = [
        'pdf' => 'application/pdf',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
    ];

    protected $table = 'means_of_verification';

    protected $fillable = ['monthly_report_item_id', 'file_name', 'file_path', 'file_type', 'file_size', 'uploaded_by', 'description'];

    public function monthlyReportItem(): BelongsTo
    {
        return $this->belongsTo(MonthlyReportItem::class);
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * Determine the inline preview category ('pdf', 'image') or null when download-only.
     */
    public function previewKind(): ?string
    {
        $extension = strtolower((string) pathinfo((string) ($this->file_path ?: $this->file_name), PATHINFO_EXTENSION));
        if ($extension === '' && $this->file_name) {
            $extension = strtolower((string) pathinfo((string) $this->file_name, PATHINFO_EXTENSION));
        }

        if ($extension === 'pdf') {
            return 'pdf';
        }

        if (in_array($extension, ['png', 'jpg', 'jpeg', 'gif', 'webp'], true)) {
            return 'image';
        }

        if ($extension !== '') {
            return null;
        }

        $mime = strtolower(trim((string) $this->file_type));
        if ($mime === 'application/pdf') {
            return 'pdf';
        }

        if (in_array($mime, ['image/png', 'image/jpeg', 'image/jpg', 'image/gif', 'image/webp'], true)) {
            return 'image';
        }

        return null;
    }

    /**
     * Check whether the file supports inline browser preview.
     */
    public function isPreviewable(): bool
    {
        return $this->previewKind() !== null;
    }

    /**
     * Resolve an explicit MIME type without relying on PHP ext-fileinfo.
     */
    public function resolvedMimeType(): string
    {
        $extension = strtolower((string) pathinfo((string) ($this->file_path ?: $this->file_name), PATHINFO_EXTENSION));
        if ($extension === '' && $this->file_name) {
            $extension = strtolower((string) pathinfo((string) $this->file_name, PATHINFO_EXTENSION));
        }

        if ($extension !== '' && isset(self::PREVIEW_MIME_MAP[$extension])) {
            return self::PREVIEW_MIME_MAP[$extension];
        }

        $mime = trim((string) $this->file_type);

        return $mime !== '' ? $mime : 'application/octet-stream';
    }
}
