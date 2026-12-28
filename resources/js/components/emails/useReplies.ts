import { useCallback, useRef, type RefObject } from 'react';
import { borrowComposer, type ReplyMode } from '../../lib/emails';

const FOLLOWED_FOR = 1200;

// The reply is written in the composer of the page, which stands under the message while the reader is open.
export function useReplies(email: string, panel: RefObject<HTMLDivElement | null>) {
    const composer = useRef<ReturnType<typeof borrowComposer>>(null);

    // A phone scrolls the header along with the message, so there the box around both is what moves.
    const toDraft = (behavior: ScrollBehavior) => {
        const boxes = panel.current?.querySelectorAll('.ei-reader-scroll, [data-email-scroll-region]') ?? [];
        const box = [...boxes].find(({ scrollHeight, clientHeight }) => scrollHeight > clientHeight);

        box?.scrollTo({ top: box.scrollHeight, behavior });
    };

    // The message and the editor of the draft still grow for a moment.
    const follow = () => {
        const parts = panel.current?.querySelector('[data-email-scroll-region]')?.children ?? [];
        const growing = new ResizeObserver(() => toDraft('auto'));

        [...parts].forEach((part) => growing.observe(part));
        setTimeout(() => {
            growing.disconnect();
            toDraft('instant');
        }, FOLLOWED_FOR);
    };

    const place = useCallback(
        (element: HTMLDivElement) => {
            const borrowed = borrowComposer(element);

            composer.current = borrowed;
            void borrowed?.composer.dismissInline();
            void borrowed?.composer.resumeDraftFor(email).then(() => borrowed.composer.isOpen && follow());

            return () => borrowed?.giveBack();
        },
        [email],
    );

    return { place, reply: (mode: ReplyMode) => void composer.current?.composer.openReply(email, mode).then(follow) };
}
