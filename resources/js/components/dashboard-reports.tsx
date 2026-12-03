import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Link, useForm } from '@inertiajs/react';

type Point = { label: string; value: number };
export type DashboardReport = {
    desde: string;
    hasta: string;
    generado: string;
    promocion: string;
    personal: { total: number; activo: number; estados: Point[]; carreras: Point[] };
    expedientes: { con_archivos: number; sin_archivos: number; cobertura: Point[] };
    productividad: {
        registros: number;
        personas: number;
        base: number;
        porcentaje: number | null;
        estados: Point[];
        semanas: Point[];
        actividades: {
            actividad: string;
            carrera: string | null;
            promocion: string | null;
            unidad_medida: string | null;
            reportada: number;
            validada: number;
        }[];
    };
    incidencias: { total: number; estados: Point[]; tipos: Point[] };
    academico: { total: number; sin_entrega: number; estados: Point[] };
    correspondencia: { total: number; vencidos: number; estados: Point[] };
    institucional: { oficios: number; sin_destinatarios: number; prealtas: number; materiales: number };
};
const number = (value: number) => new Intl.NumberFormat('es-MX').format(value);

function Bars({
    title,
    description,
    data,
    denominator,
    href,
}: {
    title: string;
    description: string;
    data: Point[];
    denominator?: number;
    href?: string;
}) {
    const max = denominator ?? Math.max(...data.map((point) => point.value), 1);
    const total = data.reduce((sum, point) => sum + Number(point.value), 0);
    return (
        <article className="bg-card space-y-4 rounded-xl border p-5">
            <div className="flex items-start justify-between gap-3">
                <h3 className="font-semibold">{title}</h3>
                {href && (
                    <Link href={href} className="text-primary shrink-0 text-sm underline">
                        Consultar
                    </Link>
                )}
            </div>
            <p className="text-muted-foreground text-sm">{description}</p>
            {!total && <p className="text-muted-foreground rounded-lg border border-dashed p-3 text-sm">Sin registros para esta selección.</p>}
            {data.length > 0 && (
                <div className="max-h-80 space-y-4 overflow-y-auto pr-2" role="list" aria-label={title}>
                    {data.map((point) => (
                        <div key={point.label} role="listitem" className="space-y-1">
                            <div className="flex justify-between gap-3 text-sm">
                                <span>{point.label}</span>
                                <span className="shrink-0 font-semibold tabular-nums">
                                    {number(Number(point.value))}
                                    {denominator !== undefined && (
                                        <span className="text-muted-foreground font-normal">
                                            {' '}
                                            / {number(denominator)} ·{' '}
                                            {denominator ? `${((100 * Number(point.value)) / denominator).toFixed(1)}%` : 'Sin base'}
                                        </span>
                                    )}
                                </span>
                            </div>
                            <div className="bg-muted h-2.5 overflow-hidden rounded-full" aria-hidden="true">
                                <div
                                    className="bg-primary h-full rounded-full transition-all"
                                    style={{ width: `${max ? Math.min(100, (100 * Number(point.value)) / max) : 0}%` }}
                                />
                            </div>
                        </div>
                    ))}
                </div>
            )}
            <details className="text-sm">
                <summary className="cursor-pointer underline">Ver datos en tabla</summary>
                <table className="mt-3 w-full text-left">
                    <caption className="sr-only">{title}</caption>
                    <thead>
                        <tr>
                            <th className="py-2">Concepto</th>
                            <th className="py-2 text-right">Cantidad</th>
                        </tr>
                    </thead>
                    <tbody>
                        {data.map((point) => (
                            <tr key={point.label} className="border-t">
                                <td className="py-2">{point.label}</td>
                                <td className="text-right tabular-nums">{number(Number(point.value))}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </details>
        </article>
    );
}

export default function DashboardReports({ report: r }: { report: DashboardReport }) {
    const form = useForm({ desde: r.desde, hasta: r.hasta });
    const cards = [
        {
            label: 'Participaciones registradas',
            value: number(r.personal.total),
            note: `${number(r.personal.activo)} en formación y dentro de sus fechas al día de hoy.`,
            href: 'personal.index',
        },
        {
            label: 'Con archivos de expediente',
            value: `${number(r.expedientes.con_archivos)} / ${number(r.personal.total)}`,
            note: `${number(r.expedientes.sin_archivos)} sin ningún archivo vigente. No mide aprobación.`,
            href: 'expedientes.index',
        },
        {
            label: 'Participación en captura',
            value: r.productividad.porcentaje === null ? 'Sin base' : `${r.productividad.porcentaje}%`,
            note: `${number(r.productividad.personas)} de ${number(r.productividad.base)} participaciones con periodo de servicio que coincide con el rango registraron productividad.`,
            href: 'productividad.index',
        },
        {
            label: 'Trabajos académicos',
            value: number(r.academico.total),
            note: `${number(r.academico.sin_entrega)} participaciones sin entregas. Se cuenta solo la última versión de cada trabajo.`,
            href: 'academico.index',
        },
    ];
    return (
        <section className="space-y-6" aria-labelledby="reports-title">
            <div className="bg-card space-y-4 rounded-xl border p-5">
                <div className="flex flex-wrap justify-between gap-3">
                    <div>
                        <h2 id="reports-title" className="text-2xl font-semibold">
                            Informe de seguimiento
                        </h2>
                        <p className="text-primary mt-1 font-medium">{r.promocion}</p>
                    </div>
                    <p className="text-muted-foreground text-sm">Actualizado: {r.generado} · Ciudad de México</p>
                </div>
                <p className="text-muted-foreground text-sm">
                    Cambia la promoción desde el calendario del encabezado. El rango de fechas se aplica a productividad, incidencias y
                    correspondencia. Personal, expedientes y trabajos académicos muestran su estado actual.
                </p>
                <form
                    className="flex flex-wrap items-end gap-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.get(route('administrador.dashboard'), { preserveScroll: true });
                    }}
                >
                    <label className="space-y-1 text-sm">
                        <span>Desde</span>
                        <Input type="date" required value={form.data.desde} onChange={(e) => form.setData('desde', e.target.value)} />
                    </label>
                    <label className="space-y-1 text-sm">
                        <span>Hasta</span>
                        <Input type="date" required value={form.data.hasta} onChange={(e) => form.setData('hasta', e.target.value)} />
                    </label>
                    <Button disabled={form.processing}>{form.processing ? 'Consultando…' : 'Actualizar informe'}</Button>
                    <p className="text-muted-foreground text-xs">Máximo 366 días. Rango inicial: últimos 90 días.</p>
                    {Object.entries(form.errors).map(([key, error]) => (
                        <InputError key={key} message={error} />
                    ))}
                </form>
            </div>
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                {cards.map((card) => (
                    <Link
                        key={card.label}
                        href={route(card.href)}
                        className="bg-card hover:border-primary space-y-3 rounded-xl border p-5 transition-colors"
                    >
                        <h3 className="text-muted-foreground text-sm">{card.label}</h3>
                        <p className="text-3xl font-semibold tabular-nums">{card.value}</p>
                        <p className="text-muted-foreground text-xs leading-relaxed">{card.note}</p>
                    </Link>
                ))}
            </div>
            {r.personal.total === 0 && (
                <p role="status" className="rounded-xl border border-dashed p-5">
                    No hay participaciones registradas en esta selección. Elige otra promoción en el calendario o registra personal. No se generan
                    cifras de ejemplo.
                </p>
            )}
            <h3 className="text-lg font-semibold">Estado actual de la promoción seleccionada</h3>
            <div className="grid gap-5 lg:grid-cols-2">
                <Bars
                    title="Personal por carrera"
                    description="Una participación por registro de formación; utiliza el dato académico vigente más reciente. Una persona puede tener más de una participación."
                    data={r.personal.carreras}
                    href={route('personal.index')}
                />
                <Bars
                    title="Estado del personal"
                    description="Estado registrado actualmente. Incluye periodos futuros o concluidos si pertenecen a la selección del calendario."
                    data={r.personal.estados}
                />
                <Bars
                    title="Cobertura documental por concepto"
                    description="Participaciones con al menos un archivo vigente por concepto / total seleccionado. Vacaciones, comisiones e incidencias pueden no aplicar; ausencia de archivo no significa incumplimiento."
                    data={r.expedientes.cobertura}
                    denominator={r.personal.total}
                    href={route('expedientes.index')}
                />
                <Bars
                    title="Revisión académica"
                    description="Estado actual de la última versión de cada trabajo. Las correcciones anteriores no aumentan el total y no se presupone qué documentos debe entregar cada pasante."
                    data={r.academico.estados}
                    href={route('academico.index')}
                />
            </div>
            <h3 className="text-lg font-semibold">
                Movimiento entre {r.desde} y {r.hasta}
            </h3>
            <div className="grid gap-5 lg:grid-cols-2">
                <Bars
                    title="Registros de productividad por semana"
                    description="Número de capturas según la fecha de actividad, de lunes a domingo. Incluye «Sin actividad» y «No aplica». No suma cantidades de actividades diferentes ni representa cumplimiento de metas. Las semanas de los extremos pueden ser parciales."
                    data={r.productividad.semanas}
                    href={route('productividad.index')}
                />
                <Bars
                    title="Revisión de productividad"
                    description={`${number(r.productividad.registros)} registros del rango, clasificados por su estado actual de revisión.`}
                    data={r.productividad.estados}
                />
                <Bars
                    title="Incidencias por tipo"
                    description={`${number(r.incidencias.total)} incidencias cuya fecha de inicio cae dentro del rango. Describe los hechos registrados, no una clasificación del desempeño de los pasantes.`}
                    data={r.incidencias.tipos}
                    href={route('incidencias.index')}
                />
                <Bars
                    title="Seguimiento de incidencias"
                    description="Estado actual de las incidencias iniciadas en el rango; no es un historial del estado que tenían en esas fechas."
                    data={r.incidencias.estados}
                />
                <Bars
                    title="Correspondencia vinculada al personal"
                    description={`${number(r.correspondencia.total)} oficios con fecha de movimiento en el rango y al menos un destinatario de la selección. Cada oficio cuenta una vez. ${number(r.correspondencia.vencidos)} siguen abiertos, requieren respuesta y tienen fecha límite vencida al día de hoy.`}
                    data={r.correspondencia.estados}
                    href={route('correspondencia.index')}
                />
                <article className="bg-card space-y-4 rounded-xl border p-5">
                    <h3 className="font-semibold">Contexto institucional · todas las promociones</h3>
                    <p className="text-muted-foreground text-sm">Estos indicadores son globales y no cambian con la selección de promoción.</p>
                    <dl className="space-y-3 text-sm">
                        {[
                            ['Oficios con movimiento en el rango', r.institucional.oficios],
                            ['De ellos, sin destinatarios pasantes', r.institucional.sin_destinatarios],
                            ['Prealtas pendientes de completar, actualmente', r.institucional.prealtas],
                            ['Materiales de consulta registrados, actualmente', r.institucional.materiales],
                        ].map(([label, value]) => (
                            <div key={label} className="flex justify-between gap-4 border-b pb-2">
                                <dt>{label}</dt>
                                <dd className="font-semibold tabular-nums">{number(Number(value))}</dd>
                            </div>
                        ))}
                    </dl>
                    <p className="text-muted-foreground text-xs">Los materiales incluyen todos sus estados, no solo los publicados.</p>
                </article>
            </div>
            <article className="bg-card space-y-4 rounded-xl border p-5">
                <h3 className="font-semibold">Cantidades realizadas por actividad · rango seleccionado</h3>
                <p className="text-muted-foreground text-sm">
                    Reportada incluye todas las capturas de actividades realizadas; validada es la parte revisada favorablemente. Se mantienen
                    separadas las programaciones, carreras y medidas. No hay un total general ni un porcentaje de metas, porque el rango consultado
                    puede ser distinto del periodo de la meta.
                </p>
                {r.productividad.actividades.length ? (
                    <div className="max-h-96 overflow-auto">
                        <table className="w-full text-left text-sm">
                            <thead>
                                <tr>
                                    <th className="p-3">Actividad</th>
                                    <th className="p-3">Carrera / promoción</th>
                                    <th className="p-3">Medida</th>
                                    <th className="p-3 text-right">Reportada</th>
                                    <th className="p-3 text-right">Validada</th>
                                </tr>
                            </thead>
                            <tbody>
                                {r.productividad.actividades.map((item, index) => (
                                    <tr key={index} className="border-t">
                                        <td className="p-3">{item.actividad}</td>
                                        <td className="p-3">
                                            {item.carrera ?? 'Sin programación vinculada'}
                                            <div className="text-muted-foreground">{item.promocion}</div>
                                        </td>
                                        <td className="p-3">{item.unidad_medida || 'Cantidad de la actividad'}</td>
                                        <td className="p-3 text-right tabular-nums">{number(Number(item.reportada))}</td>
                                        <td className="p-3 text-right tabular-nums">{number(Number(item.validada))}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <p className="text-muted-foreground text-sm">No hay cantidades de actividades realizadas en este rango.</p>
                )}
            </article>
            <details className="text-muted-foreground rounded-xl border p-5 text-sm">
                <summary className="cursor-pointer font-medium">Cómo interpretar el informe</summary>
                <ul className="mt-3 list-disc space-y-2 pl-5">
                    <li>
                        Se excluyen registros eliminados y participaciones sin persona vigente. Los indicadores representan lo capturado en el
                        sistema.
                    </li>
                    <li>
                        Las cifras de personal cuentan participaciones, no personas únicas ni cuentas de usuario. Las prealtas no forman parte del
                        personal completo.
                    </li>
                    <li>
                        «Sin base» indica que no hay participaciones con fechas de servicio que coincidan con el rango. Cero registros no permite
                        afirmar que no se trabajó.
                    </li>
                    <li>
                        El porcentaje de captura utiliza participaciones con al menos un registro, independientemente de su revisión; no es una
                        calificación de productividad.
                    </li>
                    <li>Los enlaces abren los módulos de consulta. El rango de este informe no se transfiere a sus filtros.</li>
                </ul>
            </details>
        </section>
    );
}
