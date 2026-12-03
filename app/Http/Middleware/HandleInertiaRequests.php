<?php

namespace App\Http\Middleware;

use App\Models\PersonalFormacion;
use App\Promociones;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        return array_merge(parent::share($request), [
            ...parent::share($request),
            'name' => config('app.name'),
            'pendingRegistration' => fn (): bool => $request->user()?->hasRole('pasante')
                && DB::table('prealtas_personal')->where('user_id', $request->user()->id)->whereNull('completado_at')->exists(),
            'promotionCalendar' => fn (): ?array => Promociones::calendar($request),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            'auth' => [
                'user' => $request->user(),
                'roles' => $request->user()?->roles()->pluck('codigo')->all() ?? [],
                'canViewPersonal' => $request->user()?->can('viewAny', PersonalFormacion::class) ?? false,
                'modulesByRole' => $request->user()?->modulesByRole() ?? [],
            ],
        ]);
    }
}
