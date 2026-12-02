import * as React from 'react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

interface StatCardProps {
    title: string;
    value: string | number;
    icon: React.ComponentType<{ className?: string }>;
    description?: string;
}

export function StatCard({ title, value, icon: Icon, description }: StatCardProps) {
    return (
        <Card className="relative overflow-hidden border-border/70 shadow-sm transition duration-200 hover:-translate-y-0.5 hover:shadow-md">
            <span aria-hidden="true" className="absolute inset-y-4 left-0 w-1 rounded-full bg-primary/70" />
            <CardHeader className="flex flex-row items-center justify-between gap-2 space-y-0 pb-2">
                <CardTitle className="text-sm font-medium text-muted-foreground">{title}</CardTitle>
                <span className="rounded-xl bg-primary/10 p-2 text-primary ring-1 ring-primary/15">
                    <Icon className="size-4" />
                </span>
            </CardHeader>
            <CardContent className="pt-0">
                <div className="text-3xl font-semibold tracking-tight tabular-nums">{value}</div>
                {description && <p className="mt-1 text-xs leading-5 text-muted-foreground">{description}</p>}
            </CardContent>
        </Card>
    );
}
