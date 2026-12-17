import * as React from 'react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

interface StatCardProps {
    title: string;
    value: string | number;
    icon: React.ComponentType<{ className?: string }>;
}

export function StatCard({ title, value, icon: Icon }: StatCardProps) {
    return (
        <Card className="group h-full border-border/70 shadow-sm transition-[transform,box-shadow] duration-200 hover:-translate-y-0.5 hover:shadow-md">
            <CardHeader className="flex flex-row items-center justify-between gap-2 space-y-0 pb-2">
                <CardTitle className="max-w-[9rem] text-xs leading-tight font-medium text-muted-foreground sm:text-sm">{title}</CardTitle>
                <span className="rounded-lg bg-primary/10 p-1.5 text-primary transition-transform duration-200 group-hover:scale-105 sm:p-2">
                    <Icon className="size-4" aria-hidden="true" />
                </span>
            </CardHeader>
            <CardContent className="pt-0 pb-4">
                <div className="text-2xl font-semibold tracking-tight tabular-nums text-foreground sm:text-3xl">{value}</div>
            </CardContent>
        </Card>
    );
}
