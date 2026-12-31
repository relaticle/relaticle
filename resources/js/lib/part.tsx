import { lazy, useState, type ComponentType } from 'react';
import { whenAtRest } from './rest';

// A part of a page with a script of its own, which is read while the page rests.
export function part<Props extends object>(load: () => Promise<{ default: ComponentType<Props> }>) {
    let Read: ComponentType<Props> | undefined;

    const read = async () => {
        const script = await load();

        Read = script.default;

        return script;
    };

    const Unread = lazy(read);

    whenAtRest(() => void read().catch(() => {}));

    // React keeps every fallback for 300 ms, so a script that is here already draws without one.
    const Part = (props: Props) => {
        const [Drawn] = useState(() => Read ?? Unread);

        return <Drawn {...props} />;
    };

    return Object.assign(Part, { read });
}
