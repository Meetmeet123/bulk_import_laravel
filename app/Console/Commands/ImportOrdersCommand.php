<?php

namespace App\Console\Commands;

use App\Services\OrderImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ImportOrdersCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'orders:import
        {path : Absolute or relative path to the CSV file}
        {--chunk=1000 : Number of rows per insert batch (100-10000)}';

    /**
     * @var string
     */
    protected $description = 'Import orders from a CSV file with duplicate detection and reporting.';

    public function __construct(private readonly OrderImporter $importer)
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $path = (string) $this->argument('path');
        $chunk = (int) $this->option('chunk') ?: OrderImporter::DEFAULT_CHUNK_SIZE;

        $chunk = max(100, min($chunk, 10000));
        $path = $this->resolvePath($path);

        $this->info("Importing {$path} with chunk size {$chunk}...");

        try {
            $report = $this->importer->import($path, $chunk);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $data = $report->toArray();

        $this->table(
            ['Inserted', 'Duplicates', 'Failed', 'Duration (s)'],
            [[
                $data['inserted'],
                $data['duplicates'],
                $data['failed'],
                $data['duration_seconds'],
            ]],
        );

        $relativeReportPath = 'import-reports/report_' . now()->format('Ymd_His') . '.json';
        Storage::disk('local')->put($relativeReportPath, json_encode($data, JSON_PRETTY_PRINT));

        $this->components->info('Detailed report saved to storage/app/' . $relativeReportPath);

        return self::SUCCESS;
    }

    private function resolvePath(string $path): string
    {
        if (is_readable($path)) {
            return $path;
        }

        $candidate = base_path($path);

        if (is_readable($candidate)) {
            return $candidate;
        }

        throw new RuntimeException("Unable to read CSV file at {$path}");
    }
}
