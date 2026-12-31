import { router, type usePage } from '@inertiajs/react';
import { Refused, Told } from './http';

type Visit = NonNullable<Parameters<typeof router.visit>[1]>;
type Flash = ReturnType<typeof usePage>['flash'];

// A change that the server answers with the page as it is now. `errorBag` is the name the action gives its errors.
export const send = (method: Visit['method'], url: string, data: Visit['data'] = {}, errorBag?: string) =>
    new Promise<Flash>((done, refuse) =>
        router.visit(url, {
            method,
            data,
            errorBag,
            preserveScroll: true,
            preserveState: true,
            onSuccess: ({ flash }) => done(flash),
            onError: (errors) => refuse(new Refused(errors)),
            onFinish: () => refuse(new Told()),
        }),
    );
