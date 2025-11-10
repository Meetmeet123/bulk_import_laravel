<?php

namespace App\Services;

use App\Support\CsvRowCounter;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class OrderLoadDataImporter
{
    public function __construct(
        private readonly CsvRowCounter $rowCounter,
    ) {
    }

    /**
     * Import the CSV using MySQL's LOAD DATA LOCAL INFILE command.
     *
     * @return array{
     *     total_rows: int,
     *     processed_rows: int,
     *     inserted_rows: int,
     *     duplicate_rows: int,
     *     failed_rows: int,
     *     duration_seconds: float
     * }
     */
    public function import(string $absolutePath, ?int $precount = null): array
    {
        if (!is_readable($absolutePath)) {
            throw new RuntimeException("CSV file not readable at {$absolutePath}");
        }

        @ini_set('mysql.allow_local_infile', '1');
        set_time_limit(0);

        $start = microtime(true);
        $totalRows = $precount ?? $this->rowCounter->count($absolutePath);
        $escapedPath = $this->escapePathForSql($absolutePath);
        $pdo = DB::connection()->getPdo();

        $sql = <<<SQL
                LOAD DATA LOCAL INFILE '{$escapedPath}' IGNORE
                INTO TABLE orders
                CHARACTER SET utf8mb4
                FIELDS TERMINATED BY ',' OPTIONALLY ENCLOSED BY '"' ESCAPED BY '\\\\'
                LINES TERMINATED BY '\\n'
                IGNORE 1 LINES
                (@region, @country, @item_type, @sales_channel, @order_priority, @order_date, @order_id, @ship_date, @units_sold, @unit_price, @unit_cost, @total_revenue, @total_cost, @total_profit)
                SET
                    @region_clean = NULLIF(TRIM(BOTH '\\r' FROM @region), ''),
                    @country_clean = NULLIF(TRIM(BOTH '\\r' FROM @country), ''),
                    @item_type_clean = NULLIF(TRIM(BOTH '\\r' FROM @item_type), ''),
                    @sales_channel_clean = NULLIF(TRIM(BOTH '\\r' FROM @sales_channel), ''),
                    @order_priority_clean = NULLIF(TRIM(BOTH '\\r' FROM @order_priority), ''),
                    @order_date_clean = NULLIF(TRIM(BOTH '\\r' FROM @order_date), ''),
                    @ship_date_clean = NULLIF(TRIM(BOTH '\\r' FROM @ship_date), ''),
                    @order_id_clean = NULLIF(REPLACE(TRIM(BOTH '\\r' FROM @order_id), ',', ''), ''),
                    @units_sold_clean = NULLIF(REPLACE(TRIM(BOTH '\\r' FROM @units_sold), ',', ''), ''),
                    @unit_price_clean = NULLIF(REPLACE(TRIM(BOTH '\\r' FROM @unit_price), ',', ''), ''),
                    @unit_cost_clean = NULLIF(REPLACE(TRIM(BOTH '\\r' FROM @unit_cost), ',', ''), ''),
                    @total_revenue_clean = NULLIF(REPLACE(TRIM(BOTH '\\r' FROM @total_revenue), ',', ''), ''),
                    @total_cost_clean = NULLIF(REPLACE(TRIM(BOTH '\\r' FROM @total_cost), ',', ''), ''),
                    @total_profit_clean = NULLIF(REPLACE(TRIM(BOTH '\\r' FROM @total_profit), ',', ''), ''),
                    region = @region_clean,
                    country = @country_clean,
                    item_type = @item_type_clean,
                    sales_channel = @sales_channel_clean,
                    order_priority = LEFT(UPPER(@order_priority_clean), 1),
                    order_date = CASE
                        WHEN @order_date_clean IS NULL THEN NULL
                        WHEN @order_date_clean REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' THEN STR_TO_DATE(@order_date_clean, '%Y-%m-%d')
                        WHEN @order_date_clean REGEXP '^[0-9]{4}/[0-9]{2}/[0-9]{2}$' THEN STR_TO_DATE(@order_date_clean, '%Y/%m/%d')
                        ELSE STR_TO_DATE(@order_date_clean, '%m/%d/%Y')
                    END,
                    order_id = CAST(@order_id_clean AS UNSIGNED),
                    ship_date = CASE
                        WHEN @ship_date_clean IS NULL THEN NULL
                        WHEN @ship_date_clean REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' THEN STR_TO_DATE(@ship_date_clean, '%Y-%m-%d')
                        WHEN @ship_date_clean REGEXP '^[0-9]{4}/[0-9]{2}/[0-9]{2}$' THEN STR_TO_DATE(@ship_date_clean, '%Y/%m/%d')
                        ELSE STR_TO_DATE(@ship_date_clean, '%m/%d/%Y')
                    END,
                    units_sold = CAST(@units_sold_clean AS UNSIGNED),
                    unit_price = CAST(@unit_price_clean AS DECIMAL(12,2)),
                    unit_cost = CAST(@unit_cost_clean AS DECIMAL(12,2)),
                    total_revenue = CAST(@total_revenue_clean AS DECIMAL(18,2)),
                    total_cost = CAST(@total_cost_clean AS DECIMAL(18,2)),
                    total_profit = CAST(@total_profit_clean AS DECIMAL(18,2)),
                    created_at = NOW(),
                updated_at = NOW();
        SQL;

        try {
            $inserted = $pdo->exec($sql);
        } catch (Throwable $exception) {
            throw new RuntimeException('MySQL rejected LOAD DATA INFILE: ' . $exception->getMessage(), 0, $exception);
        }

        if ($inserted === false) {
            throw new RuntimeException('Unable to execute LOAD DATA INFILE statement.');
        }

        $duplicates = max(0, $totalRows - (int) $inserted);
        $duration = round(microtime(true) - $start, 3);

        return [
            'total_rows' => $totalRows,
            'processed_rows' => $totalRows,
            'inserted_rows' => (int) $inserted,
            'duplicate_rows' => $duplicates,
            'failed_rows' => 0,
            'duration_seconds' => $duration,
        ];
    }

    private function escapePathForSql(string $absolutePath): string
    {
        $normalized = str_replace('\\', '/', $absolutePath);

        return addslashes($normalized);
    }

}
