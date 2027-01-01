import { useEffect, useEffectEvent, useRef, useState } from 'react';
import { request } from '../../lib/http';
import { catchUp, keepProp } from './catch-up';
import type { Review, ReviewAsked, ValueChange } from './types';

const START = { filter: 'all', search: '', sort: 'count', direction: 'desc', page: 1 };
const FIRST_CHECK = 400;
const CHECK_EVERY = 1000;

type Request = { path: string; method: 'GET' | 'PUT' | 'POST'; body?: object; isQuiet?: boolean };

const isSame = (one: ReviewAsked, other: ReviewAsked) => JSON.stringify(one) === JSON.stringify(other);

export type ReviewStore = ReturnType<typeof useReview>;

// The values of one column of the file. Every answer holds the whole review, and the requests go out one after the other,
// so an answer never shows the values from before a change that was already made.
export function useReview(url: string, review: Review) {
    const shown = review.asked ?? { ...START, column: review.selected.source };
    const [asked, setAsked] = useState(shown);
    const [checks, setChecks] = useState(0);
    const line = useRef({ turn: 0, last: Promise.resolve(true), latest: asked, shown, reading: null as AbortController | null, isGone: false });

    line.current.shown = shown;

    useEffect(() => {
        const { current } = line;

        current.isGone = false;

        return () => {
            current.isGone = true;
            current.reading?.abort();
        };
    }, []);

    const send = ({ path, method, body, isQuiet = false }: Request, changed: Partial<ReviewAsked> = {}) => {
        const { current } = line;
        const isRead = method === 'GET';
        const next = { ...current.latest, ...changed };
        const turn = ++current.turn;

        current.reading?.abort();
        current.latest = next;
        setAsked(next);

        const run = async () => {
            // What was asked for later holds all that this one would answer.
            if (current.isGone || (isRead && turn !== current.turn)) {
                return true;
            }

            const controller = new AbortController();

            current.reading = isRead ? controller : null;

            try {
                const query = isRead ? `?${new URLSearchParams({ ...next, page: String(next.page) })}` : '';
                const answer = await request<Review>(`${url}/${path}${query}`, { method, body: isRead ? undefined : { ...next, ...body }, signal: controller.signal });

                if (!current.isGone && isSame(next, current.latest)) {
                    current.latest = { ...next, page: answer.rows?.page ?? next.page };
                    setAsked(current.latest);
                    await keepProp('review', { ...answer, asked: current.latest });
                }

                return true;
            } catch (failure) {
                if (controller.signal.aborted || current.isGone) {
                    return true;
                }

                if (turn === current.turn) {
                    current.latest = current.shown;
                    setAsked(current.shown);
                }

                if (!isQuiet) {
                    catchUp(failure);
                }

                return isQuiet;
            }
        };

        const sent = current.last.then(run);
        const all = Promise.all([current.last, sent]).then((answers) => answers.every(Boolean));

        current.last = all;
        // The member has been told what failed, so it holds back nothing that is pressed later.
        void all.then(() => {
            if (current.last === all) {
                current.last = Promise.resolve(true);
            }
        });

        return sent;
    };

    const read = (changed?: Partial<ReviewAsked>, isQuiet = false) => send({ path: 'review', method: 'GET', isQuiet }, changed);

    const check = useEffectEvent(() => void read({}, true).then(() => setChecks((count) => count + 1)));

    // The checks run in the queue. A small file is done at once, so the first questions come soon.
    useEffect(() => {
        if (!review.isRunning) {
            setChecks(0);

            return;
        }

        const timer = setTimeout(() => check(), Math.min(FIRST_CHECK * 2 ** checks, CHECK_EVERY));

        return () => clearTimeout(timer);
    }, [review.isRunning, checks]);

    return {
        asked,
        isLate: !isSame(asked, shown),
        // Names the list that is shown, so another one starts at its top.
        shownKey: JSON.stringify(shown),
        ask: (changed: Partial<ReviewAsked>) => void read({ page: 1, ...changed }),
        change: (body: ValueChange) => send({ path: 'value', method: 'PUT', body }),
        setFormat: (format: string) => void send({ path: 'format', method: 'PUT', body: { format } }, { page: 1 }),
        retry: () => void send({ path: 'validation', method: 'POST' }),
        // Answers once every change on its way has arrived, with whether all of them did.
        settled: () => line.current.last,
    };
}
