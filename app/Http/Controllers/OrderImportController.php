<?php

namespace App\Http\Controllers;

use App\DataTransferObjects\OrderImportReport;
use App\Enums\OrderImportStatus;
use App\Http\Requests\OrderImportRequest;
use App\Models\OrderImport;
use App\Services\OrderLoadDataImporter;
use App\Services\OrderImporter;
use App\Support\CsvRowCounter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Throwable;

class OrderImportController extends Controller
{
    public function __construct(
        private readonly OrderLoadDataImporter $loadDataImporter,
        private readonly OrderImporter $chunkImporter,
        private readonly CsvRowCounter $rowCounter,
    ) {
    }

    /**
     * Handle a CSV upload and run the import directly with LOAD DATA INFILE.
     */
    public function import(OrderImportRequest $request): JsonResponse
    {
        $file = $request->file('file');
        $filename = uniqid('orders_', true) . '.csv';

        $disk = Storage::disk(config('filesystems.default'));
        $disk->makeDirectory('imports');
        $file->move($disk->path('imports'), $filename);
        $path = 'imports/' . $filename;
        $absolutePath = $disk->path($path);

        $orderImport = OrderImport::query()->create([
            'original_name' => $file->getClientOriginalName() ?? basename($path),
            'stored_path' => $path,
            'chunk_size' => 0,
            'strategy' => 'load_data_infile',
            'status' => OrderImportStatus::Processing,
            'started_at' => now(),
            'finished_at' => null,
            'failed_at' => null,
        ]);
        $totalRows = $this->rowCounter->count($absolutePath);

        $orderImport->forceFill([
            'total_rows' => $totalRows,
            'processed_rows' => 0,
            'inserted_rows' => 0,
            'duplicate_rows' => 0,
            'failed_rows' => 0,
            'total_chunks' => 0,
            'completed_chunks' => 0,
        ])->save();

        $result = null;
        $strategy = 'load_data_infile';
        $samples = [
            'duplicate_samples' => [],
            'failed_samples' => [],
        ];
        $hasDetailedReport = false;

        try {
            $result = $this->loadDataImporter->import($absolutePath, $totalRows);
        } catch (Throwable $exception) {
            report($exception);
            $strategy = 'php_chunk_fallback';
            $orderImport->forceFill([
                'strategy' => $strategy,
                'chunk_size' => OrderImporter::DEFAULT_CHUNK_SIZE,
                'total_chunks' => $this->calculateTotalChunks($totalRows, OrderImporter::DEFAULT_CHUNK_SIZE),
                'completed_chunks' => 0,
            ])->save();

            try {
                $report = $this->chunkImporter->import(
                    $absolutePath,
                    OrderImporter::DEFAULT_CHUNK_SIZE,
                    function (OrderImportReport $report) use ($orderImport, $totalRows): void {
                        $this->updateOrderImportProgress($orderImport, $report, $totalRows);
                    }
                );
                $reportArray = $report->toArray();
                $result = $this->summarizeFallbackReport($reportArray);
                $samples = $this->extractReportSamples($reportArray);
                $hasDetailedReport = true;
            } catch (Throwable $innerException) {
                report($innerException);
                $orderImport->markAsFailed('Unable to import the file. ' . $innerException->getMessage());

                return response()->json([
                    'message' => 'Unable to import the file, even after trying a local fallback importer.',
                ], 422);
            }
        } finally {
            if (is_file($absolutePath)) {
                unlink($absolutePath);
            }
        }

        $totalChunks = $strategy === 'php_chunk_fallback'
            ? ($orderImport->total_chunks ?: $this->calculateTotalChunks(
                (int) ($orderImport->total_rows ?? 0),
                max(1, (int) ($orderImport->chunk_size ?: OrderImporter::DEFAULT_CHUNK_SIZE))
            ))
            : ($result['processed_rows'] > 0 ? 1 : 0);

        $orderImport->forceFill([
            'status' => OrderImportStatus::Completed,
            'total_rows' => $result['total_rows'],
            'processed_rows' => $result['processed_rows'],
            'inserted_rows' => $result['inserted_rows'],
            'duplicate_rows' => $result['duplicate_rows'],
            'failed_rows' => $result['failed_rows'],
            'strategy' => $strategy,
            'total_chunks' => $totalChunks,
            'completed_chunks' => $totalChunks,
            'chunk_size' => $strategy === 'load_data_infile'
                ? max(1, $result['processed_rows'])
                : max(1, (int) ($orderImport->chunk_size ?: OrderImporter::DEFAULT_CHUNK_SIZE)),
            'finished_at' => now(),
            'failed_at' => null,
            'duplicate_samples' => $hasDetailedReport ? $samples['duplicate_samples'] : null,
            'failed_samples' => $hasDetailedReport ? $samples['failed_samples'] : null,
            'message' => $strategy === 'php_chunk_fallback'
                ? 'LOAD DATA INFILE was unavailable; PHP fallback importer used.'
                : null,
        ])->save();

        return response()->json([
            'import_id' => (string) $orderImport->id,
            'status' => $orderImport->status?->value,
            'status_url' => route('orders.import.status', $orderImport),
            'original_name' => $orderImport->original_name,
            'strategy' => $strategy,
            'message' => $strategy === 'php_chunk_fallback'
                ? 'LOAD DATA INFILE is disabled on this database, so a slower PHP fallback importer was used.'
                : null,
            'summary' => [
                'total_rows' => $orderImport->total_rows,
                'processed_rows' => $orderImport->processed_rows,
                'inserted_rows' => $orderImport->inserted_rows,
                'duplicate_rows' => $orderImport->duplicate_rows,
                'failed_rows' => $orderImport->failed_rows,
            ],
            'timestamps' => [
                'started_at' => $orderImport->started_at?->toISOString(),
                'finished_at' => $orderImport->finished_at?->toISOString(),
                'failed_at' => $orderImport->failed_at?->toISOString(),
            ],
            'report' => $this->buildReportResponse($strategy, $hasDetailedReport ? $samples : null),
        ], 201);
    }

    /**
     * Return the current status for the provided import.
     */
    public function show(OrderImport $orderImport): JsonResponse
    {
        return response()->json($orderImport->toStatusArray());
    }

    /**
     * Fetch the most recent import to resume progress after a page refresh.
     */
    public function latest(): JsonResponse
    {
        $import = OrderImport::query()->latest()->first();

        if (!$import) {
            return response()->json(null, 204);
        }

        return response()->json($import->toStatusArray());
    }

    /**
     * Display a dedicated page for duplicate entries captured during an import.
     */
    public function duplicates(OrderImport $orderImport): View
    {
        return view('orders.duplicates', [
            'orderImport' => $orderImport,
            'hasDetailedReport' => $orderImport->strategy === 'php_chunk_fallback',
        ]);
    }

    /**
     * Provide a paginated payload of duplicate samples for DataTables.
     */
    public function duplicatesData(Request $request, OrderImport $orderImport): JsonResponse
    {
        $samples = $this->normalizeDuplicateSamples($orderImport);
        $recordsTotal = count($samples);

        $filteredSamples = $this->filterDuplicateSamples(
            $samples,
            (string) $request->input('search.value', '')
        );

        $recordsFiltered = count($filteredSamples);

        if ($recordsFiltered > 1) {
            $orderConfig = $this->resolveDuplicateSort($request);
            usort($filteredSamples, function (array $left, array $right) use ($orderConfig): int {
                $column = $orderConfig['column'];
                $valueLeft = (string) ($left[$column] ?? '');
                $valueRight = (string) ($right[$column] ?? '');
                $comparison = strnatcasecmp($valueLeft, $valueRight);

                return $orderConfig['direction'] === 'desc' ? -$comparison : $comparison;
            });
        }

        $start = max(0, (int) $request->input('start', 0));
        $length = (int) $request->input('length', 25);

        if ($length === -1) {
            $length = $recordsFiltered;
        } elseif ($length < 1) {
            $length = 25;
        }

        $data = array_slice($filteredSamples, $start, $length);

        return response()->json([
            'draw' => (int) $request->input('draw', 0),
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => array_map(static function (array $sample): array {
                return [
                    'order_id' => $sample['order_id'],
                    'reason' => $sample['reason'],
                    'row_preview' => $sample['row_preview'],
                    'row' => $sample['row'],
                ];
            }, $data),
        ]);
    }

    private function updateOrderImportProgress(OrderImport $orderImport, OrderImportReport $report, int $totalRows): void
    {
        $chunkSize = max(1, $report->chunkSize);
        $processed = $report->getProcessedCount();
        $totalChunks = $this->calculateTotalChunks($totalRows, $chunkSize);

        $orderImport->forceFill([
            'chunk_size' => $chunkSize,
            'total_rows' => $totalRows,
            'processed_rows' => $processed,
            'inserted_rows' => $report->getInsertedCount(),
            'duplicate_rows' => $report->getDuplicateCount(),
            'failed_rows' => $report->getFailedCount(),
            'total_chunks' => $totalChunks,
            'completed_chunks' => $totalChunks > 0
                ? min($totalChunks, (int) ceil($processed / $chunkSize))
                : 0,
            'status' => OrderImportStatus::Processing,
        ])->save();
    }

    private function calculateTotalChunks(int $totalRows, int $chunkSize): int
    {
        if ($chunkSize <= 0 || $totalRows <= 0) {
            return 0;
        }

        return (int) ceil($totalRows / $chunkSize);
    }

    /**
     * @param array<string, mixed> $report
     * @return array<string, int|float>
     */
    private function summarizeFallbackReport(array $report): array
    {
        $inserted = (int) ($report['inserted'] ?? 0);
        $duplicates = (int) ($report['duplicates'] ?? 0);
        $failed = (int) ($report['failed'] ?? 0);
        $total = max(0, $inserted + $duplicates + $failed);

        return [
            'total_rows' => $total,
            'processed_rows' => $total,
            'inserted_rows' => $inserted,
            'duplicate_rows' => $duplicates,
            'failed_rows' => $failed,
            'duration_seconds' => (float) ($report['duration_seconds'] ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $report
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function extractReportSamples(array $report): array
    {
        return [
            'duplicate_samples' => $report['duplicate_samples'] ?? [],
            'failed_samples' => $report['failed_samples'] ?? [],
        ];
    }

    /**
     * @param array<string, array<int, array<string, mixed>>>|null $samples
     * @return array<string, mixed>
     */
    private function buildReportResponse(string $strategy, ?array $samples): array
    {
        $usesFallback = $strategy === 'php_chunk_fallback';

        return [
            'available' => $usesFallback,
            'strategy' => $strategy,
            'duplicates' => $usesFallback ? ($samples['duplicate_samples'] ?? []) : [],
            'failed' => $usesFallback ? ($samples['failed_samples'] ?? []) : [],
            'message' => $usesFallback
                ? null
                : 'Detailed duplicate/failed samples are only available when the PHP fallback importer is used.',
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function normalizeDuplicateSamples(OrderImport $orderImport): array
    {
        $samples = $orderImport->duplicate_samples;

        if (!is_array($samples)) {
            return [];
        }

        return array_values(array_map(function ($sample): array {
            $row = is_array($sample['row'] ?? null) ? $sample['row'] : [];

            return [
                'order_id' => (string) ($sample['order_id'] ?? 'N/A'),
                'reason' => (string) ($sample['reason'] ?? 'Duplicate order ID'),
                'row' => $row,
                'row_preview' => $this->buildRowPreview($row),
            ];
        }, $samples));
    }

    /**
     * @param array<int, array<string, mixed>> $samples
     * @return array<int, array<string, mixed>>
     */
    private function filterDuplicateSamples(array $samples, string $search): array
    {
        $query = trim($search);

        if ($query === '') {
            return $samples;
        }

        $needle = mb_strtolower($query);

        return array_values(array_filter($samples, static function (array $sample) use ($needle): bool {
            $rowJson = json_encode(
                $sample['row'] ?? [],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            ) ?: '';

            $haystack = mb_strtolower(
                ($sample['order_id'] ?? '')
                . ' '
                . ($sample['reason'] ?? '')
                . ' '
                . ($sample['row_preview'] ?? '')
                . ' '
                . $rowJson
            );

            return str_contains($haystack, $needle);
        }));
    }

    /**
     * @return array{column: string, direction: string}
     */
    private function resolveDuplicateSort(Request $request): array
    {
        $columns = [
            0 => 'order_id',
            1 => 'reason',
            2 => 'row_preview',
        ];

        $index = (int) $request->input('order.0.column', 0);
        $column = $columns[$index] ?? 'order_id';
        $direction = strtolower((string) $request->input('order.0.dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        return [
            'column' => $column,
            'direction' => $direction,
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private function buildRowPreview(array $row): string
    {
        if (empty($row)) {
            return 'No row snapshot available.';
        }

        $segments = [];
        $count = 0;

        foreach ($row as $key => $value) {
            $segments[] = sprintf('%s: %s', $key, $this->stringifyValue($value));
            $count++;

            if ($count >= 5) {
                break;
            }
        }

        $preview = implode(', ', $segments);

        if (count($row) > 5) {
            $preview .= ' …';
        }

        return $preview;
    }

    private function stringifyValue(mixed $value): string
    {
        if (is_scalar($value) || $value === null) {
            return (string) ($value ?? 'N/A');
        }

        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: 'N/A';
    }
}
