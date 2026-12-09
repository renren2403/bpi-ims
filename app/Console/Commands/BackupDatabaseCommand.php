<?php
#BackupDatabaseCommand.php
namespace App\Console\Commands;

use App\Models\AuditLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use RuntimeException;
use Throwable;

class BackupDatabaseCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'bpi:backup-database {--keep=14 : Maximum number of backup archives to retain}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create a compressed database backup archive in private storage and prune old archives';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $keep = max(1, (int) $this->option('keep'));
        $backupDir = storage_path('app/private/backups');
        File::ensureDirectoryExists($backupDir);

        $connectionName = (string) config('database.default');
        $driver = (string) config("database.connections.{$connectionName}.driver", $connectionName);
        $timestamp = now()->format('Ymd-His-u');
        $canGzip = function_exists('gzencode');

        try {
            if ($driver === 'sqlite') {
                $dbPath = (string) config("database.connections.{$connectionName}.database");
                if ($dbPath !== ':memory:' && $dbPath !== '' && File::isFile($dbPath)) {
                    $rawContent = File::get($dbPath);
                    $ext = $canGzip ? 'sqlite.gz' : 'sqlite';
                    $filename = "bpi-ims-sqlite-{$timestamp}.{$ext}";
                    $payload = $canGzip ? gzencode($rawContent, 6) : $rawContent;
                } else {
                    $sql = $this->dumpSqliteViaPdo(DB::connection($connectionName)->getPdo());
                    $ext = $canGzip ? 'sql.gz' : 'sql';
                    $filename = "bpi-ims-sqlite-{$timestamp}.{$ext}";
                    $payload = $canGzip ? gzencode($sql, 6) : $sql;
                }
            } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
                $sql = $this->dumpMysqlViaPdo(DB::connection($connectionName)->getPdo());
                $ext = $canGzip ? 'sql.gz' : 'sql';
                $filename = "bpi-ims-mysql-{$timestamp}.{$ext}";
                $payload = $canGzip ? gzencode($sql, 6) : $sql;
            } else {
                $this->error("Unsupported database driver [{$driver}] for automated backup.");

                return self::FAILURE;
            }

            if ($payload === false) {
                throw new RuntimeException('Failed to compress database backup payload.');
            }

            $targetPath = $backupDir.DIRECTORY_SEPARATOR.$filename;
            File::put($targetPath, $payload);
            $sizeBytes = File::size($targetPath);
        } catch (Throwable $e) {
            report($e);
            $this->error("Database backup failed: {$e->getMessage()}");

            return self::FAILURE;
        }

        $prunedCount = $this->pruneOldBackups($backupDir, $keep);

        try {
            AuditLog::record(
                action: 'system.database_backup',
                newValues: [
                    'filename' => $filename,
                    'size_bytes' => $sizeBytes,
                    'driver' => $driver,
                    'pruned' => $prunedCount,
                ]
            );
        } catch (Throwable $e) {
            report($e);
        }

        $this->info("Database backup created: {$filename} ({$sizeBytes} bytes, pruned {$prunedCount} old archive(s)).");

        return self::SUCCESS;
    }

    private function dumpSqliteViaPdo(PDO $pdo): string
    {
        $lines = [
            '-- BPI-IPMS SQLite Snapshot',
            '-- Generated: '.now()->toIso8601String(),
            'PRAGMA foreign_keys=OFF;',
            'BEGIN TRANSACTION;',
        ];

        $tables = $pdo->query("SELECT name, sql FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name")
            ->fetchAll(PDO::FETCH_ASSOC);

        foreach ($tables as $tableInfo) {
            $tableName = (string) $tableInfo['name'];
            $createSql = (string) $tableInfo['sql'];
            $lines[] = "DROP TABLE IF EXISTS \"{$tableName}\";";
            $lines[] = $createSql.';';

            $rows = $pdo->query("SELECT * FROM \"{$tableName}\"")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $columns = implode(', ', array_map(fn (string $col): string => "\"{$col}\"", array_keys($row)));
                $values = implode(', ', array_map(fn (mixed $val): string => $this->quotePdoValue($pdo, $val), array_values($row)));
                $lines[] = "INSERT INTO \"{$tableName}\" ({$columns}) VALUES ({$values});";
            }
        }

        $lines[] = 'COMMIT;';

        return implode("\n", $lines)."\n";
    }

    private function dumpMysqlViaPdo(PDO $pdo): string
    {
        $lines = [
            '-- BPI-IPMS MySQL Snapshot',
            '-- Generated: '.now()->toIso8601String(),
            'SET FOREIGN_KEY_CHECKS=0;',
        ];

        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tables as $tableName) {
            $safeTable = str_replace('`', '``', (string) $tableName);
            $createRow = $pdo->query("SHOW CREATE TABLE `{$safeTable}`")->fetch(PDO::FETCH_NUM);
            if (! $createRow || ! isset($createRow[1])) {
                continue;
            }

            $lines[] = "DROP TABLE IF EXISTS `{$safeTable}`;";
            $lines[] = $createRow[1].';';

            $rows = $pdo->query("SELECT * FROM `{$safeTable}`")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $columns = implode(', ', array_map(fn (string $col): string => '`'.str_replace('`', '``', $col).'`', array_keys($row)));
                $values = implode(', ', array_map(fn (mixed $val): string => $this->quotePdoValue($pdo, $val), array_values($row)));
                $lines[] = "INSERT INTO `{$safeTable}` ({$columns}) VALUES ({$values});";
            }
        }

        $lines[] = 'SET FOREIGN_KEY_CHECKS=1;';

        return implode("\n", $lines)."\n";
    }

    private function quotePdoValue(PDO $pdo, mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return $pdo->quote((string) $value);
    }

    private function pruneOldBackups(string $backupDir, int $keep): int
    {
        $files = collect(File::files($backupDir))
            ->filter(fn (\SplFileInfo $file): bool => preg_match('/^bpi-ims-.*\.(sql|sqlite)(\.gz)?$/i', $file->getFilename()) === 1)
            ->sortByDesc(fn (\SplFileInfo $file): int => $file->getMTime())
            ->values();

        if ($files->count() <= $keep) {
            return 0;
        }

        $toDelete = $files->slice($keep);
        $deleted = 0;
        foreach ($toDelete as $file) {
            if (File::delete($file->getPathname())) {
                $deleted++;
            }
        }

        return $deleted;
    }
}
