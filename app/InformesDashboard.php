<?php

namespace App;

use App\Models\PersonalFormacion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InformesDashboard
{
    /** @return array<string, mixed> */
    public function data(Request $request): array
    {
        abort_unless($request->user()->hasRole('administrador'), 403);
        $today = CarbonImmutable::now('America/Mexico_City')->startOfDay();
        $filters = $request->validate([
            'desde' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$today->toDateString()],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$today->toDateString()],
        ]);
        $end = CarbonImmutable::parse($filters['hasta'] ?? $today->toDateString());
        $start = CarbonImmutable::parse($filters['desde'] ?? $end->subDays(89)->toDateString());
        if ($end->lt($start) || $start->diffInDays($end) > 365) {
            throw ValidationException::withMessages(['desde' => 'Elige un rango ordenado de hasta 366 días.']);
        }
        $from = $start->toDateString();
        $to = $end->toDateString();
        $people = PersonalFormacion::query()->whereHas('persona');
        Promociones::filter($request, $people);
        $ids = (clone $people)->select('id_personal');
        $base = DB::table('personal_formacion as p')->whereIn('p.id_personal', $ids);
        $total = (clone $base)->count();
        $active = (clone $base)->where('p.estado', 'En formacion')->where('p.fecha_ingreso', '<=', $today->toDateString())
            ->where(fn (Builder $q): Builder => $q->whereNull('p.fecha_termino')->orWhere('p.fecha_termino', '>=', $today->toDateString()))->count();
        $academic = DB::table('datos_academicos')->whereNull('deleted_at')->select('id_personal')->selectRaw('MAX(id_dat_academico) as ultimo')->groupBy('id_personal');
        $careers = (clone $base)->leftJoinSub($academic, 'a', 'a.id_personal', '=', 'p.id_personal')
            ->leftJoin('datos_academicos as d', 'd.id_dat_academico', '=', 'a.ultimo')->leftJoin('carreras as c', 'c.id_carrera', '=', 'd.id_carrera');
        $documents = DB::table('documentos_expediente as d')->whereIn('d.id_personal', $ids)->whereExists(fn (Builder $q): Builder => $q
            ->selectRaw('1')->from('archivos_expediente as f')->whereColumn('f.id_documento_expediente', 'd.id_documento_expediente')->whereNull('f.deleted_at'));
        $withFiles = (clone $documents)->distinct()->count('d.id_personal');
        $coverage = DB::table('tipos_expediente as t')->leftJoinSub(
            (clone $documents)->select('d.id_tipo_expediente')->selectRaw('COUNT(DISTINCT d.id_personal) as cantidad')->groupBy('d.id_tipo_expediente'),
            'x', 'x.id_tipo_expediente', '=', 't.id_tipo_expediente'
        )->orderBy('t.id_tipo_expediente')->get(['t.nombre as label', DB::raw('COALESCE(x.cantidad, 0) as value')]);
        $production = DB::table('productividad as r')->whereIn('r.id_personal', $ids)->whereNull('r.deleted_at')->whereBetween('r.fecha_actividad', [$from, $to]);
        $eligible = (clone $base)->where('p.fecha_ingreso', '<=', $to)->where(fn (Builder $q): Builder => $q->whereNull('p.fecha_termino')->orWhere('p.fecha_termino', '>=', $from));
        $eligibleCount = (clone $eligible)->count();
        $reporters = (clone $production)->whereIn('r.id_personal', $eligible->select('p.id_personal'))->distinct()->count('r.id_personal');
        $daily = (clone $production)->select('r.fecha_actividad')->selectRaw('COUNT(*) as cantidad')->groupBy('r.fecha_actividad')->get();
        $activities = (clone $production)->where('r.resultado', 'Realizada')
            ->join('tipos_consultas as t', 't.id_tipo_consulta', '=', 'r.id_tipo_consulta')
            ->leftJoin('programacion_productividad as pp', 'pp.id_programacion', '=', 'r.id_programacion')
            ->leftJoin('carreras as c', 'c.id_carrera', '=', 'pp.id_carrera')
            ->leftJoin('promociones as pr', 'pr.id_promocion', '=', 'pp.id_promocion')
            ->selectRaw("COALESCE(r.actividad_snapshot, pp.actividad, t.nombre) as actividad, c.nombre as carrera, pr.nombre as promocion, pp.unidad_medida, SUM(r.num_actividades) as reportada, SUM(CASE WHEN r.estado = 'Validada' THEN r.num_actividades ELSE 0 END) as validada")
            ->groupBy('r.id_programacion', 'r.id_tipo_consulta', 'c.nombre', 'pr.nombre', 'pp.unidad_medida')
            ->groupByRaw('COALESCE(r.actividad_snapshot, pp.actividad, t.nombre)')->orderBy('c.nombre')->orderBy('actividad')->get();
        $weeks = [];
        for ($week = $start->startOfWeek(); $week->lte($end); $week = $week->addWeek()) {
            $key = $week->toDateString();
            $weeks[$key] = ['label' => $week->max($start)->format('d/m/Y').' – '.$week->endOfWeek()->min($end)->format('d/m/Y'), 'value' => 0];
        }
        foreach ($daily as $day) {
            $key = CarbonImmutable::parse($day->fecha_actividad)->startOfWeek()->toDateString();
            $weeks[$key]['value'] += (int) $day->cantidad;
        }
        $incidents = DB::table('incidencias as i')->whereIn('i.id_personal', $ids)->whereNull('i.deleted_at')->whereBetween('i.fecha_hecho', [$from, $to]);
        $research = DB::table('documentos_investigacion as d')->whereIn('d.id_personal', $ids)->whereNull('d.deleted_at')
            ->whereNotExists(fn (Builder $q): Builder => $q->selectRaw('1')->from('documentos_investigacion as n')->whereColumn('n.id_documento_anterior', 'd.id_documento'));
        $researchPeople = (clone $research)->distinct()->count('d.id_personal');
        $mail = DB::table('correspondencia as c')->whereNull('c.deleted_at')->whereBetween('c.fecha_movimiento', [$from, $to]);
        $linkedMail = (clone $mail)->whereExists(fn (Builder $q): Builder => $q->selectRaw('1')->from('destinatarios_correspondencia as d')
            ->whereColumn('d.id_correspondencia', 'c.id_correspondencia')->whereIn('d.id_personal', $ids));

        return [
            'desde' => $from, 'hasta' => $to, 'generado' => CarbonImmutable::now('America/Mexico_City')->format('d/m/Y H:i'),
            'promocion' => Promociones::calendar($request)['label'],
            'personal' => ['total' => $total, 'activo' => $active, 'estados' => $this->groups(clone $base, 'p.estado'),
                'carreras' => $this->groups($careers, "COALESCE(c.nombre, 'Sin carrera registrada')")],
            'expedientes' => ['con_archivos' => $withFiles, 'sin_archivos' => $total - $withFiles, 'cobertura' => $coverage],
            'productividad' => ['registros' => (clone $production)->count(), 'personas' => $reporters, 'base' => $eligibleCount,
                'porcentaje' => $eligibleCount ? round(100 * $reporters / $eligibleCount, 1) : null,
                'estados' => $this->groups(clone $production, 'r.estado'), 'semanas' => array_values($weeks), 'actividades' => $activities],
            'incidencias' => ['total' => (clone $incidents)->count(), 'estados' => $this->groups(clone $incidents, 'i.estado'),
                'tipos' => $this->groups($incidents->join('tipos_incidencias as t', 't.id_tipo_incidencia', '=', 'i.id_tipo_incidencia'), 't.nombre')],
            'academico' => ['total' => (clone $research)->count(), 'sin_entrega' => $total - $researchPeople, 'estados' => $this->groups($research, 'd.estado')],
            'correspondencia' => ['total' => (clone $linkedMail)->count(), 'estados' => $this->groups(clone $linkedMail, 'c.estado'),
                'vencidos' => (clone $linkedMail)->where('c.estado', 'En seguimiento')->where('c.requiere_respuesta', true)->where('c.fecha_limite', '<', $today->toDateString())->count()],
            'institucional' => ['oficios' => (clone $mail)->count(),
                'sin_destinatarios' => (clone $mail)->whereNotExists(fn (Builder $q): Builder => $q->selectRaw('1')->from('destinatarios_correspondencia as d')->whereColumn('d.id_correspondencia', 'c.id_correspondencia'))->count(),
                'prealtas' => DB::table('prealtas_personal')->whereNull('completado_at')->count(),
                'materiales' => DB::table('materiales_consultas')->whereNull('deleted_at')->count()],
        ];
    }

    /** @return list<array{label: string, value: int}> */
    private function groups(Builder $query, string $column): array
    {
        return $query->selectRaw($column.' as label, COUNT(*) as cantidad')->groupByRaw($column)->orderByDesc('cantidad')->orderBy('label')
            ->get()->map(fn (object $row): array => ['label' => $row->label ?? 'Sin estado', 'value' => (int) $row->cantidad])->all();
    }
}
