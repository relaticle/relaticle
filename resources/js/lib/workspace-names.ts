import { useEffect, useEffectEvent, useRef, useState } from 'react';
import type { Pictures } from '../components/onboarding/CrmPreview';
import { request } from './http';

const TYPING_PAUSE = 400;

// The handle, the pictures and the greeting follow the names once nobody types. The handle stops when somebody writes their own.
export function useWorkspaceNames(url: string, start: Pictures, name: string, userName: string) {
    const [pictures, setPictures] = useState(start);
    const [handle, setHandle] = useState('');
    const address = useRef({ handle: '', derived: '' });
    const known = useRef({ name, userName });
    const turn = useRef(0);
    const timer = useRef(0);

    const write = (next: string, isDerived = false) => {
        address.current = { handle: next, derived: isDerived ? next : address.current.derived };
        setHandle(next);
    };

    // Whoever goes on before the pause is over waits for the handle too.
    const settle = async () => {
        const isFollowing = () => address.current.handle === '' || address.current.handle === address.current.derived;

        window.clearTimeout(timer.current);

        if (known.current.name !== name || known.current.userName !== userName) {
            const mine = ++turn.current;
            const { handle: next, ...drawn } = await request<Pictures & { handle: string }>(`${url}?${new URLSearchParams({ name, user_name: userName })}`);
            const isNew = known.current.name !== name && isFollowing();

            // Somebody typed on while the form went out with these names.
            if (mine !== turn.current) {
                return { handle: isNew ? next : address.current.handle, isDerived: isFollowing() };
            }

            setPictures(drawn);

            if (isNew) {
                write(next, true);
            }

            known.current = { name, userName };
        }

        return { handle: address.current.handle, isDerived: isFollowing() };
    };

    const onPause = useEffectEvent(() => void settle().catch(() => {}));

    useEffect(() => {
        timer.current = window.setTimeout(() => onPause(), TYPING_PAUSE);

        return () => window.clearTimeout(timer.current);
    }, [name, userName]);

    return { pictures, handle, write, settle };
}
