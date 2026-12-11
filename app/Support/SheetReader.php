<?php

namespace App\Support;

use RuntimeException;
use XMLReader;
use ZipArchive;

/**
 * Reads the first sheet of an .xlsx, or a .csv, into rows keyed by the header row.
 * No extra package: .xlsx is a zip of XML. Guards: entry count and unzipped size
 * (zip bombs), no network or entity loading in the XML parser, row limit.
 */
class SheetReader
{
    private const MAX_UNZIPPED = 40 * 1024 * 1024;

    private const MAX_COLUMNS = 100;

    /** @return array<int, array<string, string>> rows (1-based sheet row => [header => value]) */
    public static function read(string $path, string $ext, int $maxRows): array
    {
        $raw = $ext === 'csv' ? self::csv($path, $maxRows) : self::xlsx($path, $maxRows);
        if (! $raw) {
            return [];
        }
        $headerRow = array_key_first($raw);
        $headers = array_map(fn ($h) => mb_strtolower(trim((string) $h)), $raw[$headerRow]);
        unset($raw[$headerRow]);
        $out = [];
        foreach ($raw as $n => $cells) {
            $row = [];
            foreach ($headers as $i => $h) {
                if ($h !== '') {
                    $row[$h] = trim((string) ($cells[$i] ?? ''));
                }
            }
            if (implode('', $row) !== '') {
                $out[$n] = $row;
            }
        }

        return $out;
    }

    private static function csv(string $path, int $maxRows): array
    {
        $fh = fopen($path, 'r');
        if (fread($fh, 3) !== "\xEF\xBB\xBF") { // skip Excel's UTF-8 marker
            rewind($fh);
        }
        $rows = [];
        $n = 0;
        while (($cells = fgetcsv($fh, 0, ',', '"', '')) !== false) {
            $n++;
            $rows[$n] = array_map(fn ($c) => mb_convert_encoding((string) $c, 'UTF-8', 'UTF-8, Windows-1252'), $cells);
            if ($n > $maxRows + 1) {
                throw new RuntimeException("The file has more than $maxRows rows. Split it into smaller files.");
            }
        }
        fclose($fh);

        return $rows;
    }

    private static function xlsx(string $path, int $maxRows): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('This is not a valid Excel (.xlsx) file.');
        }
        try {
            if ($zip->numFiles > 2000) {
                throw new RuntimeException('This Excel file is too complex. Save it as a simple .xlsx or .csv.');
            }
            // Real decompressed bytes are counted while reading (the zip header sizes can lie).
            $budget = self::MAX_UNZIPPED;
            $sharedXml = $zip->locateName('xl/sharedStrings.xml') !== false ? self::entry($zip, 'xl/sharedStrings.xml', $budget) : null;
            $sheetName = $zip->locateName('xl/worksheets/sheet1.xml') !== false ? 'xl/worksheets/sheet1.xml' : null;
            if ($sheetName === null) {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $name = (string) $zip->getNameIndex($i);
                    if (preg_match('#^xl/worksheets/[^/]+\.xml$#', $name)) {
                        $sheetName = $name;
                        break;
                    }
                }
            }
            if ($sheetName === null) {
                throw new RuntimeException('No sheet found in this Excel file.');
            }
            $sheet = self::entry($zip, $sheetName, $budget);
        } finally {
            $zip->close();
        }

        $shared = [];
        if ($sharedXml !== null) {
            $r = self::reader($sharedXml);
            $cur = null;
            while (self::next($r)) {
                if ($r->nodeType === XMLReader::ELEMENT && $r->localName === 'si') {
                    $cur = '';
                } elseif ($r->nodeType === XMLReader::ELEMENT && $r->localName === 't' && $cur !== null) {
                    $cur .= $r->readString();
                } elseif ($r->nodeType === XMLReader::END_ELEMENT && $r->localName === 'si') {
                    $shared[] = $cur;
                    $cur = null;
                }
            }
        }

        $rows = [];
        $r = self::reader($sheet);
        $rowNum = 0;
        $col = 0;
        $type = '';
        while (self::next($r)) {
            if ($r->nodeType !== XMLReader::ELEMENT) {
                continue;
            }
            if ($r->localName === 'row') {
                $rowNum = (int) $r->getAttribute('r') ?: $rowNum + 1;
                if (count($rows) > $maxRows + 1) {
                    throw new RuntimeException("The file has more than $maxRows rows. Split it into smaller files.");
                }
                $rows[$rowNum] = [];
            } elseif ($r->localName === 'c') {
                $col = self::colIndex((string) $r->getAttribute('r'));
                $type = (string) $r->getAttribute('t');
                if ($type === 'inlineStr') {
                    $rows[$rowNum][$col] = '';
                }
            } elseif ($r->localName === 'v') {
                $v = $r->readString();
                $rows[$rowNum][$col] = $type === 's' ? ($shared[(int) $v] ?? '') : ($type === 'b' ? ($v === '1' ? 'TRUE' : 'FALSE') : $v);
            } elseif ($r->localName === 't' && $type === 'inlineStr') {
                $rows[$rowNum][$col] = ($rows[$rowNum][$col] ?? '').$r->readString();
            }
        }

        return array_map(function ($cells) {
            if (! $cells) {
                return [];
            }
            $max = max(array_keys($cells));

            return array_map(fn ($i) => $cells[$i] ?? '', range(0, $max));
        }, $rows);
    }

    /** Reads one zip entry, stopping once the shared decompressed-size budget runs out (zip bombs). */
    private static function entry(ZipArchive $zip, string $name, int &$budget): string
    {
        $fh = $zip->getStream($name);
        if ($fh === false) {
            throw new RuntimeException('This Excel file could not be read.');
        }
        $out = '';
        try {
            while (! feof($fh)) {
                $chunk = fread($fh, 65536);
                if ($chunk === false) {
                    break;
                }
                $budget -= strlen($chunk);
                if ($budget < 0) {
                    throw new RuntimeException('This Excel file is too large once opened. Remove other sheets or images.');
                }
                $out .= $chunk;
            }
        } finally {
            fclose($fh);
        }

        return $out;
    }

    /** XMLReader::read() that refuses DOCTYPE declarations (no entities in spreadsheet XML). */
    private static function next(XMLReader $r): bool
    {
        $ok = @$r->read();
        if ($ok && $r->nodeType === XMLReader::DOC_TYPE) {
            throw new RuntimeException('This Excel file contains content that is not allowed.');
        }

        return $ok;
    }

    private static function reader(string $xml): XMLReader
    {
        $r = new XMLReader;
        if (! $r->XML($xml, 'UTF-8', LIBXML_NONET | LIBXML_COMPACT)) {
            throw new RuntimeException('This Excel file could not be read.');
        }

        return $r;
    }

    private static function colIndex(string $ref): int
    {
        $letters = preg_replace('/[^A-Z]/', '', strtoupper($ref));
        $n = 0;
        foreach (str_split($letters) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        if ($n > self::MAX_COLUMNS) {
            throw new RuntimeException('The sheet has data beyond column '.self::MAX_COLUMNS.'. Keep only the template columns.');
        }

        return max(0, $n - 1);
    }
}
