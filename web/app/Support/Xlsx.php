<?php

namespace App\Support;

use RuntimeException;
use XMLReader;
use ZipArchive;

/**
 * Pembaca .xlsx minimal (Office Open XML) tanpa pustaka luar: nama sheet dan nilai sel yang tersimpan di berkas
 * (untuk sel berumus dipakai hasil terakhir yang disimpan Excel). Hanya membaca, tidak mengevaluasi rumus.
 * Berkas dari pengguna dianggap tidak tepercaya: ukuran isi zip dibatasi, DOCTYPE ditolak, jaringan dimatikan.
 */
class Xlsx
{
    private const MAX_PART = 40 * 1024 * 1024;   // isi satu bagian xml setelah diekstrak

    private const MAX_ROWS = 20000;

    private const MAX_COLS = 64;

    private ZipArchive $zip;

    /** @var string[] */
    private array $strings = [];

    /** @var array<string, string> nama sheet => path di zip */
    private array $sheets = [];

    public function __construct(string $path)
    {
        $this->zip = new ZipArchive;
        if ($this->zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('Berkas bukan Excel .xlsx yang valid.');
        }
        $wb = $this->part('xl/workbook.xml');
        $rels = $this->part('xl/_rels/workbook.xml.rels');
        if ($wb === null || $rels === null) {
            throw new RuntimeException('Berkas bukan Excel .xlsx yang valid (workbook tidak ditemukan). Simpan ulang sebagai .xlsx.');
        }
        $targets = [];
        foreach ($this->elements($rels, 'Relationship') as $a) {
            $t = ltrim(str_replace('\\', '/', $a['Target'] ?? ''), '/');
            $targets[$a['Id'] ?? ''] = str_starts_with($t, 'xl/') ? $t : 'xl/' . $t;
        }
        foreach ($this->elements($wb, 'sheet') as $a) {
            $rid = $a['r:id'] ?? null;
            if ($rid && isset($targets[$rid]) && isset($a['name'])) {
                $this->sheets[$a['name']] = $targets[$rid];
            }
        }
        $ss = $this->part('xl/sharedStrings.xml');
        if ($ss !== null) {
            $this->strings = $this->sharedStrings($ss);
        }
    }

    /** @return string[] */
    public function sheetNames(): array
    {
        return array_keys($this->sheets);
    }

    /**
     * Baris sheet sebagai array 0-based per kolom (A = 0). Nomor baris Excel jadi kunci.
     *
     * @return array<int, array<int, string|int|float|bool|null>>
     */
    public function rows(string $sheet): array
    {
        $xml = isset($this->sheets[$sheet]) ? $this->part($this->sheets[$sheet]) : null;
        if ($xml === null) {
            return [];
        }
        $r = $this->reader($xml);
        $rows = [];
        $rowNo = 0;
        $cell = null;
        $text = '';
        $inV = false;
        $inT = false;
        while ($r->read()) {
            if ($r->nodeType === XMLReader::ELEMENT) {
                switch ($r->localName) {
                    case 'row':
                        $rowNo = (int) $r->getAttribute('r') ?: $rowNo + 1;
                        if (count($rows) >= self::MAX_ROWS) {
                            break 2;
                        }
                        break;
                    case 'c':
                        $cell = ['ref' => (string) $r->getAttribute('r'), 't' => (string) $r->getAttribute('t'), 'v' => null];
                        $text = '';
                        if ($r->isEmptyElement) {
                            $cell = null;
                        }
                        break;
                    case 'v':
                        $inV = true;
                        $text = '';
                        break;
                    case 't':
                        $inT = $cell !== null;
                        break;
                }
            } elseif (($r->nodeType === XMLReader::TEXT || $r->nodeType === XMLReader::CDATA || $r->nodeType === XMLReader::SIGNIFICANT_WHITESPACE) && ($inV || $inT)) {
                $text .= $r->value;
            } elseif ($r->nodeType === XMLReader::END_ELEMENT) {
                if ($r->localName === 'v' || $r->localName === 't') {
                    $inV = $inT = false;
                } elseif ($r->localName === 'c' && $cell !== null) {
                    $col = self::colIndex($cell['ref']);
                    if ($col !== null && $col < self::MAX_COLS) {
                        $rows[$rowNo][$col] = $this->value($cell['t'], $text);
                    }
                    $cell = null;
                }
            }
        }
        $r->close();
        foreach ($rows as &$row) {
            ksort($row);
        }

        return $rows;
    }

    private function value(string $type, string $raw): string|int|float|bool|null
    {
        return match ($type) {
            's' => $this->strings[(int) $raw] ?? null,
            'b' => $raw === '1',
            'e' => null,                                     // #REF!, #N/A, dll.
            'str', 'inlineStr' => $raw,
            default => $raw === '' ? null : (is_numeric($raw) ? ((float) $raw == (int) (float) $raw && abs((float) $raw) < PHP_INT_MAX ? (int) (float) $raw : (float) $raw) : $raw),
        };
    }

    public static function colIndex(string $ref): ?int
    {
        if (! preg_match('/^([A-Z]{1,3})\d*$/', strtoupper($ref), $m)) {
            return null;
        }
        $n = 0;
        foreach (str_split($m[1]) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return $n - 1;
    }

    /** @return string[] */
    private function sharedStrings(string $xml): array
    {
        $r = $this->reader($xml);
        $out = [];
        $cur = null;
        $inT = false;
        $inRph = false; // teks fonetik (furigana) diabaikan
        while ($r->read()) {
            if ($r->nodeType === XMLReader::ELEMENT) {
                if ($r->localName === 'si') {
                    $cur = '';
                    if ($r->isEmptyElement) {
                        $out[] = '';
                        $cur = null;
                    }
                } elseif ($r->localName === 'rPh') {
                    $inRph = ! $r->isEmptyElement;
                } elseif ($r->localName === 't' && ! $inRph) {
                    $inT = ! $r->isEmptyElement;
                }
            } elseif ($inT && in_array($r->nodeType, [XMLReader::TEXT, XMLReader::CDATA, XMLReader::SIGNIFICANT_WHITESPACE], true)) {
                $cur .= $r->value;
            } elseif ($r->nodeType === XMLReader::END_ELEMENT) {
                if ($r->localName === 't') {
                    $inT = false;
                } elseif ($r->localName === 'rPh') {
                    $inRph = false;
                } elseif ($r->localName === 'si' && $cur !== null) {
                    $out[] = $cur;
                    $cur = null;
                }
            }
        }
        $r->close();

        return $out;
    }

    /** @return array<int, array<string, string>> atribut tiap elemen bernama $name */
    private function elements(string $xml, string $name): array
    {
        $r = $this->reader($xml);
        $out = [];
        while ($r->read()) {
            if ($r->nodeType === XMLReader::ELEMENT && $r->localName === $name) {
                $a = [];
                if ($r->hasAttributes) {
                    while ($r->moveToNextAttribute()) {
                        $a[$r->name] = $r->value;
                    }
                    $r->moveToElement();
                }
                $out[] = $a;
            }
        }
        $r->close();

        return $out;
    }

    private function part(string $name): ?string
    {
        $st = $this->zip->statName($name);
        if ($st === false) {
            return null;
        }
        if ($st['size'] > self::MAX_PART) {
            throw new RuntimeException('Isi berkas Excel terlalu besar untuk diimpor.');
        }
        $xml = $this->zip->getFromName($name);
        if ($xml === false) {
            return null;
        }
        if (stripos($xml, '<!DOCTYPE') !== false) {
            throw new RuntimeException('Berkas Excel memuat DOCTYPE dan ditolak.');
        }

        return $xml;
    }

    private function reader(string $xml): XMLReader
    {
        $r = XMLReader::XML($xml, null, LIBXML_NONET | LIBXML_COMPACT);
        if ($r === false) {
            throw new RuntimeException('Berkas Excel rusak.');
        }

        return $r;
    }
}
