import { Button } from '@/components/ui/button';
import { Download, Eye } from 'lucide-react';

export default function FileActions({ href, name }: { href: string; name?: string }) {
    const preview = `${href}${href.includes('?') ? '&' : '?'}visualizar=1`;
    return (
        <div className="space-y-2">
            {name && <p className="text-sm break-all">{name}</p>}
            <div className="flex flex-wrap items-center gap-3">
                <Button asChild variant="outline">
                    <a
                        href={preview}
                        target="_blank"
                        rel="noopener noreferrer"
                        aria-label={name ? `Visualizar ${name} (nueva pestaña)` : 'Visualizar archivo (nueva pestaña)'}
                    >
                        <Eye className="size-4" />
                        Visualizar
                    </a>
                </Button>
                <a
                    href={href}
                    className="text-muted-foreground inline-flex items-center gap-1 text-sm underline underline-offset-4"
                    aria-label={name ? `Descargar ${name}` : 'Descargar archivo'}
                >
                    <Download className="size-3.5" />
                    Descargar
                </a>
            </div>
        </div>
    );
}
