<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveRegistroPersonalRequest;
use App\Models\User;
use App\Promociones;
use App\RegistroPersonal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;

class PrealtaPersonalController extends Controller
{
    private function pending(Request $request): object
    {
        abort_unless($request->user()->hasRole('pasante'), 403);

        return DB::table('prealtas_personal')->where('user_id', $request->user()->id)
            ->whereNull('completado_at')->firstOrFail();
    }

    public function create(Request $request): Response
    {
        $pending = $this->pending($request);

        return Inertia::render('registro-personal', [
            'selfRegistration' => true,
            'initial' => array_intersect_key((array) $pending, array_flip(['nombre', 'ap', 'am', 'correo', 'curp', 'id_carrera', 'id_promocion'])),
            'promociones' => Promociones::options($pending->id_promocion),
            'selectedPromotion' => $pending->id_promocion,
        ]);
    }

    public function store(Request $request, RegistroPersonal $registration): RedirectResponse
    {
        $this->pending($request);
        DB::transaction(function () use ($request, $registration): void {
            $user = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $pending = DB::table('prealtas_personal')->where('user_id', $user->id)->whereNull('completado_at')->lockForUpdate()->firstOrFail();
            abort_if($user->id_persona, 409, 'Tu cuenta ya tiene una persona vinculada. Solicita revisión a Enseñanza.');
            $request->validate(['id_persona' => ['prohibited'], 'id_usuario' => ['prohibited'], 'id_personal' => ['prohibited'], 'id_adscripcion' => ['prohibited']]);
            $data = array_replace($request->all(), array_intersect_key((array) $pending,
                array_flip(['nombre', 'ap', 'am', 'correo', 'curp', 'id_carrera', 'id_promocion'])), ['id_usuario' => $user->id]);
            if (is_string($data['rfc'] ?? null)) {
                $data['rfc'] = mb_strtoupper(trim($data['rfc']));
            }
            $validated = SaveRegistroPersonalRequest::create('/mi-registro', 'POST', $data);
            $validated->setUserResolver(fn (): User => $user);
            $validator = Validator::make($data, $validated->rules(), $validated->messages());
            $validator->validate();
            $validated->setValidator($validator);
            $personal = $registration->save($validated);
            DB::table('prealtas_personal')->where('id_prealta', $pending->id_prealta)
                ->update(['id_personal' => $personal->id_personal, 'completado_at' => now(), 'updated_at' => now()]);
        }, 3);

        return to_route('pasante.dashboard')->with('status', 'Tu información y adscripción quedaron registradas.');
    }

    public function options(Request $request, string $catalogo, CatalogoController $catalogs): JsonResponse
    {
        $this->pending($request);
        abort_unless(in_array($catalogo, SaveRegistroPersonalRequest::REFERENCES, true), 404);

        return $catalogs->options($request, $catalogo);
    }

    public function unidad(Request $request, int $id_unidad, RegistroPersonalController $controller): JsonResponse
    {
        $this->pending($request);

        return $controller->unidad($id_unidad);
    }

    public function access(Request $request, User $user): JsonResponse
    {
        abort_unless(DB::table('prealtas_personal')->where('user_id', $user->id)->whereNull('completado_at')->exists()
            && $user->hasRole('pasante') && ! $user->id_persona, 404);
        $token = Password::broker()->createToken($user);

        return response()->json([
            'url' => route('password.reset', ['token' => $token, 'email' => $user->email]),
            'minutes' => config('auth.passwords.'.config('auth.defaults.passwords').'.expire'),
        ])->header('Cache-Control', 'private, no-store');
    }
}
