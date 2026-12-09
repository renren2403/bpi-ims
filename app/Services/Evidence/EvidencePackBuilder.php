<?php

namespace App\Services\Evidence;

use App\Models\MeansOfVerification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use RuntimeException;
use ZipArchive;

class EvidencePackBuilder
{
    /**
     * Month abbreviations used inside Evidence Pack archive folders.
     *
     * @var array<int, string>
     */
    private const MONTH_SHORT = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'May',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Aug',
        9 => 'Sep',
        10 => 'Oct',
        11 => 'Nov',
        12 => 'Dec',
    ];

    /**
     * Build a structured .zip Evidence Pack containing MOV files and a COA manifest CSV.
     *
     * @param  Collection<int, MeansOfVerification>  $movs
     * @return array{path: string, packed_files: int, missing_files: int, total_records: int}
     */
    public function buildZip(Collection $movs, string $archiveTitle): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension is required to build Evidence Packs.');
        }

        $cacheDir = storage_path('framework/cache');
        File::ensureDirectoryExists($cacheDir);

        $zipPath = $cacheDir.DIRECTORY_SEPARATOR.'bpi_evidence_pack_'.uniqid('', true).'.zip';
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Unable to create temporary Evidence Pack ZIP archive.');
        }

        $storageRoot = realpath(storage_path('app'));
        $usedPaths = [];
        $packedFiles = 0;
        $missingFiles = 0;

        $manifestHandle = fopen('php://temp', 'wb+');
        if ($manifestHandle === false) {
            $zip->close();
            @unlink($zipPath);
            throw new RuntimeException('Unable to allocate temporary manifest stream.');
        }

        // UTF-8 BOM for clean Excel opening
        fwrite($manifestHandle, "\xEF\xBB\xBF");
        fputcsv($manifestHandle, [$archiveTitle]);
        fputcsv($manifestHandle, ['Generated At', now()->format('Y-m-d H:i:s')]);
        fputcsv($manifestHandle, []);
        fputcsv($manifestHandle, [
            'Operating Unit',
            'Year',
            'Month',
            'Fund Source',
            'Report Status',
            'PAP',
            'Indicator',
            'Monthly Target',
            'Monthly Actual',
            'File Name',
            'Archive Path',
            'File Size (Bytes)',
            'Uploaded By',
            'Uploaded At',
            'File Status',
        ]);

        $sortedMovs = $movs->sortBy(function (MeansOfVerification $mov): array {
            $item = $mov->monthlyReportItem;
            $report = $item?->monthlyReport;
            $plan = $item?->bed2Plan;

            return [
                $report?->operatingUnit?->code ?? 'OU',
                (int) ($report?->year ?? 0),
                (int) ($report?->month ?? 0),
                $report?->fundSource?->code ?? 'GAA',
                $plan?->performanceIndicator?->code ?? (string) ($plan?->performance_indicator_id ?? 0),
                (int) $mov->id,
            ];
        })->values();

        foreach ($sortedMovs as $mov) {
            $item = $mov->monthlyReportItem;
            $report = $item?->monthlyReport;
            $plan = $item?->bed2Plan;

            $ouCode = $this->sanitizeSegment($report?->operatingUnit?->code ?? 'OU', 'OU', 24);
            $yearNum = (int) ($report?->year ?? date('Y'));
            $monthNum = max(1, min(12, (int) ($report?->month ?? 1)));
            $monthTag = sprintf('%04d-%02d_%s', $yearNum, $monthNum, self::MONTH_SHORT[$monthNum] ?? 'M');
            $fsCode = $this->sanitizeSegment($report?->fundSource?->code ?? 'GAA', 'GAA', 24);
            $indCodeRaw = $plan?->performanceIndicator?->code ?: ('IND'.($plan?->performance_indicator_id ?? $item?->performance_indicator_id ?? '0'));
            $indRef = $this->sanitizeSegment($indCodeRaw, 'IND', 32);
            $safeFileName = $this->sanitizeFileName((string) ($mov->file_name ?: basename((string) $mov->file_path)));

            $candidatePath = "{$ouCode}/{$monthTag}/{$fsCode}/{$indRef}_{$safeFileName}";
            $archiveEntryPath = $this->deduplicateArchivePath($candidatePath, $usedPaths);

            $rawPath = storage_path('app/'.ltrim((string) $mov->file_path, '/\\'));
            $resolvedSource = realpath($rawPath);
            $isInsideStorage = $storageRoot !== false
                && $resolvedSource !== false
                && str_starts_with(
                    strtolower($resolvedSource),
                    strtolower(rtrim($storageRoot, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)
                )
                && is_file($resolvedSource);

            $fileStatus = 'MISSING_ON_DISK';
            if ($isInsideStorage && $zip->addFile($resolvedSource, $archiveEntryPath)) {
                $fileStatus = 'PACKED';
                $packedFiles++;
            } else {
                $missingFiles++;
            }

            fputcsv($manifestHandle, [
                $report?->operatingUnit ? "{$report->operatingUnit->code} - {$report->operatingUnit->name}" : 'N/A',
                $yearNum,
                sprintf('%02d (%s)', $monthNum, self::MONTH_SHORT[$monthNum] ?? ''),
                $report?->fundSource?->code ?? 'GAA',
                $report?->status ?? 'draft',
                $plan?->pap?->code ?? ($plan?->pap?->name ?? 'N/A'),
                $plan?->performanceIndicator?->name ?? ('Indicator #'.($item?->performance_indicator_id ?? '')),
                $item ? number_format((float) $item->target, 2, '.', '') : '0.00',
                $item ? number_format((float) $item->actual, 2, '.', '') : '0.00',
                (string) $mov->file_name,
                $fileStatus === 'PACKED' ? $archiveEntryPath : '',
                (int) ($mov->file_size ?? 0),
                $mov->uploadedBy?->name ?? 'System',
                $mov->created_at?->format('Y-m-d H:i:s') ?? '',
                $fileStatus,
            ]);
        }

        rewind($manifestHandle);
        $manifestCsv = stream_get_contents($manifestHandle);
        fclose($manifestHandle);

        if ($manifestCsv !== false) {
            $zip->addFromString('00_EVIDENCE_MANIFEST.csv', $manifestCsv);
        }

        $zip->close();

        return [
            'path' => $zipPath,
            'packed_files' => $packedFiles,
            'missing_files' => $missingFiles,
            'total_records' => $sortedMovs->count(),
        ];
    }

    private function sanitizeSegment(string $value, string $fallback, int $maxLength): string
    {
        $clean = preg_replace('/[^A-Za-z0-9._-]+/', '_', trim($value)) ?? '';
        $clean = trim(str_replace('..', '_', $clean), '._-');
        if ($clean === '') {
            return $fallback;
        }

        return substr($clean, 0, $maxLength);
    }

    private function sanitizeFileName(string $fileName): string
    {
        $base = basename(str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $fileName));
        $clean = preg_replace('/[\x00-\x1F\x7F<>:"\/\\\\|?*]+/', '_', $base) ?? '';
        $clean = trim(str_replace('..', '_', $clean), ' .');
        if ($clean === '') {
            return 'mov_file.bin';
        }

        return substr($clean, 0, 120);
    }

    /**
     * @param  array<string, bool>  $usedPaths
     */
    private function deduplicateArchivePath(string $candidate, array &$usedPaths): string
    {
        $key = strtolower($candidate);
        if (! isset($usedPaths[$key])) {
            $usedPaths[$key] = true;

            return $candidate;
        }

        $info = pathinfo($candidate);
        $dir = ($info['dirname'] ?? '.') !== '.' ? $info['dirname'].'/' : '';
        $name = $info['filename'] ?? 'file';
        $ext = isset($info['extension']) && $info['extension'] !== '' ? '.'.$info['extension'] : '';

        $counter = 2;
        while (true) {
            $next = "{$dir}{$name}_{$counter}{$ext}";
            $nextKey = strtolower($next);
            if (! isset($usedPaths[$nextKey])) {
                $usedPaths[$nextKey] = true;

                return $next;
            }
            $counter++;
        }
    }
}
