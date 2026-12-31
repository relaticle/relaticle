import { useEffect, useEffectEvent, useLayoutEffect, useRef, type RefObject } from 'react';
import { useEmail } from '../../lib/composer';
import type { ReplyMode } from '../../lib/emails';

const FOLLOWED_FOR = 1200;

// The reply written under the open message. Leaving the message puts it away as a draft, and the next visit brings it back.
export function useReplies(id: string, panel: RefObject<HTMLDivElement | null>) {
    const state = useEmail();
    const latest = useRef(state);
    const growing = useRef<ResizeObserver>(null);

    latest.current = state;

    // A phone scrolls the header along with the message, so there the box around both is what moves.
    const toDraft = (behavior: ScrollBehavior) => {
        const boxes = panel.current?.querySelectorAll('.ei-reader-scroll, [data-email-scroll-region]') ?? [];
        const box = [...boxes].find(({ scrollHeight, clientHeight }) => scrollHeight > clientHeight);

        box?.scrollTo({ top: box.scrollHeight, behavior });
    };

    // The message and the editor of the draft still grow for a moment.
    const follow = () => {
        const parts = panel.current?.querySelector('[data-email-scroll-region]')?.children ?? [];
        const watch = new ResizeObserver(() => toDraft('auto'));

        growing.current?.disconnect();
        growing.current = watch;
        [...parts].forEach((part) => watch.observe(part));
        setTimeout(() => {
            watch.disconnect();
            toDraft('instant');
        }, FOLLOWED_FOR);
    };

    // A part that leaves the page while it is watched raises a ResizeObserver error.
    useLayoutEffect(() => () => growing.current?.disconnect(), []);

    const show = async (opening: Promise<boolean>) => (await opening) && requestAnimationFrame(follow);

    const onOpen = useEffectEvent(() => void show(state.resume(id)));

    useEffect(() => {
        onOpen();

        return () => void latest.current.save();
    }, [id]);

    const reply = async (mode: ReplyMode) => {
        if (await state.save()) {
            await show(latest.current.reply(id, mode));
        }
    };

    return { state, reply };
}
