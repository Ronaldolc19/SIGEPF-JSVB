import AppLayoutTemplate from '@/layouts/app/app-sidebar-layout';
import { type BreadcrumbItem } from '@/types';
import { Link, usePage } from '@inertiajs/react';

interface AppLayoutProps {
    children: React.ReactNode;
    breadcrumbs?: BreadcrumbItem[];
}

export default function AppLayout({ children, breadcrumbs, ...props }: AppLayoutProps) {
    const { pendingRegistration } = usePage<{ pendingRegistration: boolean }>().props;
    return (
        <AppLayoutTemplate breadcrumbs={breadcrumbs} {...props}>
            {pendingRegistration && (
                <div className="bg-accent mx-5 mt-5 rounded-lg border p-4 text-sm" role="status">
                    Tu registro de formación está pendiente. Ten a la mano tu constancia de adscripción.{' '}
                    <Link className="font-semibold underline" href={route('mi-registro.create')}>
                        Completar mis datos
                    </Link>
                </div>
            )}
            {children}
        </AppLayoutTemplate>
    );
}
