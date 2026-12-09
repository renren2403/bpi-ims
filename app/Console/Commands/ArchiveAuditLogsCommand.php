<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

class ArchiveAuditLogsCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'bpi:archive-audit-logs
        {--days=1095 : Archive audit log rows older than this many days (default: 1095 = 3 years)}
        {--prune : Delete archived rows from audit_logs after verifying the archive on disk}
        {--dry-run : Report how many rows would be archived without writing or deleting anything}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Export old audit_logs entries to a SHA-256 checksummed private archive and optionally prune them';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $shouldPrune = (bool) $this->option('prune');
        $isDryRun = (bool) $this->option('dry-run');
        $cutoff = now()->subDays($days);

        $baseQuery = AuditLog::query()
            ->where('created_at', '<', $cutoff)
            ->orderBy('id');

        $eligibleCount = (clone $baseQuery)->count();

        if ($eligibleCount === 0) {
            $this->info("No audit logs older than {$days} day(s) (before {$cutoff->toDateTimeString()}).");

            return self::SUCCESS;
        }

        if ($isDryRun) {
            $actionLabel = $shouldPrune ? 'archive and prune' : 'archive (keep in DB)';
            $this->info("[DRY RUN] Would {$actionLabel} {$eligibleCount} audit log row(s) created before {$cutoff->toDateTimeString()}.");

            return self::SUCCESS;
        }

        $archiveDir = storage_path('app/private/audit-archives');
        File::ensureDirectoryExists($archiveDir);

        $timestamp = now()->format('Ymd-His-u');
        $canGzip = function_exists('gzopen');
        $ext = $canGzip ? 'jsonl.gz' : 'jsonl';
        $filename = "bpi-ims-audit-logs-before-{$cutoff->format('Ymd')}-{$timestamp}.{$ext}";
        $targetPath = $archiveDir.DIRECTORY_SEPARATOR.$filename;
        $checksumPath = $targetPath.'.sha256';

        $archivedIds = [];
        $exportedCount = 0;

        try {
            $handle = $canGzip ? gzopen($targetPath, 'wb6') : fopen($targetPath, 'wb');
            if ($handle === false) {
                throw new RuntimeException("Unable to open archive file for writing: {$targetPath}");
            }

            try {
                (clone $baseQuery)->chunkById(500, function ($logs) use ($handle, $canGzip, &$archivedIds, &$exportedCount): void {
                    foreach ($logs as $log) {
                        $line = json_encode([
                            'id' => $log->id,
                            'user_id' => $log->user_id,
                            'action' => $log->action,
                            'auditable_type' => $log->auditable_type,
                            'auditable_id' => $log->auditable_id,
                            'old_values' => $log->old_values,
                            'new_values' => $log->new_values,
                            'ip_address' => $log->ip_address,
                            'user_agent' => $log->user_agent,
                            'created_at' => $log->created_at?->toIso8601String(),
                            'updated_at' => $log->updated_at?->toIso8601String(),
                        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

                        if ($line === false) {
                            throw new RuntimeException("Failed to JSON-encode audit_logs row #{$log->id}.");
                        }

                        $written = $canGzip
                            ? gzwrite($handle, $line."\n")
                            : fwrite($handle, $line."\n");

                        if ($written === false) {
                            throw new RuntimeException("Failed writing audit_logs row #{$log->id} to archive.");
                        }

                        $archivedIds[] = $log->id;
                        $exportedCount++;
                    }
                });
            } finally {
                if ($canGzip) {
                    gzclose($handle);
                } else {
                    fclose($handle);
                }
            }

            if (! File::isFile($targetPath) || File::size($targetPath) === 0) {
                throw new RuntimeException('Archive file verification failed (missing or empty file).');
            }

            $sha256 = hash_file('sha256', $targetPath);
            if ($sha256 === false) {
                throw new RuntimeException('Failed to compute SHA-256 checksum for archive.');
            }

            File::put($checksumPath, "{$sha256}  {$filename}\n");
            $sizeBytes = File::size($targetPath);

            $prunedCount = 0;
            if ($shouldPrune && $archivedIds !== []) {
                foreach (array_chunk($archivedIds, 500) as $idChunk) {
                    $prunedCount += AuditLog::whereIn('id', $idChunk)->delete();
                }
            }
        } catch (Throwable $e) {
            File::delete($targetPath);
            File::delete($checksumPath);
            report($e);
            $this->error("Audit log archival failed: {$e->getMessage()}");

            return self::FAILURE;
        }

        try {
            AuditLog::record(
                action: 'system.audit_logs_archived',
                newValues: [
                    'filename' => $filename,
                    'sha256' => $sha256,
                    'size_bytes' => $sizeBytes,
                    'cutoff_date' => $cutoff->toIso8601String(),
                    'archived_rows' => $exportedCount,
                    'pruned_rows' => $prunedCount,
                ]
            );
        } catch (Throwable $e) {
            report($e);
        }

        $this->info(sprintf(
            'Audit logs archived: %s (%d row(s), %d bytes, pruned %d, SHA-256: %s).',
            $filename,
            $exportedCount,
            $sizeBytes,
            $prunedCount,
            $sha256
        ));

        return self::SUCCESS;
    }
}
