import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { AppSidebar } from '@/components/app-sidebar';
import { AppTopbar } from '@/components/app-topbar';
import { SidebarInset, SidebarProvider } from '@/components/ui/sidebar';

export default function AppLayout({ children }: { children: ReactNode }) {
    const { props, component } = usePage();

    return (
        <SidebarProvider defaultOpen={props.sidebarOpen}>
            <AppSidebar />
            <SidebarInset className="min-w-0 overflow-x-clip">
                <AppTopbar />
                <div
                    key={component}
                    className="flex flex-1 flex-col motion-safe:animate-enter"
                >
                    {children}
                </div>
            </SidebarInset>
        </SidebarProvider>
    );
}
