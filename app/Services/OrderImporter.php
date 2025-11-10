<?php

namespace App\Services;

use App\DataTransferObjects\OrderImportReport;
use App\Models\Order;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\LazyCollection;
use RuntimeException;

class OrderImporter
{
    public const DEFAULT_CHUNK_SIZE = 1000;
    private const PROGRESS_DIVISOR = 4;

    /**
     * Import the CSV at the given path.
     */
    public function import(string $path, int $chunkSize = self::DEFAULT_CHUNK_SIZE, ?callable $progressCallback = null): OrderImportReport
    {
        if (!is_readable($path)) {
            throw new RuntimeException("CSV file not readable at {$path}");
        }

        return $this->importRows($this->readCsv($path), $chunkSize, $path, $progressCallback);
    }

    /**
     * Process any iterable sequence of rows as an import batch.
     *
     * @param iterable<int, array<string, mixed>> $rowContexts
     */
    public function importRows(iterable $rowContexts, int $chunkSize, string $path, ?callable $progressCallback = null): OrderImportReport
    {
        $chunkSize = $this->normalizeChunkSize($chunkSize);
        $progressStep = max(1, (int) floor($chunkSize / self::PROGRESS_DIVISOR));

        $report = new OrderImportReport($path, $chunkSize);
        $batch = [];
        $lastReportedProgress = 0;

        $reportProgress = function (bool $force = false) use (&$lastReportedProgress, $progressStep, $progressCallback, $report): void {
            if (!$progressCallback) {
                return;
            }

            $processed = $report->getProcessedCount();

            if (!$force && ($processed - $lastReportedProgress) < $progressStep) {
                return;
            }

            $lastReportedProgress = $processed;
            $progressCallback($report);
        };

        foreach ($rowContexts as $rowContext) {
            if (isset($rowContext['error'])) {
                $report->addFailure($rowContext['row'], $rowContext['error']);
                $reportProgress();
                continue;
            }

            $transformed = $this->transformRow($rowContext['row']);

            if ($transformed['ok'] === false) {
                $report->addFailure($rowContext['row'], $transformed['error']);
                $reportProgress();
                continue;
            }

            $batch[] = [
                'data' => $transformed['data'],
                'source' => $rowContext['row'],
            ];

            if (count($batch) >= $chunkSize) {
                $this->persistBatch($batch, $report);
                $reportProgress(true);
                $batch = [];
            }
        }

        if (!empty($batch)) {
            $this->persistBatch($batch, $report);
            $reportProgress(true);
        }

        $report->finish();
        $reportProgress(true);

        return $report;
    }

    /**
     * @param array<int, array<string, mixed>> $batch
     */
    private function persistBatch(array $batch, OrderImportReport $report): void
    {
        if (empty($batch)) {
            return;
        }

        $orderIds = array_map(static fn ($record) => $record['data']['order_id'], $batch);
        $existing = Order::query()
            ->whereIn('order_id', $orderIds)
            ->pluck('order_id')
            ->all();

        $existingLookup = array_flip($existing);
        $seenInBatch = [];
        $insertPayload = [];
        $sourceLookup = [];

        foreach ($batch as $record) {
            $orderId = $record['data']['order_id'];
            $sourceLookup[$orderId][] = $record['source'];

            if (isset($seenInBatch[$orderId])) {
                $report->addDuplicate($orderId, $record['source'], 'Duplicate inside batch');
                continue;
            }

            $seenInBatch[$orderId] = true;

            if (isset($existingLookup[$orderId])) {
                $report->addDuplicate($orderId, $record['source']);
                continue;
            }

            $payload = $record['data'];
            $payload['created_at'] = now();
            $payload['updated_at'] = $payload['created_at'];

            $insertPayload[] = $payload;
        }

        if (empty($insertPayload)) {
            return;
        }

        try {
            Order::query()->insert($insertPayload);
            $report->incrementInserted(count($insertPayload));
        } catch (QueryException $exception) {
            // Fallback to per-row inserts to capture individual failures.
            foreach ($insertPayload as $payload) {
                try {
                    Order::query()->insert([$payload]);
                    $report->incrementInserted(1);
                } catch (QueryException $innerException) {
                    $orderId = $payload['order_id'];
                    $source = Arr::first($sourceLookup[$orderId] ?? [[]], fn ($entry) => true, []);
                    $report->addFailure($source, $innerException->getMessage());
                }
            }
        }
    }

    /**
     * @return LazyCollection<int, array<string, mixed>>
     */
    private function readCsv(string $path): LazyCollection
    {
        return LazyCollection::make(function () use ($path) {
            $handle = fopen($path, 'rb');

            if ($handle === false) {
                throw new RuntimeException("Unable to open CSV file at {$path}");
            }

            $headers = null;
            $rowNumber = 0;

            while (($row = fgetcsv($handle)) !== false) {
                $rowNumber++;
                $row = array_map(static fn ($value) => is_string($value) ? trim($value) : $value, $row);

                if ($headers === null) {
                    if (isset($row[0])) {
                        $row[0] = ltrim((string) $row[0], "\xEF\xBB\xBF");
                    }
                    $headers = $row;
                    continue;
                }

                if ($this->isRowEmpty($row)) {
                    continue;
                }

                if (count($row) !== count($headers)) {
                    yield [
                        'row_number' => $rowNumber,
                        'row' => $row,
                        'error' => 'Column count mismatch',
                    ];
                    continue;
                }

                $assoc = array_combine($headers, $row);

                if ($assoc === false) {
                    yield [
                        'row_number' => $rowNumber,
                        'row' => $row,
                        'error' => 'Unable to combine header and row values',
                    ];
                    continue;
                }

                yield [
                    'row_number' => $rowNumber,
                    'row' => $assoc,
                ];
            }

            fclose($handle);
        });
    }

    /**
     * @param array<string, string|null> $row
     * @return array{ok: bool, data?: array<string, mixed>, error?: string}
     */
    private function transformRow(array $row): array
    {
        $region = $this->normalizeString($row['Region'] ?? null);
        $country = $this->normalizeString($row['Country'] ?? null);
        $itemType = $this->normalizeString($row['Item Type'] ?? null);
        $salesChannel = $this->normalizeString($row['Sales Channel'] ?? null);
        $orderPriority = $this->normalizeString($row['Order Priority'] ?? null);
        $orderId = $this->parseInteger($row['Order ID'] ?? null);
        $unitsSold = $this->parseInteger($row['Units Sold'] ?? null);
        $unitPrice = $this->parseDecimal($row['Unit Price'] ?? null);
        $unitCost = $this->parseDecimal($row['Unit Cost'] ?? null);
        $totalRevenue = $this->parseDecimal($row['Total Revenue'] ?? null);
        $totalCost = $this->parseDecimal($row['Total Cost'] ?? null);
        $totalProfit = $this->parseDecimal($row['Total Profit'] ?? null);
        $orderDate = $this->parseDate($row['Order Date'] ?? null);
        $shipDate = $this->parseDate($row['Ship Date'] ?? null);

        if ($region === null || $country === null || $itemType === null || $salesChannel === null) {
            return ['ok' => false, 'error' => 'Missing basic order metadata'];
        }

        if ($orderPriority === null || strlen($orderPriority) !== 1) {
            return ['ok' => false, 'error' => 'Invalid order priority'];
        }

        if ($orderId === null || $orderId <= 0) {
            return ['ok' => false, 'error' => 'Invalid order ID'];
        }

        if ($unitsSold === null || $unitsSold < 0) {
            return ['ok' => false, 'error' => 'Invalid units sold'];
        }

        if ($unitPrice === null || $unitCost === null || $totalRevenue === null || $totalCost === null || $totalProfit === null) {
            return ['ok' => false, 'error' => 'Invalid monetary values'];
        }

        return [
            'ok' => true,
            'data' => [
                'region' => $region,
                'country' => $country,
                'item_type' => $itemType,
                'sales_channel' => $salesChannel,
                'order_priority' => strtoupper($orderPriority),
                'order_id' => $orderId,
                'order_date' => $orderDate,
                'ship_date' => $shipDate,
                'units_sold' => $unitsSold,
                'unit_price' => $unitPrice,
                'unit_cost' => $unitCost,
                'total_revenue' => $totalRevenue,
                'total_cost' => $totalCost,
                'total_profit' => $totalProfit,
            ],
        ];
    }

    private function normalizeString(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function parseInteger(?string $value): ?int
    {
        if ($value === null) {
            return null;
        }

        $normalized = str_replace([',', ' '], '', $value);

        return is_numeric($normalized) ? (int) $normalized : null;
    }

    private function parseDecimal(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = str_replace([',', ' '], '', $value);

        if (!is_numeric($normalized)) {
            return null;
        }

        return number_format((float) $normalized, 2, '.', '');
    }

    private function parseDate(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $candidate = trim($value);

        if ($candidate === '') {
            return null;
        }

        $formats = ['n/j/Y', 'm/d/Y', 'n-j-Y', 'm-d-Y', 'Y-m-d', 'Y/m/d'];

        foreach ($formats as $format) {
            try {
                return Carbon::createFromFormat($format, $candidate)->toDateString();
            } catch (\Throwable) {
                continue;
            }
        }

        if (($timestamp = strtotime($candidate)) !== false) {
            return date('Y-m-d', $timestamp);
        }

        return null;
    }

    private function normalizeChunkSize(int $chunkSize): int
    {
        return max(100, min($chunkSize, 10000));
    }

    /**
     * @param array<int, string|null> $row
     */
    private function isRowEmpty(array $row): bool
    {
        foreach ($row as $value) {
            if ($value !== null && trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }
}
