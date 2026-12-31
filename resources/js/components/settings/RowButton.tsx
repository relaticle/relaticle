import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';

type Props = { label: string; row: string; onClick: () => void; children: ReactNode };

// An action at the end of a row. Its name also says which row it is.
export const RowButton = ({ label, row, onClick, children }: Props) => (
    <Button variant="ghost" size="icon" aria-label={`${label} ${row}`} title={label} className="max-sm:size-11 max-sm:[&_svg:not([class*='size-'])]:size-5" onClick={onClick}>
        {children}
    </Button>
);
