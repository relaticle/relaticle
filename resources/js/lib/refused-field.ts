import { useEffect, useRef } from 'react';

// Goes back to the first field the server refused. Answers with the place for the form.
export function useRefusedField(errors: object) {
    const form = useRef<HTMLFormElement>(null);

    useEffect(() => {
        const field = form.current?.querySelector<HTMLElement>('[aria-invalid=true]');

        field?.focus({ preventScroll: true });
        field?.closest('[data-slot=field]')?.scrollIntoView({ block: 'nearest' });
    }, [errors]);

    return form;
}
