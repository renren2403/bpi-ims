<?php
#AuditLog.php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuditLog extends Model
{
    protected $table = 'audit_logs';

    protected $fillable = [
        'user_id',
        'action',
        'auditable_type',
        'auditable_id',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Record an audit log event.
     *
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    public static function record(
        string $action,
        ?Model $auditable = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?Request $request = null,
        ?int $userId = null
    ): self {
        $req = $request ?? request();

        return self::create([
            'user_id' => $userId ?? Auth::id(),
            'action' => $action,
            'auditable_type' => $auditable ? get_class($auditable) : null,
            'auditable_id' => $auditable?->getKey(),
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'ip_address' => $req?->ip(),
            'user_agent' => $req ? substr((string) $req->userAgent(), 0, 500) : null,
        ]);
    }

    /**
     * Short model class name for target resource display and filtering.
     */
    public function resourceLabel(): string
    {
        if (! $this->auditable_type) {
            return 'System';
        }

        return class_basename((string) $this->auditable_type);
    }

    /**
     * Build a structured Before -> After comparison list across old_values and new_values.
     *
     * @return list<array{field: string, before: ?string, after: ?string, changed: bool}>
     */
    public function fieldDiffs(): array
    {
        /** @var array<string, mixed> $old */
        $old = is_array($this->old_values) ? $this->old_values : [];
        /** @var array<string, mixed> $new */
        $new = is_array($this->new_values) ? $this->new_values : [];

        $keys = array_values(array_unique(array_merge(array_keys($old), array_keys($new))));
        $diffs = [];

        foreach ($keys as $key) {
            $field = (string) $key;
            $hasOld = array_key_exists($key, $old);
            $hasNew = array_key_exists($key, $new);
            $isSensitive = preg_match('/password|token|secret/i', $field) === 1;

            $before = $hasOld
                ? ($isSensitive ? '[REDACTED]' : $this->formatDiffValue($old[$key]))
                : null;
            $after = $hasNew
                ? ($isSensitive ? '[REDACTED]' : $this->formatDiffValue($new[$key]))
                : null;

            $diffs[] = [
                'field' => $field,
                'before' => $before,
                'after' => $after,
                'changed' => $before !== $after,
            ];
        }

        return $diffs;
    }

    private function formatDiffValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_array($value)) {
            $encoded = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            return $encoded !== false ? $encoded : '';
        }

        return (string) $value;
    }
}
