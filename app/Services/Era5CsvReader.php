<?php

namespace App\Services;

use App\Exceptions\ClimateDataException;
use DateTimeImmutable;
use DateTimeZone;
use Generator;
use ZipArchive;

/**
 * Streams the hourly values out of a CDS time series ZIP, one CSV row at a time.
 *
 * Columns are matched by their header name, because the order differs between datasets.
 */
class Era5CsvReader
{
    private const NON_VALUE_COLUMNS = ['valid_time', 'latitude', 'longitude'];

    /**
     * @return Generator<int, array{0: int, 1: string, 2: float|null}> UTC timestamp, variable, raw value
     */
    public function read(string $zipPath): Generator
    {
        $zip = new ZipArchive;

        if ($zip->open($zipPath, ZipArchive::RDONLY) !== true) {
            throw new ClimateDataException("Cannot open ERA5 file {$zipPath}.");
        }

        try {
            for ($index = 0; $index < $zip->numFiles; $index++) {
                $name = (string) $zip->getNameIndex($index);

                if (! str_ends_with(strtolower($name), '.csv')) {
                    continue;
                }

                $stream = $zip->getStream($name);

                if ($stream === false) {
                    throw new ClimateDataException("Cannot read {$name} in {$zipPath}.");
                }

                try {
                    yield from $this->readCsv($stream, $name);
                } finally {
                    fclose($stream);
                }
            }
        } finally {
            $zip->close();
        }
    }

    /**
     * @param  resource  $stream
     * @return Generator<int, array{0: int, 1: string, 2: float|null}>
     */
    private function readCsv($stream, string $name): Generator
    {
        $header = fgetcsv($stream, escape: '');

        if (! is_array($header) || ! in_array('valid_time', $header, true)) {
            throw new ClimateDataException("{$name} has no valid_time column.");
        }

        $timeColumn = array_search('valid_time', $header, true);
        $valueColumns = array_diff($header, self::NON_VALUE_COLUMNS);
        $utc = new DateTimeZone('UTC');

        while (($row = fgetcsv($stream, escape: '')) !== false) {
            if ($row === [null]) {
                continue;
            }

            $time = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', (string) ($row[$timeColumn] ?? ''), $utc);

            if ($time === false) {
                throw new ClimateDataException("{$name} has an invalid time: ".($row[$timeColumn] ?? ''));
            }

            foreach ($valueColumns as $column => $variable) {
                $raw = $row[$column] ?? '';

                yield [$time->getTimestamp(), $variable, $raw === '' ? null : (float) $raw];
            }
        }
    }
}
