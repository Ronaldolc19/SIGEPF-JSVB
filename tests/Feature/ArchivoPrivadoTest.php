<?php

use App\ArchivoPrivado;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

beforeEach(function () {
    Storage::fake('consulta');
});

test('pdf preview is inline while the secondary action remains an attachment', function () {
    Storage::disk('consulta')->put('documento.pdf', "%PDF-1.4\n%%EOF");
    $preview = ArchivoPrivado::response(Request::create('/archivo?visualizar=1'), 'consulta', 'documento.pdf', 'documento.pdf');
    expect($preview->headers->get('Content-Disposition'))->toStartWith('inline;');
    expect($preview->headers->get('Content-Type'))->toBe('application/pdf');
    expect($preview->headers->get('Cache-Control'))->toContain('no-store');
    $download = ArchivoPrivado::response(Request::create('/archivo'), 'consulta', 'documento.pdf', 'documento.pdf');
    expect($download->headers->get('Content-Disposition'))->toStartWith('attachment;');
});

test('image preview uses a browser readable content type', function () {
    Storage::disk('consulta')->put('imagen.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII='));
    $response = ArchivoPrivado::response(Request::create('/archivo?visualizar=1'), 'consulta', 'imagen.png', 'imagen.png');
    expect($response->headers->get('Content-Type'))->toBe('image/png');
    expect($response->headers->get('Content-Disposition'))->toStartWith('inline;');
});

test('word preview escapes text and never executes uploaded markup', function () {
    $zip = new ZipArchive;
    $zip->open(Storage::disk('consulta')->path('documento.docx'), ZipArchive::CREATE);
    $zip->addFromString('word/document.xml', '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>&lt;script&gt;alert(1)&lt;/script&gt;</w:t></w:r></w:p></w:body></w:document>');
    $zip->close();
    $response = ArchivoPrivado::response(Request::create('/archivo?visualizar=1'), 'consulta', 'documento.docx', 'documento.docx');
    ob_start();
    $response->sendContent();
    $html = ob_get_clean();
    expect($html)->toContain('&lt;script&gt;')->not->toContain('<script>');
    expect($response->headers->get('Content-Security-Policy'))->toContain("default-src 'none'");
});

test('excel preview displays values without evaluating formulas', function () {
    $book = new Spreadsheet;
    $book->getActiveSheet()->setCellValue('A1', 'Actividad')->setCellValue('A2', '=1+1');
    (new Xlsx($book))->save(Storage::disk('consulta')->path('datos.xlsx'));
    $book->disconnectWorksheets();
    $response = ArchivoPrivado::response(Request::create('/archivo?visualizar=1'), 'consulta', 'datos.xlsx', 'datos.xlsx');
    ob_start();
    $response->sendContent();
    $html = ob_get_clean();
    expect($html)->toContain('Actividad')->toContain('=1+1')->toContain('Descargar original');
});
