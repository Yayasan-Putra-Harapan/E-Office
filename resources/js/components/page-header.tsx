import * as React from 'react';

interface PageHeaderProps {
    title: string;
    description?: string;
    children?: React.ReactNode;
}

export function PageHeader({ title, description, children }: PageHeaderProps) {
    return (
        <div className="flex flex-wrap items-start justify-between gap-4 border-b border-border/70 pb-5">
            <div className="space-y-1">
                <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
                {description && <p className="max-w-2xl text-sm leading-6 text-muted-foreground">{description}</p>}
            </div>
            {children && <div className="flex flex-wrap items-center gap-2 sm:justify-end">{children}</div>}
        </div>
    );
}
