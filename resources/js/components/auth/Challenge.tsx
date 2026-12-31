import { useEffect, useImperativeHandle, useRef, useState, type Ref } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { FieldError } from '@/components/ui/field';
import { track } from '../../lib/analytics';
import { useStrings } from '../../lib/strings';
import { loadTurnstile, type Turnstile } from '../../lib/turnstile';

const PATIENCE = 10_000;

export type Challenger = {
    // Waits for the browser to pass. Answers null when it could not, and the page says so by itself.
    pass: () => Promise<string | null>;
    // Every token counts once, so a refused sign-up needs a new one.
    renew: () => void;
};

type Props = { siteKey: string; blocked: string; error?: string; ref: Ref<Challenger> };

// The silent check takes a few seconds and a password manager fills the form in under one, so a submit waits here for the token.
export function Challenge({ siteKey, blocked, error, ref }: Props) {
    const t = useStrings();
    const place = useRef<HTMLDivElement>(null);
    const [status, setStatus] = useState<'idle' | 'checking' | 'asking' | 'failed'>('idle');
    const [check] = useState(() => new Check(siteKey, setStatus));

    useImperativeHandle(ref, () => check, [check]);

    useEffect(() => {
        void check.start(place.current!);

        return () => check.stop();
    }, [check]);

    return (
        <div className={cn('flex flex-col gap-2', status === 'idle' && !error && 'hidden')}>
            <div ref={place} />
            {status === 'checking' && (
                <p aria-live="polite" className="text-sm text-gray-500 dark:text-gray-400">
                    {t('turnstile.checking')}
                </p>
            )}
            {status === 'failed' && (
                <div className="flex flex-col items-start gap-2">
                    <FieldError>{blocked}</FieldError>
                    <Button variant="link" className="h-5 px-0 max-sm:h-11" onClick={() => void check.start(place.current!)}>
                        {t('turnstile.retry')}
                    </Button>
                </div>
            )}
            {error && status !== 'failed' && <FieldError>{error}</FieldError>}
        </div>
    );
}

type Status = 'idle' | 'checking' | 'asking' | 'failed';

class Check implements Challenger {
    #turnstile: Turnstile | null = null;
    #widget: string | null = null;
    #token: string | null = null;
    #waiting: ((token: string | null) => void) | null = null;
    #isAsking = false;
    #isStopped = false;
    #hasFailed = false;
    #watchdog: number | undefined;

    constructor(
        private readonly siteKey: string,
        private readonly show: (status: Status) => void,
    ) {}

    pass = () => {
        if (this.#token) {
            return Promise.resolve(this.#token);
        }

        return new Promise<string | null>((resolve) => {
            this.#waiting = resolve;

            if (this.#hasFailed) {
                this.#answer(null);

                return;
            }

            if (!this.#isAsking) {
                this.show('checking');
                this.#watch();
            }
        });
    };

    renew = () => {
        if (this.#token) {
            this.#token = null;
            this.#reset();
        }
    };

    start = async (place: HTMLElement) => {
        this.#isStopped = false;

        if (this.#hasFailed) {
            this.#hasFailed = false;
            this.show('checking');
        }

        this.#watch();

        if (this.#widget) {
            this.#reset();

            return;
        }

        try {
            this.#turnstile = await loadTurnstile();
        } catch {
            this.#fail();

            return;
        }

        if (this.#isStopped || this.#widget) {
            return;
        }

        this.#widget = this.#turnstile.render(place, {
            sitekey: this.siteKey,
            action: 'signup',
            appearance: 'interaction-only',
            theme: document.documentElement.classList.contains('dark') ? 'dark' : 'light',
            callback: this.#accept,
            'before-interactive-callback': () => {
                this.#isAsking = true;
                this.show('asking');
            },
            'after-interactive-callback': () => {
                this.#isAsking = false;
            },
            'expired-callback': () => {
                this.#token = null;
                this.#reset();
            },
            'timeout-callback': this.#reset,
            'error-callback': this.#fail,
            'unsupported-callback': this.#fail,
        });
    };

    stop = () => {
        this.#isStopped = true;
        window.clearTimeout(this.#watchdog);
        this.#answer(null);

        if (this.#widget) {
            this.#turnstile?.remove(this.#widget);
            this.#widget = null;
        }
    };

    #accept = (token: string) => {
        window.clearTimeout(this.#watchdog);
        this.#token = token;
        this.#hasFailed = false;
        this.#isAsking = false;
        this.show('idle');
        this.#answer(token);
    };

    #fail = () => {
        window.clearTimeout(this.#watchdog);

        if (this.#isStopped) {
            return;
        }

        this.#token = null;
        this.#hasFailed = true;
        this.show('failed');
        this.#answer(null);
        track('signup_refused_challenge_blocked');
    };

    #answer(token: string | null) {
        this.#waiting?.(token);
        this.#waiting = null;
    }

    #reset = () => {
        if (this.#widget) {
            this.#turnstile?.reset(this.#widget);
        }
    };

    #watch() {
        window.clearTimeout(this.#watchdog);
        this.#watchdog = window.setTimeout(() => {
            if (!this.#token && !this.#isAsking) {
                this.#fail();
            }
        }, PATIENCE);
    }
}
