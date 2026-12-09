<?php

namespace App\Support\Tables;

use Spatie\SimpleExcel\SimpleExcelWriter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Downloads a list of rows as CSV or Excel (.xlsx) through spatie/simple-excel.
 */
final class TableExport
{
    public const FORMATS = ['csv', 'xlsx'];

    /**
     * @param  list<string>  $headings
     * @param  list<list<scalar|null>>  $rows  Values in the order of the headings.
     */
    public static function download(string $format, string $basename, array $headings, array $rows): BinaryFileResponse
    {
        $format = in_array($format, self::FORMATS, true) ? $format : 'csv';
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid('export-', true).'.'.$format;

        SimpleExcelWriter::create($path)
            ->noHeaderRow()
            ->addRow($headings)
            ->addRows(array_map(fn (array $row): array => array_values($row), $rows))
            ->close();

        return response()->download($path, $basename.'.'.$format, [
            'Content-Type' => $format === 'xlsx'
                ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
                : 'text/csv; charset=UTF-8',
        ])->deleteFileAfterSend();
    }
}
