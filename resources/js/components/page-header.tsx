import * as React from 'react';

interface PageHeaderProps {
    title: string;
    description?: string;
    children?: React.ReactNode;
}

export function PageHeader({ title, description, children }: PageHeaderProps) {
    return (
        <div className="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between sm:gap-4">
            <div className="min-w-0 space-y-1">
                <h1 className="break-words text-xl font-semibold tracking-tight text-foreground sm:text-2xl">{title}</h1>
                {description && <p className="max-w-3xl text-sm leading-6 text-muted-foreground">{description}</p>}
            </div>
            {children && <div className="flex w-full flex-wrap items-center gap-2 sm:w-auto sm:justify-end">{children}</div>}
        </div>
    );
}
