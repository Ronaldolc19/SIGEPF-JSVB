<?php

namespace App;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use ZipArchive;

class PersonalDataset
{
    public const VERSION = 'SIGEPF-PREALTAS-2';

    public const LIMIT = 200;

    /** @var array<string, array<string, int>>|null */
    private ?array $catalogChoices = null;

    /** @return array<string, array<string, int>> */
    public function choices(): array
    {
        if ($this->catalogChoices !== null) {
            return $this->catalogChoices;
        }
        $choices = [];
        foreach (['id_carrera' => 'carreras'] as $field => $table) {
            foreach (Catalogo::optionsQuery($table)->get() as $row) {
                $label = $row->id.' | '.$row->label.(! empty($row->context) ? ' | '.$row->context : '');
                $choices[$field][$label] = (int) $row->id;
            }
            $choices[$field] ??= [];
        }
        $choices['id_promocion'] = [];
        foreach (DB::table('promociones')->whereNull('deleted_at')->where('permite_inscripciones', true)->where('estado', '!=', 'Cerrada')->get() as $row) {
            $choices['id_promocion'][$row->id_promocion.' | '.$row->nombre] = (int) $row->id_promocion;
        }

        return $this->catalogChoices = $choices;
    }

    public function template(): Spreadsheet
    {
        $book = new Spreadsheet;
        $book->getProperties()->setCustomProperty('sigepf_template', self::VERSION);
        $sheet = $book->getActiveSheet()->setTitle('Personal');
        $sheet->fromArray(self::HEADERS, null, 'A1');
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:G201');
        foreach (range('A', 'G') as $column) {
            $sheet->getColumnDimension($column)->setWidth(30);
        }
        $sheet->getStyle('A1:G1')->getFont()->setBold(true);
        $instructions = $book->createSheet()->setTitle('Instrucciones');
        $instructions->fromArray([
            ['Prealta de personal en formación'],
            ['Hasta 200 personas. No cambies hojas, cabeceras ni versión.'],
            ['Obligatorios: nombre, ap, correo, curp, id_carrera e id_promocion. am es opcional.'],
            ['Selecciona carrera y promoción desde los catálogos incluidos.'],
            ['La carrera debe estar habilitada en la promoción.'],
            ['Se crean cuentas de pasante. No se importan contraseñas.'],
            ['El administrador puede generar un enlace de acceso desde esta pantalla.'],
            ['Cada pasante completa su constancia desde su cuenta.'],
            ['Correos y CURP existentes se rechazan para evitar duplicados.'],
            ['Primero valida el archivo; revisa y confirma el lote.'],
        ]);
        $instructions->getColumnDimension('A')->setWidth(110);
        $catalogs = $book->createSheet()->setTitle('Catalogos');
        foreach ($this->choices() as $field => $options) {
            $column = array_search($field, self::HEADERS, true) + 1;
            $letter = Coordinate::stringFromColumnIndex($column);
            $catalogs->setCellValue($letter.'1', $field);
            $catalogs->getColumnDimension($letter)->setWidth(55);
            $index = 2;
            foreach (array_keys($options) as $label) {
                $catalogs->setCellValueExplicit($letter.$index++, $label, DataType::TYPE_STRING);
            }
            if ($options) {
                $validation = new DataValidation;
                $validation->setType(DataValidation::TYPE_LIST)->setErrorStyle(DataValidation::STYLE_STOP)->setAllowBlank(true)
                    ->setShowDropDown(true)->setShowErrorMessage(true)->setErrorTitle('Selecciona un valor del catálogo')
                    ->setError('Descarga una plantilla actualizada si falta una opción.')
                    ->setFormula1("'Catalogos'!\${$letter}\$2:\${$letter}\$".($index - 1));
                for ($row = 2; $row <= self::LIMIT + 1; $row++) {
                    $sheet->getCell($letter.$row)->setDataValidation(clone $validation);
                }
            }
        }
        $catalogs->freezePane('A2');
        $book->setActiveSheetIndex(0);

        return $book;
    }

    /** @return list<array{fila: int, datos: array<string, mixed>}> */
    public function read(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw ValidationException::withMessages(['archivo' => 'No es un archivo Excel válido.']);
        }
        $expanded = 0;
        try {
            if ($zip->numFiles > 2000) {
                throw ValidationException::withMessages(['archivo' => 'El archivo contiene demasiados elementos.']);
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $expanded += $stat['size'];
                if ($expanded > 30 * 1024 * 1024 || str_contains($stat['name'], 'externalLinks') || str_ends_with($stat['name'], 'vbaProject.bin')) {
                    throw ValidationException::withMessages(['archivo' => 'El archivo excede el tamaño permitido o contiene vínculos externos o macros.']);
                }
            }
        } finally {
            $zip->close();
        }
        $reader = new Xlsx;
        $info = collect($reader->listWorksheetInfo($path))->firstWhere('worksheetName', 'Personal');
        if (! $info || $info['totalRows'] > self::LIMIT + 1 || $info['totalColumns'] !== count(self::HEADERS)) {
            throw ValidationException::withMessages(['archivo' => 'Usa la plantilla oficial, con un máximo de 200 filas y sin agregar columnas.']);
        }
        $reader->setLoadSheetsOnly(['Personal']);
        $book = $reader->load($path);
        try {
            if ($book->getProperties()->getCustomPropertyValue('sigepf_template') !== self::VERSION) {
                throw ValidationException::withMessages(['archivo' => 'Descarga la plantilla oficial actual desde esta pantalla.']);
            }
            $sheet = $book->getSheetByName('Personal');
            $headers = $sheet->rangeToArray('A1:G1', null, false, false)[0];
            if ($headers !== self::HEADERS) {
                throw ValidationException::withMessages(['archivo' => 'Las cabeceras o su orden no coinciden con la plantilla oficial.']);
            }
            $rows = [];
            for ($number = 2; $number <= $info['totalRows']; $number++) {
                $values = [];
                foreach (self::HEADERS as $index => $key) {
                    $cell = $sheet->getCell([$index + 1, $number]);
                    if ($cell->getDataType() === DataType::TYPE_FORMULA) {
                        throw ValidationException::withMessages(['archivo' => "Fila {$number}, {$key}: no se admiten fórmulas; pega solo valores."]);
                    }
                    $value = $cell->getValue();
                    if (str_starts_with($key, 'fecha_') && is_numeric($value) && Date::isDateTime($cell)) {
                        $value = Date::excelToDateTimeObject($value)->format('Y-m-d');
                    }
                    $value = is_scalar($value) ? trim((string) $value) : null;
                    $values[$key] = $value === '' ? null : $value;
                }
                if (array_filter($values, fn ($value): bool => $value !== null)) {
                    $rows[] = ['fila' => $number, 'datos' => $values];
                }
            }
            if (! $rows) {
                throw ValidationException::withMessages(['archivo' => 'La plantilla no contiene personas para registrar.']);
            }

            return $rows;
        } finally {
            $book->disconnectWorksheets();
        }
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function validatePrealta(array $data, bool $resolveChoices = true): array
    {
        if ($resolveChoices) {
            foreach ($this->choices() as $key => $options) {
                if (! isset($options[$data[$key] ?? ''])) {
                    throw ValidationException::withMessages([$key => 'Selecciona una opción vigente de la plantilla.']);
                }
                $data[$key] = $options[$data[$key]];
            }
        }
        $data['correo'] = mb_strtolower(trim($data['correo'] ?? ''));
        $data['curp'] = mb_strtoupper(trim($data['curp'] ?? ''));
        $validated = Validator::make($data, [
            'nombre' => ['required', 'string', 'max:255'],
            'ap' => ['required', 'string', 'max:255'],
            'am' => ['nullable', 'string', 'max:255'],
            'correo' => ['required', 'email', 'max:255', 'unique:users,email', 'unique:prealtas_personal,correo', 'unique:personas,correo'],
            'curp' => ['required', 'string', 'size:18', 'unique:personas,curp', 'unique:prealtas_personal,curp'],
            'id_carrera' => ['required', 'integer', Rule::exists('carreras', 'id_carrera')->whereNull('deleted_at')],
            'id_promocion' => ['required', 'integer', Rule::exists('promociones', 'id_promocion')->whereNull('deleted_at')->where('permite_inscripciones', true)->where('estado', '!=', 'Cerrada')],
        ])->validate();
        if (! DB::table('promocion_carrera')->where('id_promocion', $validated['id_promocion'])->where('id_carrera', $validated['id_carrera'])->exists()) {
            throw ValidationException::withMessages(['id_carrera' => 'La carrera no está habilitada en esta promoción.']);
        }

        return $validated;
    }

    public const HEADERS = ['nombre', 'ap', 'am', 'correo', 'curp', 'id_carrera', 'id_promocion'];
}
