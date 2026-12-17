import * as React from 'react';
import { SidebarInset, SidebarProvider } from '@/components/ui/sidebar';
import { Toaster } from '@/components/ui/sonner';
import { AppHeader } from '@/components/app-header';
import { AppSidebar } from '@/components/app-sidebar';
import { FlashMessages } from '@/components/flash-messages';

export function AppShell({ title, children }: { title: string; children: React.ReactNode }) {
    return (
        <>
            <Toaster position="top-right" richColors closeButton />
            <FlashMessages />
            <SidebarProvider>
                <AppSidebar />
                <SidebarInset className="min-w-0 bg-background">
                    <AppHeader title={title} />
                    <main className="motion-stagger mx-auto flex w-full max-w-[1600px] flex-1 flex-col gap-4 p-3 sm:gap-5 sm:p-5 md:gap-6 md:p-7 xl:p-8">
                        {children}
                    </main>
                </SidebarInset>
            </SidebarProvider>
        </>
    );
}
