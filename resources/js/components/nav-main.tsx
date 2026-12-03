import { Dock, DockIcon, DockItem, DockLabel } from '@/components/ui/dock';
import { SidebarGroup, SidebarGroupLabel, SidebarMenu, SidebarMenuButton, SidebarMenuItem, useSidebar } from '@/components/ui/sidebar';
import { type NavItem } from '@/types';
import { Link, usePage } from '@inertiajs/react';

export function NavMain({ items = [], label = 'Mi espacio' }: { items: NavItem[]; label?: string }) {
    const page = usePage();
    const { setOpenMobile, isMobile, state } = useSidebar();
    return (
        <SidebarGroup className="px-2 py-0">
            <SidebarGroupLabel>{label}</SidebarGroupLabel>
            <Dock disabled={isMobile} collapsed={state === 'collapsed'}>
                <SidebarMenu className="gap-1.5">
                    {items.map((item) => (
                        <SidebarMenuItem key={item.title}>
                            <DockItem>
                                <SidebarMenuButton
                                    asChild
                                    tooltip={item.title}
                                    className="data-[active=true]:bg-primary data-[active=true]:text-primary-foreground h-11 gap-3 rounded-xl group-data-[collapsible=icon]:p-1!"
                                    isActive={
                                        new URL(item.url, 'http://localhost').pathname === page.url.split('?')[0] ||
                                        page.url.split('?')[0].startsWith(new URL(item.url, 'http://localhost').pathname + '/')
                                    }
                                >
                                    <Link
                                        href={item.url}
                                        aria-label={item.title}
                                        prefetch
                                        onClick={() => setOpenMobile(false)}
                                        aria-current={new URL(item.url, 'http://localhost').pathname === page.url.split('?')[0] ? 'page' : undefined}
                                    >
                                        {item.icon && (
                                            <DockIcon>
                                                <item.icon />
                                            </DockIcon>
                                        )}
                                        <DockLabel>{item.title}</DockLabel>
                                    </Link>
                                </SidebarMenuButton>
                            </DockItem>
                        </SidebarMenuItem>
                    ))}
                </SidebarMenu>
            </Dock>
        </SidebarGroup>
    );
}
