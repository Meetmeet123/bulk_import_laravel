<?php

namespace App\Support;

use RuntimeException;

class CsvRowCounter
{
    private const BUFFER_SIZE = 1_048_576;

    /**
     * Count the number of data rows in a CSV file, excluding the header row.
     */
    public function count(string $path): int
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException("Unable to open CSV file at {$path}");
        }

        $lineCount = 0;
        $bytesRead = 0;
        $lastChunkEndedWithNewline = false;

        while (!feof($handle)) {
            $chunk = fread($handle, self::BUFFER_SIZE);

            if ($chunk === false || $chunk === '') {
                continue;
            }

            $bytesRead += strlen($chunk);
            $lineCount += substr_count($chunk, "\n");
            $lastChunkEndedWithNewline = str_ends_with($chunk, "\n");
        }

        fclose($handle);

        if ($bytesRead === 0) {
            return 0;
        }

        if (!$lastChunkEndedWithNewline) {
            $lineCount++;
        }

        return max(0, $lineCount - 1);
    }
}
