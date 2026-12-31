import { useState } from 'react';
import type { EmailState } from '../../lib/composer';
import { Refused } from '../../lib/http';
import { tellFailure } from '../../lib/toast';

// Saves a signature or a template from a small form over the email.
export function useCreate(create: EmailState['create'], kind: Parameters<EmailState['create']>[0], onClose: () => void) {
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);

    const save = async (body: object) => {
        setBusy(true);

        try {
            await create(kind, body);
            onClose();
        } catch (failure) {
            if (failure instanceof Refused) {
                setErrors(failure.errors);
            } else {
                tellFailure();
            }

            setBusy(false);
        }
    };

    return { errors, busy, save };
}
