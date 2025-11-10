<?php

namespace App\DataTransferObjects;

class OrderImportReport
{
    public const SAMPLE_LIMIT = 100;

    public readonly string $path;
    public readonly int $chunkSize;

    private int $inserted = 0;
    private int $duplicates = 0;
    private int $failed = 0;

    /** @var array<int, array<string, mixed>> */
    private array $duplicateSamples = [];

    /** @var array<int, array<string, mixed>> */
    private array $failedSamples = [];

    private float $startedAt;
    private float $finishedAt = 0.0;

    public function __construct(string $path, int $chunkSize)
    {
        $this->path = $path;
        $this->chunkSize = $chunkSize;
        $this->startedAt = microtime(true);
    }

    public function finish(): void
    {
        $this->finishedAt = microtime(true);
    }

    public function incrementInserted(int $count): void
    {
        $this->inserted += $count;
    }

    public function addDuplicate(int|string $orderId, array $row, string $reason = 'Duplicate order ID'): void
    {
        $this->duplicates++;
        $this->pushSample($this->duplicateSamples, [
            'order_id' => $orderId,
            'reason' => $reason,
            'row' => $row,
        ]);
    }

    public function addFailure(array $row, string $reason): void
    {
        $this->failed++;
        $this->pushSample($this->failedSamples, [
            'reason' => $reason,
            'row' => $row,
        ]);
    }

    /**
     * Convert the report to an array, ready for JSON responses.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'file' => $this->path,
            'chunk_size' => $this->chunkSize,
            'inserted' => $this->inserted,
            'duplicates' => $this->duplicates,
            'failed' => $this->failed,
            'duplicate_samples' => $this->duplicateSamples,
            'failed_samples' => $this->failedSamples,
            'duration_seconds' => round($this->duration(), 2),
        ];
    }

    public function getInsertedCount(): int
    {
        return $this->inserted;
    }

    public function getDuplicateCount(): int
    {
        return $this->duplicates;
    }

    public function getFailedCount(): int
    {
        return $this->failed;
    }

    public function getProcessedCount(): int
    {
        return $this->inserted + $this->duplicates + $this->failed;
    }

    private function duration(): float
    {
        $end = $this->finishedAt > 0 ? $this->finishedAt : microtime(true);

        return $end - $this->startedAt;
    }

    /**
     * @param array<int, array<string, mixed>> $bucket
     * @param array<string, mixed> $payload
     */
    private function pushSample(array &$bucket, array $payload): void
    {
        if (count($bucket) < self::SAMPLE_LIMIT) {
            $bucket[] = $payload;
        }
    }
}
