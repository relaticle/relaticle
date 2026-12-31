import { router } from '@inertiajs/react';
import { useState } from 'react';
import { useFrame } from '../../../lib/frame';
import { request } from '../../../lib/http';
import { fieldErrors, showToast, type Toast } from '../../../lib/toast';

type Options = Parameters<typeof request>[1];

// Saves a change, says what came of it and reads the parts of the page it touched. `send` and `save` fail when the server
// fails, for a question that shows it.
export function useSave(only: string[], fields: string[] = []) {
    const { url } = useFrame();
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    const send = async (path: string, options: Options) => showToast(await request<Toast>(`${url}/${path}`, options));

    const save = async (path: string, options: Options) => {
        await send(path, options);
        router.reload({ only });
    };

    // Answers whether it was saved. What the server refused stands in `errors`, or in a message when none of `fields` shows it.
    const submit = async (path: string, options: Options) => {
        setBusy(true);

        try {
            await save(path, options);
            setErrors({});

            return true;
        } catch (failure) {
            setErrors(fieldErrors(failure, fields));

            return false;
        } finally {
            setBusy(false);
        }
    };

    return { busy, errors, setErrors, send, save, submit };
}
