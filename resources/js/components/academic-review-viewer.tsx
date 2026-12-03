import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useForm } from '@inertiajs/react';
import { useState } from 'react';

type Version = { id_documento: number; version: number; revision: number; nombre_archivo: string; estado: string };
export type AcademicComment = {
    id_comentario: number;
    id_documento: number;
    pagina: number | null;
    apartado: string;
    valoracion: string;
    fragmento: string | null;
    comentario: string;
    revisor: string;
    created_at: string;
};

const guides = {
    informe: [
        ['Introducción y propósito', 'Explica el contexto del servicio, la unidad y el propósito del informe.'],
        ['Objetivos', 'Comprueba que los objetivos sean claros y correspondan a las actividades descritas.'],
        [
            'Actividades, metas y resultados',
            'Revisa cantidades, porcentajes y coherencia de las tablas. Distingue las metas de la unidad de la aportación del pasante.',
        ],
        ['Descripción de actividades', 'Verifica qué hizo el pasante, cómo participó y cómo explica las actividades no realizadas.'],
        ['Experiencia y aprendizajes', 'Revisa la relación entre experiencias y competencias adquiridas.'],
        ['Conclusiones', 'Comprueba que se apoyen en los objetivos y resultados presentados.'],
        ['Recomendaciones', 'Revisa que sean concretas y estén relacionadas con necesidades identificadas.'],
        ['Evidencias', 'Comprueba su relación con las actividades y que no expongan datos personales de pacientes.'],
    ],
    protocolo: [
        ['Planteamiento del problema', 'Revisa la delimitación del problema y su contexto.'],
        ['Justificación', 'Revisa la pertinencia y el propósito de la investigación.'],
        ['Objetivos', 'Verifica claridad y correspondencia con el problema.'],
        ['Antecedentes y referencias', 'Revisa el sustento del trabajo y la identificación de sus fuentes.'],
        ['Metodología', 'Revisa la coherencia entre objetivos, procedimientos y análisis propuesto.'],
        ['Consideraciones éticas', 'Revisa el manejo de información y los requisitos institucionales aplicables.'],
        ['Cronograma', 'Revisa que las actividades y plazos sean viables.'],
    ],
};

function CommentForm({ version }: { version: Version }) {
    const form = useForm({ pagina: '', apartado: '', valoracion: 'Requiere corrección', fragmento: '', comentario: '', revision: version.revision });
    const [guide, setGuide] = useState<'informe' | 'protocolo'>('informe');
    const hint = guides[guide].find(([label]) => label === form.data.apartado)?.[1];
    return (
        <form
            className="space-y-4 rounded-lg border p-4"
            onSubmit={(event) => {
                event.preventDefault();
                form.post(route('academico.comment', version.id_documento), { preserveScroll: true });
            }}
        >
            <h3 className="font-semibold">Agregar comentario a la versión {version.version}</h3>
            <p className="text-muted-foreground text-sm">
                Se publica al guardar. La decisión de aprobar o solicitar correcciones se registra al finalizar la revisión.
            </p>
            <label className="block space-y-1">
                <span>Guía de apartados</span>
                <select
                    className="bg-background w-full rounded-md border p-2"
                    value={guide}
                    onChange={(e) => setGuide(e.target.value as typeof guide)}
                >
                    <option value="informe">Informe final</option>
                    <option value="protocolo">Protocolo de investigación</option>
                </select>
            </label>
            <p className="text-muted-foreground text-xs">
                Guía orientativa, no una rúbrica oficial. El informe toma como referencia los apartados del ejemplo proporcionado; la guía de
                protocolo es una propuesta general.
            </p>
            <label className="block space-y-1">
                <span>Apartado *</span>
                <Input
                    required
                    maxLength={150}
                    list="academic-sections"
                    value={form.data.apartado}
                    onChange={(e) => form.setData('apartado', e.target.value)}
                    placeholder="Selecciona o escribe un apartado"
                />
                <datalist id="academic-sections">
                    {guides[guide].map(([label]) => (
                        <option key={label} value={label} />
                    ))}
                </datalist>
            </label>
            {hint && <p className="text-muted-foreground text-sm">{hint}</p>}
            <label className="block space-y-1">
                <span>Página del PDF (opcional)</span>
                <Input type="number" min={1} max={10000} value={form.data.pagina} onChange={(e) => form.setData('pagina', e.target.value)} />
                <span className="text-muted-foreground text-xs">
                    Cuenta desde la primera hoja del archivo, incluida la portada. Comprueba el número en el visor.
                </span>
            </label>
            <label className="block space-y-1">
                <span>Valoración *</span>
                <select
                    className="bg-background w-full rounded-md border p-2"
                    value={form.data.valoracion}
                    onChange={(e) => form.setData('valoracion', e.target.value)}
                >
                    <option>Requiere corrección</option>
                    <option>Sugerencia</option>
                    <option>Cumple</option>
                </select>
            </label>
            <label className="block space-y-1">
                <span>Fragmento o referencia (opcional)</span>
                <textarea
                    className="bg-background w-full rounded-md border p-2"
                    rows={2}
                    maxLength={1000}
                    value={form.data.fragmento}
                    onChange={(e) => form.setData('fragmento', e.target.value)}
                    placeholder="Copia el texto o identifica la tabla, figura o párrafo."
                />
            </label>
            <label className="block space-y-1">
                <span>Comentario *</span>
                <textarea
                    required
                    className="bg-background w-full rounded-md border p-2"
                    rows={4}
                    maxLength={3000}
                    value={form.data.comentario}
                    onChange={(e) => form.setData('comentario', e.target.value)}
                    placeholder="Indica qué revisar y cómo mejorar este apartado."
                />
            </label>
            {Object.entries(form.errors).map(([key, error]) => (
                <InputError key={key} message={error} />
            ))}
            <Button disabled={form.processing}>{form.processing ? 'Guardando…' : 'Publicar comentario'}</Button>
        </form>
    );
}

export default function AcademicReviewViewer({
    versions,
    comments,
    canReview,
}: {
    versions: Version[];
    comments: AcademicComment[];
    canReview: boolean;
}) {
    const [selected, setSelected] = useState(versions[0].id_documento);
    const [page, setPage] = useState(1);
    const [jump, setJump] = useState(0);
    const version = versions.find((v) => v.id_documento === selected) ?? versions[0];
    const visible = comments.filter((c) => c.id_documento === version.id_documento);
    const url = route('academico.download', { id_documento: version.id_documento, visualizar: 1 });
    return (
        <section className="space-y-4" aria-label="Archivo y comentarios">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="text-xl font-semibold">Archivo y comentarios</h2>
                <label className="flex items-center gap-2">
                    Versión
                    <select
                        className="bg-background rounded-md border p-2"
                        value={version.id_documento}
                        onChange={(e) => {
                            setSelected(Number(e.target.value));
                            setPage(1);
                        }}
                    >
                        {versions.map((v) => (
                            <option key={v.id_documento} value={v.id_documento}>
                                {v.version} · {v.estado}
                            </option>
                        ))}
                    </select>
                </label>
            </div>
            <p className="text-muted-foreground text-sm">
                Los comentarios se conservan junto a la versión revisada dentro del sistema. El PDF original no se modifica y su descarga no incluye
                estos comentarios.
            </p>
            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1.5fr)_minmax(320px,1fr)]">
                <div className="space-y-3 xl:sticky xl:top-5">
                    <iframe
                        key={`${version.id_documento}-${page}-${jump}`}
                        title={`Documento PDF, versión ${version.version}`}
                        src={`${url}#page=${page}`}
                        className="h-[70vh] min-h-96 w-full rounded-lg border bg-white"
                    />
                    <p className="text-muted-foreground text-xs">
                        Si tu navegador no muestra el PDF o no salta a la página, abre el original y busca la página indicada. Los comentarios
                        permanecen en este panel.
                    </p>
                    <a className="text-sm underline" href={`${url}#page=${page}`} target="_blank" rel="noopener noreferrer">
                        Abrir PDF original en otra pestaña
                    </a>
                </div>
                <aside className="space-y-4" aria-label="Comentarios de la versión seleccionada">
                    <h3 className="font-semibold">
                        {visible.length} comentarios · versión {version.version}
                    </h3>
                    {visible.length === 0 && (
                        <p className="text-muted-foreground text-sm">Todavía no hay comentarios por apartado en esta versión.</p>
                    )}
                    {visible.map((c) => (
                        <article key={c.id_comentario} className="space-y-3 rounded-lg border p-4">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h4 className="font-semibold">{c.apartado}</h4>
                                <span className="bg-muted rounded-md px-2 py-1 text-xs">{c.valoracion}</span>
                            </div>
                            {c.pagina ? (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() => {
                                        setPage(c.pagina!);
                                        setJump((value) => value + 1);
                                    }}
                                >
                                    Ver página {c.pagina}
                                </Button>
                            ) : (
                                <p className="text-muted-foreground text-xs">Observación general del apartado</p>
                            )}
                            {c.fragmento && (
                                <blockquote className="text-muted-foreground border-l-2 pl-3 text-sm whitespace-pre-wrap">{c.fragmento}</blockquote>
                            )}
                            <p className="text-sm whitespace-pre-wrap">{c.comentario}</p>
                            <p className="text-muted-foreground text-xs">
                                {c.revisor} · {c.created_at}
                            </p>
                        </article>
                    ))}
                    {canReview && version.id_documento === versions[0].id_documento && (
                        <CommentForm key={`${version.id_documento}-${version.revision}`} version={version} />
                    )}
                </aside>
            </div>
        </section>
    );
}
