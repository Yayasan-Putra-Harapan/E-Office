import * as React from 'react';
import { Link, usePage } from '@inertiajs/react';
import { Archive, ChevronDown, ClipboardList, FileSignature, FileText, Inbox, LayoutDashboard, Send, Settings, Tags, Users } from 'lucide-react';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupContent,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
    SidebarRail,
} from '@/components/ui/sidebar';
import type { SharedProps } from '@/types';

interface NavItem {
    title: string;
    url: string;
    icon: React.ComponentType<{ className?: string }>;
    roles?: string[];
    foundationOnly?: boolean;
    children?: NavItem[];
}

const groups: { label: string; items: NavItem[] }[] = [
    {
        label: 'Utama',
        items: [
            { title: 'Dashboard', url: '/dashboard', icon: LayoutDashboard },
        ],
    },
    {
        label: 'Persuratan & Dokumen',
        items: [
            { title: 'Pengajuan Dokumen', url: '/pengajuan', icon: ClipboardList },
            { title: 'Surat Masuk', url: '/surat-masuk', icon: Inbox },
            { title: 'Surat Keluar', url: '/surat-keluar', icon: Send },
            { title: 'SK', url: '/sk', icon: FileSignature, roles: ['admin', 'pimpinan'], foundationOnly: true },
            {
                title: 'Kontrak Guru',
                url: '/kontrak-guru',
                icon: FileSignature,
                roles: ['admin', 'pimpinan'],
                foundationOnly: true,
            },
            { title: 'Arsip', url: '/arsip', icon: Archive },
        ],
    },
    {
        label: 'Pengaturan',
        items: [
            {
                title: 'Manajemen Surat',
                url: '/klasifikasi',
                icon: Settings,
                children: [
                    { title: 'Klasifikasi Surat', url: '/klasifikasi', icon: Tags },
                    { title: 'Template Surat', url: '/template-surat', icon: FileText, roles: ['admin'] },
                    { title: 'Kop Surat', url: '/pengaturan', icon: Settings, roles: ['admin'] },
                ],
            },
            { title: 'Pengguna', url: '/users', icon: Users, roles: ['admin'] },
        ],
    },
];

const unitMarks: Record<string, { label: string; className: string }> = {
    yayasan: { label: 'Y', className: 'bg-amber-100 text-amber-900' },
    paud: { label: 'P', className: 'bg-emerald-100 text-emerald-900' },
    tk: { label: 'TK', className: 'bg-orange-100 text-orange-900' },
    sd: { label: 'SD', className: 'bg-sky-100 text-sky-900' },
    smp: { label: 'SMP', className: 'bg-indigo-100 text-indigo-900' },
    sma: { label: 'SMA', className: 'bg-rose-100 text-rose-900' },
};

function UnitLogo({ unitName, unitSlug, logoUrl }: { unitName: string; unitSlug: string | null; logoUrl: string | null }) {
    const [imageFailed, setImageFailed] = React.useState(false);
    const mark = unitSlug ? unitMarks[unitSlug] : null;
    const initials = unitName
        .split(/\s+/)
        .slice(0, 2)
        .map((word) => word[0])
        .join('')
        .toUpperCase();

    return (
        <span className="flex size-10 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-white/25 bg-white shadow-sm">
            {logoUrl && !imageFailed ? (
                <img
                    src={logoUrl}
                    alt={`Logo ${unitName}`}
                    className="size-full object-contain p-1"
                    onError={() => setImageFailed(true)}
                />
            ) : (
                <span
                    aria-label={`Logo ${unitName}`}
                    className={`grid size-full place-items-center text-[11px] font-bold tracking-tight ${mark?.className ?? 'bg-slate-100 text-slate-800'}`}
                >
                    {mark?.label ?? initials}
                </span>
            )}
        </span>
    );
}

export function AppSidebar() {
    const { url, props } = usePage<SharedProps>();
    const current = url.split('?')[0];
    const role = props.auth.user?.role;
    const isFoundation = props.auth.user?.unit_slug === 'yayasan';
    const managementPaths = ['/klasifikasi', '/template-surat', '/pengaturan'];
    const isManagementRoute = managementPaths.some((path) => current.startsWith(path));
    const [managementOpen, setManagementOpen] = React.useState(isManagementRoute);

    React.useEffect(() => {
        if (isManagementRoute) {
            setManagementOpen(true);
        }
    }, [isManagementRoute]);

    const canSee = (item: NavItem) =>
        (!item.roles || (role && item.roles.includes(role)))
        && (!item.foundationOnly || isFoundation);

    return (
        <Sidebar collapsible="icon">
            <SidebarHeader>
                <Link href="/dashboard" className="flex items-center gap-2 px-1 py-1 group-data-[collapsible=icon]:justify-center">
                    <UnitLogo
                        unitName={props.auth.user?.unit_name ?? 'E-Office'}
                        unitSlug={props.auth.user?.unit_slug ?? null}
                        logoUrl={props.auth.user?.unit_logo_url ?? null}
                    />
                    <div className="grid flex-1 leading-tight group-data-[collapsible=icon]:hidden">
                        <span className="truncate text-sm font-semibold">E-Office</span>
                        <span className="truncate text-xs text-white/65">
                            {props.auth.user?.unit_name ?? 'Yayasan Putra Harapan Purwokerto'}
                        </span>
                    </div>
                </Link>
            </SidebarHeader>

            <SidebarContent>
                {groups.map((group) => {
                    const items = group.items.filter((item) =>
                        canSee(item) && (!item.children || item.children.some(canSee)),
                    );

                    if (items.length === 0) {
                        return null;
                    }

                    return (
                        <SidebarGroup key={group.label}>
                            <SidebarGroupLabel>{group.label}</SidebarGroupLabel>
                            <SidebarGroupContent>
                                <SidebarMenu>
                                    {items.map((item) => {
                                        const visibleChildren = item.children?.filter(canSee) ?? [];
                                        const isActive = item.children
                                            ? visibleChildren.some((child) => current.startsWith(child.url))
                                            : item.url === '/dashboard'
                                              ? current === item.url
                                              : current.startsWith(item.url);

                                        return (
                                            <SidebarMenuItem key={item.url}>
                                                {item.children ? (
                                                    <>
                                                        <SidebarMenuButton
                                                            isActive={isActive}
                                                            tooltip={item.title}
                                                            aria-expanded={managementOpen}
                                                            onClick={() => setManagementOpen((open) => !open)}
                                                            className={
                                                                isActive
                                                                    ? 'bg-white text-primary transition-colors duration-200 hover:bg-white hover:text-primary'
                                                                    : 'text-white/85 transition-[width,height,padding,transform,background-color,color] duration-200 hover:translate-x-0.5 hover:bg-white/10 hover:text-white'
                                                            }
                                                        >
                                                            <item.icon />
                                                            <span>{item.title}</span>
                                                            <ChevronDown
                                                                aria-hidden="true"
                                                                className={`ml-auto size-4 transition-transform duration-200 group-data-[collapsible=icon]:hidden ${managementOpen ? 'rotate-180' : ''}`}
                                                            />
                                                        </SidebarMenuButton>
                                                        {managementOpen && (
                                                            <SidebarMenuSub>
                                                                {visibleChildren.map((child) => {
                                                                    const childActive = current.startsWith(child.url);
                                                                    return (
                                                                        <SidebarMenuSubItem key={child.url}>
                                                                            <SidebarMenuSubButton
                                                                                asChild
                                                                                isActive={childActive}
                                                                                className={
                                                                                    childActive
                                                                                        ? 'bg-white text-primary hover:bg-white hover:text-primary [&>svg]:text-primary'
                                                                                        : 'text-white/75 hover:bg-white/10 hover:text-white [&>svg]:text-white/65'
                                                                                }
                                                                            >
                                                                                <Link href={child.url}>
                                                                                    <child.icon />
                                                                                    <span>{child.title}</span>
                                                                                </Link>
                                                                            </SidebarMenuSubButton>
                                                                        </SidebarMenuSubItem>
                                                                    );
                                                                })}
                                                            </SidebarMenuSub>
                                                        )}
                                                    </>
                                                ) : (
                                                    <SidebarMenuButton
                                                        asChild
                                                        isActive={isActive}
                                                        tooltip={item.title}
                                                        className={
                                                            isActive
                                                                ? 'bg-white text-primary transition-colors duration-200 hover:bg-white hover:text-primary'
                                                                : 'text-white/85 transition-[width,height,padding,transform,background-color,color] duration-200 hover:translate-x-0.5 hover:bg-white/10 hover:text-white'
                                                        }
                                                    >
                                                        <Link href={
                                                            role === 'admin' && item.title === 'SK'
                                                                ? '/sk/create'
                                                                : role === 'admin' && item.title === 'Kontrak Guru'
                                                                  ? '/kontrak-guru/create'
                                                                  : item.url
                                                        }>
                                                            <item.icon />
                                                            <span>{item.title}</span>
                                                        </Link>
                                                    </SidebarMenuButton>
                                                )}
                                            </SidebarMenuItem>
                                        );
                                    })}
                                </SidebarMenu>
                            </SidebarGroupContent>
                        </SidebarGroup>
                    );
                })}
            </SidebarContent>

            <SidebarFooter>
                <p className="px-2 py-1.5 text-xs text-white/65 group-data-[collapsible=icon]:hidden">
                    E-Office · Yayasan Putra Harapan Purwokerto
                </p>
            </SidebarFooter>

            <SidebarRail />
        </Sidebar>
    );
}
