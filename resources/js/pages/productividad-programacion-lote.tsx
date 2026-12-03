import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Head, Link, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';

type Row = { key: number; nombre: string; meta_unidad: string };
type Group = { key: number; id: string; nombre: string; filas: Row[] };
type Props = {
    promociones: { id_promocion: number; nombre: string; fecha_inicio: string; fecha_fin: string }[];
    carreras: { id_promocion: number; id_carrera: number; nombre: string }[];
    categorias: { id_categoria_productividad: number; id_carrera: number | null; nombre: string }[];
};
export default function ProgramacionLote({ promociones, carreras, categorias }: Props) {
    const form = useForm({ id_promocion: '', id_carrera: '', grupos: [] as Group[] });
    const nextKey = useRef(0);
    const [categoryName, setCategoryName] = useState('');
    const [count, setCount] = useState(1);
    const errors = form.errors as Record<string, string>;
    const selectClass = 'bg-background mt-1 block w-full rounded-md border p-2';
    const total = form.data.grupos.reduce((sum, group) => sum + group.filas.length, 0);
    const promotion = promociones.find((p) => String(p.id_promocion) === form.data.id_promocion);
    function updateGroup(key: number, filas: Row[]) {
        form.setData(
            'grupos',
            form.data.grupos.map((g) => (g.key === key ? { ...g, filas } : g)),
        );
        form.clearErrors();
    }
    function canChange() {
        return !total || window.confirm('Cambiar la selección limpiará las actividades sin guardar. ¿Continuar?');
    }
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Programación de productividad', href: route('productividad.programacion.index') },
                { title: 'Registrar actividades', href: '#' },
            ]}
        >
            <Head title="Programar actividades por carrera" />
            <form
                className="mx-auto w-full max-w-6xl space-y-6 p-6"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.transform((data) => ({
                        id_promocion: data.id_promocion,
                        id_carrera: data.id_carrera,
                        actividades: data.grupos.flatMap((g) =>
                            g.filas.map((r) => ({
                                nombre: r.nombre,
                                id_categoria_productividad: g.id,
                                categoria_nombre: g.id ? '' : g.nombre,
                                meta_unidad: r.meta_unidad,
                            })),
                        ),
                    }));
                    form.post(route('productividad.programacion.batch'));
                }}
            >
                <header>
                    <h1 className="text-2xl font-semibold">Programar actividades por carrera</h1>
                    <p className="text-muted-foreground mt-2">Selecciona la carrera y registra sus actividades por categoría en un solo envío.</p>
                </header>
                <fieldset className="grid gap-4 rounded-xl border p-5 sm:grid-cols-2">
                    <legend className="px-2 font-semibold">Promoción y carrera</legend>
                    <label>
                        Promoción *
                        <select
                            required
                            className={selectClass}
                            value={form.data.id_promocion}
                            onChange={(e) => {
                                if (!canChange()) return;
                                form.setData({ ...form.data, id_promocion: e.target.value, id_carrera: '', grupos: [] });
                                setCategoryName('');
                                form.clearErrors();
                            }}
                        >
                            <option value="">Seleccionar</option>
                            {promociones.map((p) => (
                                <option key={p.id_promocion} value={p.id_promocion}>
                                    {p.nombre}
                                </option>
                            ))}
                        </select>
                        <InputError message={errors.id_promocion} />
                    </label>
                    <label>
                        Carrera *
                        <select
                            required
                            disabled={!promotion}
                            className={selectClass}
                            value={form.data.id_carrera}
                            onChange={(e) => {
                                if (!canChange()) return;
                                form.setData({
                                    ...form.data,
                                    id_carrera: e.target.value,
                                    grupos: categorias
                                        .filter((c) => String(c.id_carrera) === e.target.value)
                                        .map((c) => ({
                                            key: nextKey.current++,
                                            id: String(c.id_categoria_productividad),
                                            nombre: c.nombre,
                                            filas: [],
                                        })),
                                });
                                setCategoryName('');
                                form.clearErrors();
                            }}
                        >
                            <option value="">Seleccionar</option>
                            {carreras
                                .filter((c) => String(c.id_promocion) === form.data.id_promocion)
                                .map((c) => (
                                    <option key={c.id_carrera} value={c.id_carrera}>
                                        {c.nombre}
                                    </option>
                                ))}
                        </select>
                        <InputError message={errors.id_carrera} />
                    </label>
                    <div>
                        <p className="font-medium">Periodo de la promoción</p>
                        <p className="text-muted-foreground mt-2">
                            {promotion ? `${promotion.fecha_inicio} — ${promotion.fecha_fin}` : 'Selecciona una promoción.'}
                        </p>
                        <p className="text-muted-foreground text-sm">Estas fechas se aplican automáticamente a todas las actividades.</p>
                    </div>
                </fieldset>
                {form.data.id_carrera && (
                    <div className="flex flex-wrap items-end gap-3 rounded-xl border p-5">
                        <label className="min-w-56 flex-1">
                            Nueva categoría para esta carrera
                            <Input
                                maxLength={150}
                                value={categoryName}
                                onChange={(e) => setCategoryName(e.target.value)}
                                placeholder="Ej. Detecciones"
                            />
                        </label>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={
                                !categoryName.trim() ||
                                form.data.grupos.some((g) => g.nombre.toLocaleLowerCase() === categoryName.trim().toLocaleLowerCase())
                            }
                            onClick={() => {
                                form.setData('grupos', [
                                    ...form.data.grupos,
                                    { key: nextKey.current++, id: '', nombre: categoryName.trim(), filas: [] },
                                ]);
                                setCategoryName('');
                            }}
                        >
                            + Agregar categoría
                        </Button>
                        <label>
                            Filas por añadir
                            <Input
                                type="number"
                                min={1}
                                max={50}
                                step={1}
                                value={count}
                                onChange={(e) => setCount(Math.max(1, Math.min(50, Math.floor(Number(e.target.value) || 1))))}
                            />
                        </label>
                    </div>
                )}
                {!form.data.grupos.length && (
                    <p className="text-muted-foreground rounded-lg border p-5">
                        {form.data.id_carrera
                            ? 'Esta carrera aún no tiene categorías. Agrega la primera para registrar sus actividades.'
                            : 'Selecciona una carrera para ver sus categorías.'}
                    </p>
                )}
                {form.data.grupos.map((g, gi) => (
                    <fieldset className="space-y-4 rounded-xl border p-5" key={g.key}>
                        <legend className="px-2 text-lg font-semibold">{g.nombre}</legend>
                        {g.filas.map((r, ri) => {
                            const index = form.data.grupos.slice(0, gi).reduce((sum, group) => sum + group.filas.length, 0) + ri;
                            const update = (values: Partial<Row>) =>
                                updateGroup(
                                    g.key,
                                    g.filas.map((row) => (row.key === r.key ? { ...row, ...values } : row)),
                                );
                            return (
                                <div className="bg-muted/30 space-y-3 rounded-lg p-4" key={r.key}>
                                    <div className="flex justify-between gap-3">
                                        <h3 className="font-medium">Actividad {index + 1}</h3>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            onClick={() =>
                                                updateGroup(
                                                    g.key,
                                                    g.filas.filter((row) => row.key !== r.key),
                                                )
                                            }
                                        >
                                            Quitar fila
                                        </Button>
                                    </div>
                                    <div className="grid gap-4 md:grid-cols-2">
                                        <label>
                                            Nombre de la actividad *
                                            <Input required maxLength={255} value={r.nombre} onChange={(e) => update({ nombre: e.target.value })} />
                                        </label>
                                        <label>
                                            Meta para la promoción
                                            <Input
                                                type="number"
                                                min={0}
                                                max={100000000}
                                                step={1}
                                                placeholder="Sin definir"
                                                value={r.meta_unidad}
                                                onChange={(e) => update({ meta_unidad: e.target.value })}
                                            />
                                        </label>
                                    </div>
                                    {Object.entries(errors)
                                        .filter(([key]) => key.startsWith(`actividades.${index}.`))
                                        .map(([key, error]) => (
                                            <InputError key={key} message={error} />
                                        ))}
                                </div>
                            );
                        })}
                        <Button
                            type="button"
                            variant="outline"
                            disabled={total >= 50}
                            onClick={() =>
                                updateGroup(g.key, [
                                    ...g.filas,
                                    ...Array.from({ length: Math.min(count, 50 - total) }, () => ({
                                        key: nextKey.current++,
                                        nombre: '',
                                        meta_unidad: '',
                                    })),
                                ])
                            }
                        >
                            + Agregar {count === 1 ? 'actividad' : `${count} actividades`}
                        </Button>
                    </fieldset>
                ))}
                <p className="text-muted-foreground text-sm">
                    Las categorías nuevas se guardan junto con sus actividades. Puedes guardar hasta 50 actividades por envío. La meta corresponde a
                    la carrera durante toda la promoción; las metas individuales se definen por separado. Una meta vacía significa sin definir.
                </p>
                <InputError message={errors.actividades} />
                {!!Object.keys(errors).length && (
                    <p role="alert" className="text-destructive">
                        Revisa los campos señalados. No se guardó ninguna actividad del lote.
                    </p>
                )}
                <div className="flex flex-wrap gap-3">
                    <Button disabled={form.processing || !total}>{form.processing ? 'Guardando…' : `Guardar ${total} actividades`}</Button>
                    <Button variant="outline" asChild>
                        <Link href={route('productividad.programacion.index')}>Cancelar</Link>
                    </Button>
                </div>
            </form>
        </AppLayout>
    );
}
