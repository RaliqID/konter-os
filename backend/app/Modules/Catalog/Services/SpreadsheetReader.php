<?php

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Exceptions\CatalogRejectedException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Parser spreadsheet zero-dependency untuk file .csv dan .xlsx (G3-8).
 *
 * Menggunakan ekstensi bawaan PHP (`zip` & `simplexml`) sehingga tidak
 * memerlukan paket eksternal.
 */
final class SpreadsheetReader
{
    /**
     * @return list<array{row: int, data: array<string, string>}>
     */
    public function read(string $filePath, ?string $extension = null): array
    {
        if (! is_file($filePath) || ! is_readable($filePath)) {
            throw new CatalogRejectedException('File spreadsheet tidak ditemukan atau tidak dapat dibaca.', 'file');
        }

        $ext = strtolower(trim($extension ?? pathinfo($filePath, PATHINFO_EXTENSION)));

        return match ($ext) {
            'csv', 'txt' => $this->readCsv($filePath),
            'xlsx' => $this->readXlsx($filePath),
            default => throw new CatalogRejectedException(
                'Format file tidak didukung. Gunakan file .csv atau .xlsx.',
                'file',
            ),
        };
    }

    /**
     * @return list<array{row: int, data: array<string, string>}>
     */
    private function readCsv(string $filePath): array
    {
        $raw = file_get_contents($filePath);
        if ($raw === false) {
            throw new CatalogRejectedException('Gagal membaca isi file CSV.', 'file');
        }

        // Hapus UTF-8 BOM bila ada.
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }

        $delimiter = $this->detectCsvDelimiter($raw);

        $stream = fopen('php://temp', 'r+b');
        if ($stream === false) {
            throw new CatalogRejectedException('Gagal membuka stream sementara untuk parsing CSV.', 'file');
        }

        try {
            fwrite($stream, $raw);
            rewind($stream);

            $headers = null;
            $rows = [];
            $rowNumber = 0;

            while (($fields = fgetcsv($stream, 0, $delimiter, '"', '\\')) !== false) {
                $rowNumber++;

                $normalized = array_map(
                    static fn (mixed $value): string => trim((string) $value),
                    $fields,
                );

                if ($this->isEmptyRow($normalized)) {
                    continue;
                }

                if ($headers === null) {
                    $headers = $this->normalizeHeaders($normalized);

                    continue;
                }

                $rows[] = [
                    'row' => $rowNumber,
                    'data' => $this->mapRowToHeaders($headers, $normalized),
                ];
            }

            return $rows;
        } finally {
            fclose($stream);
        }
    }

    /**
     * @return list<array{row: int, data: array<string, string>}>
     */
    private function readXlsx(string $filePath): array
    {
        $zip = new ZipArchive;
        if ($zip->open($filePath) !== true) {
            throw new CatalogRejectedException('File .xlsx tidak valid atau rusak.', 'file');
        }

        try {
            $sharedStrings = $this->parseSharedStrings($zip);
            $sheetXml = $this->findFirstWorksheetXml($zip);

            if ($sheetXml === null) {
                throw new CatalogRejectedException('Worksheet utama tidak ditemukan di dalam file .xlsx.', 'file');
            }

            $xml = $this->loadXml($sheetXml);
            if ($xml === null) {
                throw new CatalogRejectedException('XML worksheet pada file .xlsx tidak valid.', 'file');
            }

            $headers = null;
            $rows = [];
            $fallbackRowNum = 0;

            if (! isset($xml->sheetData->row)) {
                return [];
            }

            foreach ($xml->sheetData->row as $rowElement) {
                $fallbackRowNum++;
                $rowAttr = $rowElement->attributes();
                $rowNumber = isset($rowAttr['r']) ? (int) $rowAttr['r'] : $fallbackRowNum;

                /** @var array<int, string> $cellsByIndex */
                $cellsByIndex = [];
                $maxCol = -1;
                $sequentialCol = 0;

                foreach ($rowElement->c as $cell) {
                    $attrs = $cell->attributes();
                    $ref = isset($attrs['r']) ? (string) $attrs['r'] : '';
                    $colIndex = $ref !== '' ? $this->columnIndexFromReference($ref) : $sequentialCol;
                    $sequentialCol = $colIndex + 1;

                    if ($colIndex > $maxCol) {
                        $maxCol = $colIndex;
                    }

                    $cellsByIndex[$colIndex] = $this->extractCellValue($cell, $sharedStrings);
                }

                if ($maxCol < 0) {
                    continue;
                }

                $values = [];
                for ($i = 0; $i <= $maxCol; $i++) {
                    $values[] = trim($cellsByIndex[$i] ?? '');
                }

                if ($this->isEmptyRow($values)) {
                    continue;
                }

                if ($headers === null) {
                    $headers = $this->normalizeHeaders($values);

                    continue;
                }

                $rows[] = [
                    'row' => $rowNumber,
                    'data' => $this->mapRowToHeaders($headers, $values),
                ];
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    /**
     * @return list<string>
     */
    private function parseSharedStrings(ZipArchive $zip): array
    {
        $content = $zip->getFromName('xl/sharedStrings.xml');
        if (! is_string($content) || $content === '') {
            return [];
        }

        $xml = $this->loadXml($content);
        if ($xml === null || ! isset($xml->si)) {
            return [];
        }

        $strings = [];
        foreach ($xml->si as $si) {
            if (isset($si->t)) {
                $strings[] = (string) $si->t;

                continue;
            }

            $parts = [];
            if (isset($si->r)) {
                foreach ($si->r as $run) {
                    $parts[] = (string) ($run->t ?? '');
                }
            }

            $strings[] = implode('', $parts);
        }

        return $strings;
    }

    private function findFirstWorksheetXml(ZipArchive $zip): ?string
    {
        $primary = $zip->getFromName('xl/worksheets/sheet1.xml');
        if (is_string($primary) && $primary !== '') {
            return $primary;
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (is_string($name) && preg_match('#^xl/worksheets/sheet\d+\.xml$#i', $name) === 1) {
                $content = $zip->getFromIndex($i);
                if (is_string($content) && $content !== '') {
                    return $content;
                }
            }
        }

        return null;
    }

    private function loadXml(string $content): ?SimpleXMLElement
    {
        $previous = libxml_use_internal_errors(true);

        try {
            $xml = simplexml_load_string($content, SimpleXMLElement::class, LIBXML_NOCDATA | LIBXML_NONET);

            return $xml instanceof SimpleXMLElement ? $xml : null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * @param  list<string>  $sharedStrings
     */
    private function extractCellValue(SimpleXMLElement $cell, array $sharedStrings): string
    {
        $attrs = $cell->attributes();
        $type = isset($attrs['t']) ? (string) $attrs['t'] : '';

        if ($type === 's') {
            $index = (int) ($cell->v ?? -1);

            return $sharedStrings[$index] ?? '';
        }

        if ($type === 'inlineStr') {
            if (isset($cell->is->t)) {
                return (string) $cell->is->t;
            }

            $parts = [];
            if (isset($cell->is->r)) {
                foreach ($cell->is->r as $run) {
                    $parts[] = (string) ($run->t ?? '');
                }
            }

            return implode('', $parts);
        }

        if ($type === 'b') {
            return ((string) ($cell->v ?? '')) === '1' ? 'true' : 'false';
        }

        return (string) ($cell->v ?? '');
    }

    private function columnIndexFromReference(string $reference): int
    {
        if (preg_match('/^([A-Z]+)/i', $reference, $matches) !== 1) {
            return 0;
        }

        $letters = strtoupper($matches[1]);
        $index = 0;
        $length = strlen($letters);

        for ($i = 0; $i < $length; $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - ord('A') + 1);
        }

        return $index - 1;
    }

    private function detectCsvDelimiter(string $raw): string
    {
        $lines = preg_split("/\r\n|\n|\r/", $raw);
        if (! is_array($lines)) {
            return ',';
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }

            return substr_count($trimmed, ';') > substr_count($trimmed, ',') ? ';' : ',';
        }

        return ',';
    }

    /**
     * @param  list<string>  $cells
     */
    private function isEmptyRow(array $cells): bool
    {
        foreach ($cells as $cell) {
            if ($cell !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string>  $rawHeaders
     * @return list<string>
     */
    private function normalizeHeaders(array $rawHeaders): array
    {
        return array_map(
            static function (string $header): string {
                $clean = preg_replace('/^\xEF\xBB\xBF/', '', $header) ?? $header;

                return strtolower(trim($clean));
            },
            $rawHeaders,
        );
    }

    /**
     * @param  list<string>  $headers
     * @param  list<string>  $values
     * @return array<string, string>
     */
    private function mapRowToHeaders(array $headers, array $values): array
    {
        $mapped = [];
        foreach ($headers as $index => $header) {
            if ($header === '') {
                continue;
            }

            $mapped[$header] = trim($values[$index] ?? '');
        }

        return $mapped;
    }
}
