import { Passkeys, ServerError } from '@laravel/passkeys';
import { useEffect, useEffectEvent, useState } from 'react';
import { rememberLogin } from './last-login';
import { canUsePasskeys, isCancelled, type PasskeyRoutes } from './passkeys';

export type PasskeySettings = { routes: PasskeyRoutes; challenge: string; home: string };

// Signs in with a passkey. The browser offers one in the email field from the start, and `verify` asks for it.
export function usePasskeySignIn({ routes, challenge, home }: PasskeySettings, unsupported: string) {
    const [error, setError] = useState<string | null>(null);
    const [isWaiting, setIsWaiting] = useState(false);

    const leaveWith = async (way: 'autofill' | 'verify') => {
        setError(null);

        try {
            const answer = await Passkeys[way]({ routes });

            if (!answer) {
                return;
            }

            // Two-factor comes in between, and the sign-in may still fail there.
            if (answer.redirect !== challenge) {
                rememberLogin('passkey');
            }

            window.location.assign(answer.redirect ?? home);
        } catch (failure) {
            // The page waited longer than its session lives. A fresh one offers the passkey again.
            if (failure instanceof ServerError && failure.status === 419) {
                window.location.reload();

                return;
            }

            if (way === 'verify') {
                setIsWaiting(false);
            }

            // The member did not ask for the offer, so only a passkey the server refused is worth a word there.
            if (way === 'verify' ? !isCancelled(failure) : failure instanceof ServerError) {
                setError((failure as Error).message);
            }
        }
    };

    const offer = useEffectEvent(() => leaveWith('autofill'));

    useEffect(() => {
        if (canUsePasskeys()) {
            void offer();
        }

        return () => Passkeys.cancel();
    }, []);

    return {
        error,
        isWaiting,
        verify: () => {
            if (canUsePasskeys()) {
                setIsWaiting(true);
                void leaveWith('verify');
            } else {
                setError(unsupported);
            }
        },
    };
}
