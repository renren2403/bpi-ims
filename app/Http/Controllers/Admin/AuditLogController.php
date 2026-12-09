<?php
#AuditLogController.php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Spreadsheet\XlsxWorkbook;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController extends Controller
{
    private const EXPORT_LIMIT = 5000;

    public function index(Request $request): View
    {
        $this->authorizeAccess();

        $logs = $this->buildFilteredQuery($request)->paginate(25)->withQueryString();

        $distinctActions = AuditLog::select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action');

        $distinctResourceTypes = AuditLog::whereNotNull('auditable_type')
            ->select('auditable_type')
            ->distinct()
            ->pluck('auditable_type')
            ->map(fn (string $type): string => class_basename($type))
            ->unique()
            ->sort()
            ->values();

        $users = User::select('id', 'name', 'email')
            ->orderBy('name')
            ->get();

        $metrics = [
            'total' => AuditLog::count(),
            'today' => AuditLog::whereDate('created_at', today())->count(),
            'logins' => AuditLog::where('action', 'auth.login')->whereDate('created_at', today())->count(),
            'failed_logins' => AuditLog::where('action', 'auth.login_failed')->whereDate('created_at', today())->count(),
        ];

        return view('admin.audit-logs.index', compact(
            'logs',
            'distinctActions',
            'distinctResourceTypes',
            'users',
            'metrics'
        ));
    }

    /**
     * Stream filtered audit trail records as a UTF-8 CSV file for COA / compliance inspection.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $this->authorizeAccess();

        $logs = $this->buildFilteredQuery($request)->limit(self::EXPORT_LIMIT)->get();
        $filename = 'BPI_IPMS_Audit_Logs_'.now()->format('Ymd_His').'.csv';

        return response()->streamDownload(function () use ($logs): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'ID',
                'Timestamp',
                'Actor',
                'Actor Email',
                'Operating Unit',
                'Action',
                'Resource Type',
                'Resource ID',
                'Before (Old Values)',
                'After (New Values)',
                'IP Address',
                'User Agent',
            ]);

            foreach ($logs as $log) {
                $oldJson = ! empty($log->old_values) ? json_encode($log->old_values, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '';
                $newJson = ! empty($log->new_values) ? json_encode($log->new_values, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '';

                fputcsv($out, [
                    $log->id,
                    $log->created_at?->format('Y-m-d H:i:s') ?? '',
                    $log->user?->name ?? 'System / Anonymous',
                    $log->user?->email ?? '',
                    $log->user?->operatingUnit?->code ?? ($log->user ? 'PMO' : '—'),
                    $log->action,
                    $log->resourceLabel(),
                    $log->auditable_id ?? '',
                    $oldJson !== false ? $oldJson : '',
                    $newJson !== false ? $newJson : '',
                    $log->ip_address ?? '',
                    $log->user_agent ?? '',
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ]);
    }

    /**
     * Stream filtered audit trail records as a styled Excel (.xlsx) workbook.
     */
    public function exportXlsx(Request $request): StreamedResponse
    {
        $this->authorizeAccess();

        $logs = $this->buildFilteredQuery($request)->limit(self::EXPORT_LIMIT)->get();

        $workbook = new XlsxWorkbook;
        $sheet = $workbook->addSheet('Audit Trail');
        $totalCols = 11;

        $sheet->setColumnWidths([
            1 => 8,
            2 => 20,
            3 => 22,
            4 => 14,
            5 => 26,
            6 => 18,
            7 => 12,
            8 => 36,
            9 => 36,
            10 => 15,
            11 => 30,
        ]);

        $sheet->fillBannerRow(1, $totalCols, 'BUREAU OF PLANT INDUSTRY — IMMUTABLE AUDIT & SECURITY TRAIL', XlsxWorkbook::STYLE_TITLE, 25);
        $sheet->fillBannerRow(
            2,
            $totalCols,
            'Generated: '.now()->format('M d, Y g:i A').' • Exported Rows: '.$logs->count().' (max '.self::EXPORT_LIMIT.')',
            XlsxWorkbook::STYLE_SUBTITLE,
            20
        );
        $sheet->setRowHeight(3, 8);

        $headers = [
            'ID',
            'Timestamp',
            'Actor',
            'Unit',
            'Action Event',
            'Resource Type',
            'Record ID',
            'Before (Old Values)',
            'After (New Values)',
            'IP Address',
            'User Agent',
        ];
        foreach ($headers as $idx => $heading) {
            $sheet->setText($idx + 1, 4, $heading, XlsxWorkbook::STYLE_HEADER_DARK);
        }
        $sheet->setRowHeight(4, 22);
        $sheet->freezeRows(4);

        $row = 5;
        foreach ($logs as $log) {
            $oldSummary = $this->summarizeDiffColumn($log, 'before');
            $newSummary = $this->summarizeDiffColumn($log, 'after');

            $sheet->setNumber(1, $row, (int) $log->id, XlsxWorkbook::STYLE_DATA_INT);
            $sheet->setText(2, $row, $log->created_at?->format('Y-m-d H:i:s') ?? '', XlsxWorkbook::STYLE_DATA_CENTER);
            $sheet->setText(3, $row, $log->user?->name ?? 'System / Anonymous', XlsxWorkbook::STYLE_DATA_TEXT_BOLD);
            $sheet->setText(4, $row, $log->user?->operatingUnit?->code ?? ($log->user ? 'PMO' : '—'), XlsxWorkbook::STYLE_DATA_CENTER);
            $sheet->setText(5, $row, $log->action, XlsxWorkbook::STYLE_DATA_TEXT);
            $sheet->setText(6, $row, $log->resourceLabel(), XlsxWorkbook::STYLE_DATA_CENTER);
            $sheet->setText(7, $row, $log->auditable_id !== null ? '#'.$log->auditable_id : '—', XlsxWorkbook::STYLE_DATA_CENTER);
            $sheet->setText(8, $row, $oldSummary, XlsxWorkbook::STYLE_DATA_TEXT);
            $sheet->setText(9, $row, $newSummary, XlsxWorkbook::STYLE_DATA_TEXT);
            $sheet->setText(10, $row, (string) ($log->ip_address ?? ''), XlsxWorkbook::STYLE_DATA_CENTER);
            $sheet->setText(11, $row, (string) ($log->user_agent ?? ''), XlsxWorkbook::STYLE_DATA_TEXT);
            $sheet->setRowHeight($row, 22);
            $row++;
        }

        $binary = $workbook->toBinary();
        $filename = 'BPI_IPMS_Audit_Logs_'.now()->format('Ymd_His').'.xlsx';

        return response()->streamDownload(static function () use ($binary): void {
            echo $binary;
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ]);
    }

    /**
     * @return Builder<AuditLog>
     */
    private function buildFilteredQuery(Request $request): Builder
    {
        $query = AuditLog::with(['user.operatingUnit'])
            ->latest('created_at')
            ->latest('id');

        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('action', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%")
                    ->orWhere('auditable_type', 'like', "%{$search}%")
                    ->orWhere('auditable_id', 'like', "%{$search}%")
                    ->orWhereHas('user', function (Builder $uq) use ($search): void {
                        $uq->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        if ($action = trim((string) $request->input('action', ''))) {
            $query->where('action', $action);
        }

        if ($resourceType = trim((string) $request->input('resource_type', ''))) {
            if (strtolower($resourceType) === 'system') {
                $query->whereNull('auditable_type');
            } else {
                $matchedTypes = AuditLog::whereNotNull('auditable_type')
                    ->select('auditable_type')
                    ->distinct()
                    ->pluck('auditable_type')
                    ->filter(fn (string $type): bool => strcasecmp($type, $resourceType) === 0 || strcasecmp(class_basename($type), $resourceType) === 0)
                    ->values()
                    ->all();

                if (empty($matchedTypes)) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->whereIn('auditable_type', $matchedTypes);
                }
            }
        }

        if ($userId = trim((string) $request->input('user_id', ''))) {
            if ($userId === 'anonymous') {
                $query->whereNull('user_id');
            } else {
                $query->where('user_id', (int) $userId);
            }
        }

        if ($dateFrom = trim((string) $request->input('date_from', ''))) {
            $query->whereDate('created_at', '>=', $dateFrom);
        }

        if ($dateTo = trim((string) $request->input('date_to', ''))) {
            $query->whereDate('created_at', '<=', $dateTo);
        }

        return $query;
    }

    private function summarizeDiffColumn(AuditLog $log, string $side): string
    {
        $lines = [];
        foreach ($log->fieldDiffs() as $diff) {
            $val = $diff[$side] ?? null;
            if ($val === null) {
                continue;
            }
            $lines[] = "{$diff['field']}: {$val}";
        }

        return implode('; ', $lines);
    }

    private function authorizeAccess(): void
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user || (! $user->can('audit_logs.view') && ! $user->hasAnyRole(['superadmin', 'admin', 'evaluator']))) {
            abort(403, 'Unauthorized access to Audit Logs.');
        }
    }
}
