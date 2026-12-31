import type { ReactNode } from 'react';

// The label of a field nobody can leave empty.
export const Required = ({ children }: { children: ReactNode }) => (
    <span>
        {children}
        <sup aria-hidden="true" className="text-destructive">
            *
        </sup>
    </span>
);
