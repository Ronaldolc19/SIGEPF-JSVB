<?php

namespace App\Http\Controllers;

use App\InformesDashboard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        if ($request->user()->hasRole('pasante') && DB::table('prealtas_personal')->where('user_id', $request->user()->id)->whereNull('completado_at')->exists()) {
            return to_route('mi-registro.create');
        }
        foreach (array_keys(config('access.roles')) as $role) {
            if ($request->user()->hasRole($role)) {
                return to_route($role.'.dashboard');
            }
        }

        return Inertia::render('role-dashboard', ['role' => null]);
    }

    public function administrador(Request $request, InformesDashboard $reports): Response
    {
        return Inertia::render('dashboard', ['informe' => $reports->data($request)]);
    }

    public function asesor(): Response
    {
        return Inertia::render('role-dashboard', ['role' => 'asesor']);
    }

    public function pasante(): Response
    {
        return Inertia::render('role-dashboard', ['role' => 'pasante']);
    }
}
