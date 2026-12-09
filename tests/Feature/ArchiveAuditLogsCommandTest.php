<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ArchiveAuditLogsCommandTest extends TestCase
{
    use RefreshDatabase;

    private string $archiveDir;

    /**
     * @var array<int, string>
     */
    private array $preexistingArchives = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->archiveDir = storage_path('app/private/audit-archives');

        if (File::isDirectory($this->archiveDir)) {
            $this->preexistingArchives = collect(File::files($this->archiveDir))
                ->map(fn (\SplFileInfo $file): string => $file->getPathname())
                ->all();
        }
    }

    protected function tearDown(): void
    {
        if (File::isDirectory($this->archiveDir)) {
            foreach (File::files($this->archiveDir) as $file) {
                if (! in_array($file->getPathname(), $this->preexistingArchives, true)) {
                    File::delete($file->getPathname());
                }
            }
        }

        parent::tearDown();
    }

    public function test_dry_run_reports_eligible_rows_without_writing_or_deleting(): void
    {
        $oldLog = AuditLog::record('auth.login', newValues: ['email' => 'old@bpi.gov.ph']);
        $oldLog->forceFill(['created_at' => now()->subDays(1200)])->save();

        AuditLog::record('auth.login', newValues: ['email' => 'recent@bpi.gov.ph']);

        $this->artisan('bpi:archive-audit-logs', ['--days' => 1095, '--prune' => true, '--dry-run' => true])
            ->expectsOutputToContain('[DRY RUN] Would archive and prune 1 audit log row(s)')
            ->assertExitCode(0);

        $this->assertDatabaseHas('audit_logs', ['id' => $oldLog->id]);
        $createdArchives = array_diff($this->currentArchivePaths(), $this->preexistingArchives);
        $this->assertSame([], array_values($createdArchives));
    }

    public function test_archives_old_rows_with_sha256_and_prunes_only_old_rows(): void
    {
        $oldLog = AuditLog::record('user.updated', newValues: ['name' => 'Old Entry']);
        $oldLog->forceFill(['created_at' => now()->subDays(1200)])->save();

        $recentLog = AuditLog::record('user.updated', newValues: ['name' => 'Recent Entry']);

        $this->artisan('bpi:archive-audit-logs', ['--days' => 1095, '--prune' => true])
            ->expectsOutputToContain('Audit logs archived:')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('audit_logs', ['id' => $oldLog->id]);
        $this->assertDatabaseHas('audit_logs', ['id' => $recentLog->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'system.audit_logs_archived']);

        $newFiles = array_values(array_diff($this->currentArchivePaths(), $this->preexistingArchives));
        $dataFiles = array_values(array_filter(
            $newFiles,
            static fn (string $path): bool => ! str_ends_with($path, '.sha256')
        ));

        $this->assertCount(1, $dataFiles);
        $this->assertFileExists($dataFiles[0].'.sha256');

        $expectedHash = hash_file('sha256', $dataFiles[0]);
        $checksumContent = File::get($dataFiles[0].'.sha256');
        $this->assertStringContainsString((string) $expectedHash, $checksumContent);

        $decodedLines = $this->readJsonlArchive($dataFiles[0]);
        $this->assertCount(1, $decodedLines);
        $this->assertSame($oldLog->id, $decodedLines[0]['id']);
        $this->assertSame('user.updated', $decodedLines[0]['action']);
    }

    public function test_archives_old_rows_without_pruning_when_prune_flag_is_omitted(): void
    {
        $oldLog = AuditLog::record('auth.login', newValues: ['email' => 'keep@bpi.gov.ph']);
        $oldLog->forceFill(['created_at' => now()->subDays(1200)])->save();

        $this->artisan('bpi:archive-audit-logs', ['--days' => 1095])
            ->expectsOutputToContain('pruned 0')
            ->assertExitCode(0);

        $this->assertDatabaseHas('audit_logs', ['id' => $oldLog->id]);

        $archiveLog = AuditLog::where('action', 'system.audit_logs_archived')->latest('id')->firstOrFail();
        $this->assertSame(1, $archiveLog->new_values['archived_rows'] ?? null);
        $this->assertSame(0, $archiveLog->new_values['pruned_rows'] ?? null);

        $newFiles = array_values(array_diff($this->currentArchivePaths(), $this->preexistingArchives));
        $dataFiles = array_values(array_filter(
            $newFiles,
            static fn (string $path): bool => ! str_ends_with($path, '.sha256')
        ));

        $this->assertCount(1, $dataFiles);
        $this->assertFileExists($dataFiles[0].'.sha256');
    }

    /**
     * @return list<string>
     */
    private function currentArchivePaths(): array
    {
        if (! File::isDirectory($this->archiveDir)) {
            return [];
        }

        return collect(File::files($this->archiveDir))
            ->map(fn (\SplFileInfo $file): string => $file->getPathname())
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function readJsonlArchive(string $path): array
    {
        $raw = str_ends_with($path, '.gz')
            ? (string) gzdecode(File::get($path))
            : File::get($path);

        $lines = array_values(array_filter(
            explode("\n", trim($raw)),
            static fn (string $line): bool => $line !== ''
        ));

        return array_map(
            static fn (string $line): array => json_decode($line, true, 512, JSON_THROW_ON_ERROR),
            $lines
        );
    }
}
