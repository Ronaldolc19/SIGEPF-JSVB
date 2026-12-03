<?php

namespace App;

use DOMDocument;
use DOMXPath;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use ZipArchive;

class ArchivoPrivado
{
    public static function response(Request $request, string $disk, string $path, string $name): StreamedResponse
    {
        $storage = Storage::disk($disk);
        $headers = ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'];
        if (! $request->boolean('visualizar')) {
            return $storage->download($path, $name, $headers);
        }
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $types = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
        if (isset($types[$extension])) {
            return $storage->response($path, $name, $headers + ['Content-Type' => $types[$extension]], 'inline');
        }
        $content = '<p>Este formato no dispone de vista de lectura. Puedes descargar el archivo original.</p>';
        if (in_array($extension, ['docx', 'xlsx'], true)) {
            try {
                $local = $storage->path($path);
                self::checkArchive($local);
                $content = $extension === 'docx' ? self::word($local) : self::excel($local);
            } catch (Throwable $error) {
                $content = '<p>No se pudo generar una vista de lectura de este archivo. Puedes descargar el original.</p>';
            }
        }
        $url = e($request->fullUrlWithoutQuery('visualizar'));
        $html = '<!doctype html><html lang="es"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'.e($name).'</title>'
            .'<style>body{font:16px system-ui;max-width:1100px;margin:32px auto;padding:0 20px;color:#202020;background:#fafafa}header{border-bottom:1px solid #ddd;padding-bottom:20px}main{overflow:auto;padding:20px 0}table{border-collapse:collapse}td{border:1px solid #ccc;padding:8px;white-space:pre-wrap}p{white-space:pre-wrap}a{color:#7a2943}</style>'
            .'<header><h1>'.e($name).'</h1><p>Vista de lectura simplificada. El formato, las imágenes y los gráficos pueden diferir del original.</p><a href="'.$url.'">Descargar original</a></header><main>'.$content.'</main></html>';

        return response()->stream(function () use ($html): void {
            echo $html;
        }, 200, $headers + ['Content-Type' => 'text/html; charset=UTF-8', 'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'self'; base-uri 'none'; form-action 'none'"]);
    }

    private static function checkArchive(string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('Invalid archive');
        }
        try {
            $size = 0;
            if ($zip->numFiles > 2000) {
                throw new \RuntimeException('Archive limit');
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $size += $zip->statIndex($i)['size'];
                if ($size > 30 * 1024 * 1024) {
                    throw new \RuntimeException('Archive limit');
                }
            }
        } finally {
            $zip->close();
        }
    }

    private static function word(string $path): string
    {
        $zip = new ZipArchive;
        $zip->open($path);
        try {
            $xml = $zip->getFromName('word/document.xml');
        } finally {
            $zip->close();
        }
        if (! $xml || strlen($xml) > 2 * 1024 * 1024 || stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            throw new \RuntimeException('Invalid document');
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $document = new DOMDocument;
            if (! $document->loadXML($xml, LIBXML_NONET)) {
                throw new \RuntimeException('Invalid XML');
            }
            $xpath = new DOMXPath($document);
            $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            $result = '';
            $paragraphs = $xpath->query('//w:body//w:p');
            foreach ($paragraphs as $index => $paragraph) {
                if ($index >= 300) {
                    $result .= '<p>Vista limitada a 300 párrafos. Descarga el original para consultar el resto.</p>';
                    break;
                }
                $text = '';
                foreach ($xpath->query('.//w:t', $paragraph) as $node) {
                    $text .= $node->textContent;
                }
                $result .= '<p>'.e($text).'</p>';
            }

            return $result ?: '<p>El documento no contiene texto disponible para esta vista.</p>';
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private static function excel(string $path): string
    {
        $reader = new Xlsx;
        $sheets = $reader->listWorksheetNames($path);
        if (! $sheets) {
            throw new \RuntimeException('Empty workbook');
        }
        $reader->setLoadSheetsOnly([$sheets[0]]);
        $reader->setReadFilter(new class implements IReadFilter
        {
            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $row <= 100 && Coordinate::columnIndexFromString($columnAddress) <= 20;
            }
        });
        $book = $reader->load($path);
        try {
            $sheet = $book->getSheet(0);
            $end = Coordinate::stringFromColumnIndex(min(20, Coordinate::columnIndexFromString($sheet->getHighestDataColumn()))).min(100, $sheet->getHighestDataRow());
            $html = '<p>Hoja: '.e($sheets[0]).'. Vista limitada a la primera hoja, 100 filas y 20 columnas. Las fórmulas se muestran como texto, sin ejecutarlas.</p><table>';
            foreach ($sheet->rangeToArray('A1:'.$end, '', false, false) as $row) {
                $html .= '<tr>';
                foreach ($row as $cell) {
                    $html .= '<td>'.e((string) $cell).'</td>';
                }
                $html .= '</tr>';
            }

            return $html.'</table>';
        } finally {
            $book->disconnectWorksheets();
        }
    }
}
