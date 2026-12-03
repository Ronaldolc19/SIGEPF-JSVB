import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';

type Preview = { token: string | null; total: number; validas: number; personas: { fila: number; nombre: string; correo: string }[] };
type Pending = { user_id: number; nombre: string; ap: string; am: string | null; correo: string; carrera: string; promocion: string };
type Props = { status?: string; pending: Pending[]; preview: Preview | null; rowErrors: { fila: number; campo: string; mensaje: string }[] };

function PendingRegistrations({ records }: { records: Pending[] }) {
    const [access, setAccess] = useState<{ email: string; url: string; minutes: number } | null>(null);
    const [busy, setBusy] = useState<number | null>(null);
    const [error, setError] = useState('');
    async function generate(person: Pending) {
        setBusy(person.user_id);
        setError('');
        setAccess(null);
        try {
            const token = document.cookie
                .split('; ')
                .find((cookie) => cookie.startsWith('XSRF-TOKEN='))
                ?.slice('XSRF-TOKEN='.length);
            const response = await fetch(route('personal.dataset.access', person.user_id), {
                method: 'POST',
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(token ?? '') },
            });
            if (!response.ok || response.redirected) throw new Error();
            setAccess({ ...(await response.json()), email: person.correo });
        } catch {
            setError('No se pudo generar el enlace. Recarga la página y vuelve a intentarlo.');
        } finally {
            setBusy(null);
        }
    }
    return (
        <section className="bg-card space-y-4 rounded-xl border p-5">
            <h2 className="text-lg font-semibold">Pendientes de completar ({records.length})</h2>
            <p className="text-muted-foreground text-sm">
                Entrega el enlace únicamente al titular del correo. Permite establecer su contraseña una sola vez; generar otro invalida el anterior.
                También puede usar «Olvidé mi contraseña» si el envío de correo está configurado.
            </p>
            <InputError message={error} />
            {access && (
                <div className="space-y-2 rounded-lg border p-4" role="status">
                    <label htmlFor="access-link">
                        Enlace para {access.email} · vence en {access.minutes} minutos
                    </label>
                    <Input id="access-link" readOnly value={access.url} onFocus={(event) => event.target.select()} />
                    <p className="text-sm">Copia el enlace y entrégalo por un canal privado. No se ha enviado ningún correo.</p>
                </div>
            )}
            <div className="overflow-x-auto">
                <table className="w-full text-left text-sm">
                    <thead>
                        <tr>
                            <th className="p-3">Pasante</th>
                            <th className="p-3">Carrera y promoción</th>
                            <th className="p-3">Acceso</th>
                        </tr>
                    </thead>
                    <tbody>
                        {records.map((person) => (
                            <tr key={person.user_id} className="border-t">
                                <td className="p-3">
                                    {person.ap} {person.am} {person.nombre}
                                    <div className="text-muted-foreground">{person.correo}</div>
                                </td>
                                <td className="p-3">
                                    {person.carrera}
                                    <div>{person.promocion}</div>
                                </td>
                                <td className="p-3">
                                    <Button variant="outline" disabled={busy !== null} onClick={() => generate(person)}>
                                        {busy === person.user_id ? 'Generando…' : 'Generar enlace de acceso'}
                                    </Button>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {records.length === 0 && <p>No hay prealtas pendientes.</p>}
        </section>
    );
}

function Confirm({ preview }: { preview: Preview }) {
    const form = useForm({ token: preview.token ?? '' });
    return (
        <form
            onSubmit={(event) => {
                event.preventDefault();
                form.post(route('personal.dataset.confirm'));
            }}
            className="space-y-3"
        >
            <p className="text-muted-foreground text-sm">
                La revisión vence en 20 minutos. Al confirmar se verifican nuevamente los datos y se guarda todo el lote junto.
            </p>
            <InputError message={form.errors.token} />
            <Button disabled={form.processing || !preview.token}>
                {form.processing ? 'Importando…' : `Confirmar importación de ${preview.total} personas`}
            </Button>
        </form>
    );
}

export default function PersonalDataset({ preview, rowErrors, pending, status }: Props) {
    const upload = useForm({ archivo: null as File | null });
    const [changed, setChanged] = useState(false);
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Personal en formación', href: route('personal.index') },
                { title: 'Agregar por dataset', href: route('personal.dataset') },
            ]}
        >
            <Head title="Importar personal desde Excel" />
            <div className="mx-auto w-full max-w-6xl space-y-6 p-5 md:p-8">
                {status && (
                    <p role="status" className="rounded-lg border p-4">
                        {status}
                    </p>
                )}
                <header>
                    <h1 className="text-2xl font-semibold">Agregar personal por dataset</h1>
                    <p className="text-muted-foreground mt-2">
                        Importa los datos básicos y crea las cuentas. Cada pasante completará su constancia desde su sesión.
                    </p>
                </header>
                <section className="bg-card space-y-4 rounded-xl border p-5">
                    <h2 className="text-lg font-semibold">1. Descarga y completa la plantilla</h2>
                    <p>
                        Usa una fila por persona nueva. Conserva las cabeceras y selecciona las opciones de los catálogos incluidos. Se admiten hasta
                        200 personas por archivo.
                    </p>
                    <Button asChild variant="outline">
                        <a href={route('personal.dataset.template')}>Descargar plantilla Excel</a>
                    </Button>
                    <p className="text-muted-foreground text-sm">
                        Solo nombre, apellido paterno, apellido materno (opcional), correo, CURP, carrera y promoción. Se asigna exclusivamente el rol
                        pasante con sus permisos actuales. Si el correo o la CURP ya existen, revisa el registro existente. Descarga esta nueva
                        versión: la plantilla anterior ya no es compatible.
                    </p>
                </section>
                <form
                    className="bg-card space-y-4 rounded-xl border p-5"
                    onSubmit={(event) => {
                        event.preventDefault();
                        upload.post(route('personal.dataset.preview'), { onSuccess: () => setChanged(false) });
                    }}
                >
                    <h2 className="text-lg font-semibold">2. Valida el archivo</h2>
                    <label className="block space-y-2">
                        <span>Plantilla completada (.xlsx, máximo 5 MB)</span>
                        <Input
                            type="file"
                            accept=".xlsx"
                            required
                            onChange={(event) => {
                                setChanged(true);
                                upload.setData('archivo', event.target.files?.[0] ?? null);
                                upload.clearErrors();
                            }}
                        />
                    </label>
                    <InputError message={upload.errors.archivo} />
                    <Button disabled={upload.processing || !upload.data.archivo}>{upload.processing ? 'Validando…' : 'Validar archivo'}</Button>
                    {upload.progress && <p role="status">Subiendo: {upload.progress.percentage}%</p>}
                </form>
                {!changed && preview && (
                    <section className="bg-card space-y-4 rounded-xl border p-5">
                        <h2 className="text-lg font-semibold">3. Revisa el resultado</h2>
                        <p role="status">
                            {preview.total} filas encontradas; {preview.validas} válidas. Todavía no se ha guardado ningún registro.
                        </p>
                        {rowErrors.length > 0 && (
                            <>
                                <p className="text-destructive">
                                    Corrige las filas indicadas y vuelve a subir el archivo. No se permite importar un lote con errores.
                                </p>
                                <div className="overflow-x-auto">
                                    <table className="w-full text-left text-sm">
                                        <thead>
                                            <tr>
                                                <th className="p-3">Fila Excel</th>
                                                <th className="p-3">Campo</th>
                                                <th className="p-3">Corrección necesaria</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {rowErrors.map((error, index) => (
                                                <tr key={index} className="border-t">
                                                    <td className="p-3">{error.fila}</td>
                                                    <td className="p-3">{error.campo}</td>
                                                    <td className="p-3">{error.mensaje}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </>
                        )}
                        {preview.personas.length > 0 && (
                            <div className="max-h-96 overflow-auto">
                                <table className="w-full text-left text-sm">
                                    <thead>
                                        <tr>
                                            <th className="p-3">Fila</th>
                                            <th className="p-3">Persona</th>
                                            <th className="p-3">Correo de acceso</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {preview.personas.map((person) => (
                                            <tr key={person.fila} className="border-t">
                                                <td className="p-3">{person.fila}</td>
                                                <td className="p-3">{person.nombre}</td>
                                                <td className="p-3">{person.correo}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                        {preview.token && <Confirm key={preview.token} preview={preview} />}
                    </section>
                )}
                <PendingRegistrations records={pending} />
                <Button variant="outline" asChild>
                    <Link href={route('personal.index')}>Volver a personal en formación</Link>
                </Button>
            </div>
        </AppLayout>
    );
}
