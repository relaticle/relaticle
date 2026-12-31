import { router } from '@inertiajs/react';
import { Failed } from '../../lib/http';
import { tellProblem } from '../../lib/toast';

// Another tab can start or delete the import. The page then reads again where it stands.
export const catchUp = (failure: unknown) => {
    if (failure instanceof Failed && [404, 409].includes(failure.status)) {
        router.reload();
    } else {
        tellProblem(failure);
    }
};

// Keeps an answer in the props of the page, so the member who comes back to it finds what he left.
export const keepProp = (name: string, value: object) => new Promise<void>((resolve) => router.replaceProp(name, value, { onFinish: () => resolve() }));
