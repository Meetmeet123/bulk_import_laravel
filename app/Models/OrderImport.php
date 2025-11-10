<?php

namespace App\Models;

use App\Enums\OrderImportStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class OrderImport extends Model
{
    use HasFactory;

    /**
     * @var array<int, string>
     */
    protected $fillable = [
        'original_name',
        'stored_path',
        'chunk_size',
        'strategy',
        'total_rows',
        'processed_rows',
        'inserted_rows',
        'duplicate_rows',
        'failed_rows',
        'duplicate_samples',
        'failed_samples',
        'total_chunks',
        'completed_chunks',
        'status',
        'message',
        'started_at',
        'finished_at',
        'failed_at',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'status' => OrderImportStatus::class,
        'strategy' => 'string',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'failed_at' => 'datetime',
        'duplicate_samples' => 'array',
        'failed_samples' => 'array',
    ];

    /**
     * @var array<int, string>
     */
    protected $appends = [
        'percentage',
        'is_terminal',
    ];

    public function getPercentageAttribute(): float
    {
        if (empty($this->total_rows) || $this->total_rows <= 0) {
            return 0.0;
        }

        return round(min(1, $this->processed_rows / $this->total_rows), 4);
    }

    public function getIsTerminalAttribute(): bool
    {
        return $this->status?->isTerminal() ?? false;
    }

    public function markAsFailed(string $message): void
    {
        $failedAt = now();

        $this->forceFill([
            'status' => OrderImportStatus::Failed,
            'message' => $message,
            'finished_at' => $failedAt,
            'failed_at' => $failedAt,
        ])->save();
    }

    /**
     * Resolve the absolute path to the stored CSV, honoring the configured disk.
     */
    public function resolveStoredPath(): ?string
    {
        if (!$this->stored_path) {
            return null;
        }

        if (is_file($this->stored_path)) {
            return $this->stored_path;
        }

        $diskPath = Storage::disk(config('filesystems.default'))->path($this->stored_path);

        if (is_file($diskPath)) {
            return $diskPath;
        }

        $legacyPath = storage_path('app/' . ltrim($this->stored_path, '/'));

        return is_file($legacyPath) ? $legacyPath : null;
    }

    /**
     * Shape the model for API responses.
     *
     * @return array<string, mixed>
     */
    public function toStatusArray(): array
    {
        return [
            'id' => $this->id,
            'original_name' => $this->original_name,
            'status' => $this->status?->value,
            'strategy' => $this->strategy,
            'chunk_size' => $this->chunk_size,
            'total_rows' => $this->total_rows,
            'processed_rows' => $this->processed_rows,
            'inserted_rows' => $this->inserted_rows,
            'duplicate_rows' => $this->duplicate_rows,
            'failed_rows' => $this->failed_rows,
            'total_chunks' => $this->total_chunks,
            'completed_chunks' => $this->completed_chunks,
            'percentage' => $this->percentage,
            'started_at' => $this->started_at?->toISOString(),
            'finished_at' => $this->finished_at?->toISOString(),
            'failed_at' => $this->failed_at?->toISOString(),
            'is_terminal' => $this->is_terminal,
            'message' => $this->message,
            'report' => $this->buildReportPayload(),
        ];
    }

    private function buildReportPayload(): array
    {
        $usesDetailedReport = $this->strategy === 'php_chunk_fallback';

        return [
            'available' => $usesDetailedReport,
            'strategy' => $this->strategy,
            'duplicates' => $usesDetailedReport ? ($this->duplicate_samples ?? []) : [],
            'failed' => $usesDetailedReport ? ($this->failed_samples ?? []) : [],
            'message' => $usesDetailedReport
                ? null
                : 'Detailed row-level reporting is only available when the PHP fallback importer is used.',
        ];
    }
}
