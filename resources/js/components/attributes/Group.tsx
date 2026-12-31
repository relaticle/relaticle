import type { ReactNode } from 'react';

// Settings that belong together, under a name in the line around them.
export const Group = ({ label, children }: { label: string; children: ReactNode }) => (
    <fieldset className="grid min-w-0 gap-x-6 gap-y-5 rounded-xl border border-gray-200 p-4 sm:grid-cols-2 sm:p-6 sm:pt-4 dark:border-white/10">
        <legend className="-ml-2 px-2 text-sm font-medium">{label}</legend>
        {children}
    </fieldset>
);
