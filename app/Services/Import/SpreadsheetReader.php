<?php

namespace App\Services\Import;

use Illuminate\Support\Str;
use Spatie\SimpleExcel\SimpleExcelReader;

/**
 * Reads CSV/XLSX rows with normalised snake_case headers.
 */
class SpreadsheetReader
{
    /**
     * @return list<array{row: int, data: array<string, string>}>
     */
    public function read(string $path, string $extension, int $limit = 20000): array
    {
        $reader = SimpleExcelReader::create($path, strtolower($extension))
            ->formatHeadersUsing(fn (string $h) => Str::snake(trim(preg_replace('/[^A-Za-z0-9 _]/', ' ', $h) ?? '')))
            ->trimHeaderRow();

        $rows = [];
        $line = 1; // header is line 1

        foreach ($reader->getRows() as $row) {
            $line++;
            $data = array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : trim((string) $v), $row);

            if (implode('', $data) === '') {
                continue;
            }

            $rows[] = ['row' => $line, 'data' => $data];

            if (count($rows) >= $limit) {
                break;
            }
        }

        return $rows;
    }

    public static function bool(?string $value): bool
    {
        return in_array(strtolower(trim((string) $value)), ['1', 'yes', 'y', 'true', 'rx', 'হ্যাঁ'], true);
    }
}
