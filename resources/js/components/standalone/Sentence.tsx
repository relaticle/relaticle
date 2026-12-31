import type { ReactNode } from 'react';

// A sentence from the server with a link or a name in the place it keeps for it.
export function Sentence({ text, place, children }: { text: string; place: string; children: ReactNode }) {
    const [before, after] = text.split(place);

    return (
        <>
            {before}
            {children}
            {after}
        </>
    );
}
