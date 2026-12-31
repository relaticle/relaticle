import { useLayoutEffect, useState } from 'react';

// The address of a file the member picked, for as long as it shows.
export function useObjectUrl(file: File | null | undefined) {
    const [url, setUrl] = useState<string | null>(null);

    useLayoutEffect(() => {
        if (!file) {
            return;
        }

        const made = URL.createObjectURL(file);

        setUrl(made);

        return () => {
            URL.revokeObjectURL(made);
            setUrl(null);
        };
    }, [file]);

    return url;
}
