<?php

namespace App\Http\Controllers;

use App\Models\Rol;
use App\Models\User;
use App\PersonalDataset;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Exception;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PersonalDatasetController extends Controller
{
    public function __construct(private PersonalDataset $dataset) {}

    public function index(Request $request): Response
    {
        return Inertia::render('personal-dataset', ['preview' => null, 'rowErrors' => [], 'pending' => $this->pending(), 'status' => $request->session()->get('status')]);
    }

    public function template(): StreamedResponse
    {
        $book = $this->dataset->template();

        return response()->streamDownload(function () use ($book): void {
            try {
                (new Xlsx($book))->save('php://output');
            } finally {
                $book->disconnectWorksheets();
            }
        }, 'SIGEPF_personal_formacion.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'private, no-store']);
    }

    public function preview(Request $request): Response
    {
        $request->validate(['archivo' => ['required', 'file', 'mimes:xlsx', 'extensions:xlsx', 'max:5120']]);
        try {
            $rows = $this->dataset->read($request->file('archivo')->getRealPath());
        } catch (Exception $error) {
            throw ValidationException::withMessages(['archivo' => 'No se pudo leer el archivo. Usa la plantilla oficial sin contraseña.']);
        }
        $errors = [];
        $valid = [];
        $seen = [];
        foreach ($rows as $row) {
            try {
                $validated = $this->dataset->validatePrealta($row['datos']);
                if (isset($seen[$validated['curp']])) {
                    throw ValidationException::withMessages(['curp' => 'La CURP se repite en la fila '.$seen[$validated['curp']].'.']);
                }
                if (isset($seen['email:'.$validated['correo']])) {
                    throw ValidationException::withMessages(['correo' => 'El correo se repite en el archivo.']);
                }
                $seen['email:'.$validated['correo']] = $row['fila'];
                $seen[$validated['curp']] = $row['fila'];
                $valid[] = ['fila' => $row['fila'], 'datos' => $validated];
            } catch (ValidationException $error) {
                foreach ($error->errors() as $field => $messages) {
                    $errors[] = ['fila' => $row['fila'], 'campo' => $field, 'mensaje' => implode(' ', $messages)];
                }
            }
        }
        $token = null;
        if (! $errors) {
            $token = (string) Str::uuid();
            Cache::put($this->key($request, $token), Crypt::encryptString(json_encode($valid, JSON_THROW_ON_ERROR)), now()->addMinutes(20));
        }

        return Inertia::render('personal-dataset', [
            'rowErrors' => $errors, 'pending' => $this->pending(),
            'preview' => ['token' => $token, 'total' => count($rows), 'validas' => count($valid), 'personas' => array_map(fn (array $row): array => [
                'fila' => $row['fila'], 'nombre' => trim($row['datos']['ap'].' '.($row['datos']['am'] ?? '').' '.$row['datos']['nombre']),
                'correo' => $row['datos']['correo'],
            ], $valid)],
        ]);
    }

    public function confirm(Request $request): RedirectResponse
    {
        $data = $request->validate(['token' => ['required', 'uuid']]);
        $key = $this->key($request, $data['token']);
        try {
            $total = DB::transaction(function () use ($request, $key): int {
                User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                $encrypted = Cache::get($key);
                if (! $encrypted) {
                    throw ValidationException::withMessages(['token' => 'La revisión venció o ya fue importada. Vuelve a validar el archivo.']);
                }
                $rows = json_decode(Crypt::decryptString($encrypted), true, flags: JSON_THROW_ON_ERROR);
                $role = Rol::where('codigo', 'pasante')->firstOrFail();
                foreach ($rows as $row) {
                    try {
                        $validated = $this->dataset->validatePrealta($row['datos'], false);
                        $user = User::create(['name' => trim($validated['nombre'].' '.$validated['ap'].' '.($validated['am'] ?? '')),
                            'email' => $validated['correo'], 'password' => Str::random(64)]);
                        $user->roles()->attach($role);
                        DB::table('prealtas_personal')->insert([...$validated, 'user_id' => $user->id,
                            'creado_por' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
                    } catch (ValidationException $error) {
                        throw ValidationException::withMessages(['token' => 'Fila '.$row['fila'].': '.implode(' ', $error->validator->errors()->all()).' No se guardó ninguna fila. Corrige y valida nuevamente.']);
                    }
                }

                return count($rows);
            });
        } catch (UniqueConstraintViolationException $error) {
            throw ValidationException::withMessages(['token' => 'Un correo o CURP ya fue registrado. Valida nuevamente el archivo. No se guardo ninguna fila.']);
        }
        Cache::forget($key);

        return to_route('personal.dataset')->with('status', $total.' prealtas creadas. Cada pasante debe completar su registro desde su cuenta.');
    }

    /** @return list<object> */
    private function pending(): array
    {
        return DB::table('prealtas_personal as p')->join('carreras as c', 'c.id_carrera', '=', 'p.id_carrera')
            ->join('promociones as pr', 'pr.id_promocion', '=', 'p.id_promocion')
            ->whereNull('p.completado_at')->orderBy('p.ap')->orderBy('p.am')->orderBy('p.nombre')
            ->select('p.user_id', 'p.nombre', 'p.ap', 'p.am', 'p.correo', 'c.nombre as carrera', 'pr.nombre as promocion')->get()->all();
    }

    private function key(Request $request, string $token): string
    {
        return 'personal-dataset:'.$request->user()->id.':'.$token;
    }
}
