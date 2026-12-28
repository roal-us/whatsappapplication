<?php

namespace App\Support;

use Generator;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Streaming CSV/XLSX access, so files with many thousands of rows never sit in memory. */
class Spreadsheet
{
    /** @return Generator<int, list<string>> One-based row number => trimmed string cells of the first sheet. */
    public static function rows(string $path, string $extension): Generator
    {
        $reader = $extension === 'xlsx' ? new XlsxReader : new CsvReader;
        $reader->open($path);

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $number = 0;
                foreach ($sheet->getRowIterator() as $row) {
                    yield ++$number => array_map(self::stringify(...), array_values($row->toArray()));
                }
                break;
            }
        } finally {
            $reader->close();
        }
    }

    /**
     * @param  list<string>  $headers
     * @param  iterable<array<int, mixed>>  $rows
     */
    public static function download(string $name, string $format, array $headers, iterable $rows): StreamedResponse
    {
        $isExcel = $format === 'xlsx';

        return response()->streamDownload(function () use ($isExcel, $headers, $rows): void {
            $path = tempnam(sys_get_temp_dir(), 'export');
            $writer = $isExcel ? new XlsxWriter : new CsvWriter;
            $writer->openToFile($path);
            $writer->addRow(self::row($headers));
            foreach ($rows as $row) {
                $writer->addRow(self::row(array_values($row)));
            }
            $writer->close();
            readfile($path);
            unlink($path);
        }, $name.'.'.($isExcel ? 'xlsx' : 'csv'), [
            'Content-Type' => $isExcel ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'text/csv',
        ]);
    }

    /** Prefix values a spreadsheet would evaluate as a formula (CSV injection). */
    public static function escape(mixed $value): string
    {
        $value = self::stringify($value);

        return preg_match('/^[=+\-@\t\r\n]/', $value) && ! is_numeric($value) ? "'".$value : $value;
    }

    /** @param array<int, mixed> $values */
    private static function row(array $values): Row
    {
        return new Row(array_map(
            fn ($value) => is_int($value) || is_float($value) ? Cell::fromValue($value) : new StringCell(self::escape($value)),
            $values,
        ));
    }

    private static function stringify(mixed $value): string
    {
        return trim(match (true) {
            $value instanceof \DateTimeInterface => $value->format('Y-m-d H:i:s'),
            is_bool($value) => $value ? 'yes' : 'no',
            is_float($value) && floor($value) === $value => number_format($value, 0, '', ''),
            is_scalar($value) => (string) $value,
            default => '',
        });
    }
}
