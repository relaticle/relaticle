import { useEffect, useState, useSyncExternalStore, type RefCallback } from 'react';
import { flushSync } from 'react-dom';

export type Host = {
    $refs: Record<string, HTMLElement | null>;
    $ref: (name: string) => RefCallback<HTMLElement>;
    $el: HTMLElement | null;
    $root: HTMLElement | null;
    $nextTick: (then?: () => void) => Promise<void>;
    $watch: (read: () => unknown, changed: (value: unknown) => void) => () => void;
};

type Script = { init?: () => void; destroy?: () => void };

// Runs a script the Alpine pages use too. It gets the few helpers Alpine would give it, and a change to its state
// draws the component again.
export function useScript<Own extends object>(make: () => Own): Own & Host {
    const [runner] = useState(() => new Runner(make()));

    useSyncExternalStore(runner.subscribe, runner.version);

    useEffect(() => {
        const script = runner.state as Script;

        script.init?.();

        return () => script.destroy?.();
    }, [runner]);

    return runner.state;
}

const isWatched = (value: unknown): value is object => {
    if (typeof value !== 'object' || value === null) {
        return false;
    }

    const kind = Object.getPrototypeOf(value) as unknown;

    return Array.isArray(value) || kind === Object.prototype || kind === null;
};

class Runner<Own extends object> {
    readonly state: Own & Host;

    #version = 0;
    #isStale = false;
    #draws = new Set<() => void>();
    #watches = new Set<() => void>();
    #sources = new WeakMap<object, object>();
    #proxies = new WeakMap<object, object>();

    constructor(own: Own) {
        const refs: Host['$refs'] = {};
        const setters: Record<string, RefCallback<HTMLElement>> = {};

        const host: Host = {
            $refs: refs,
            $ref: (name) =>
                (setters[name] ??= (element) => {
                    refs[name] = element;
                }),
            get $el() {
                return refs.root ?? null;
            },
            get $root() {
                return refs.root ?? null;
            },
            $nextTick: (then) =>
                Promise.resolve().then(() => {
                    this.#settle();
                    then?.();
                }),
            $watch: (read, changed) => this.#watch(read, changed),
        };

        this.state = this.#proxy(own, host) as Own & Host;
    }

    subscribe = (draw: () => void) => {
        this.#draws.add(draw);

        return () => this.#draws.delete(draw);
    };

    version = () => this.#version;

    #watch(read: () => unknown, changed: (value: unknown) => void) {
        let last = read();

        const compare = () => {
            const value = read();

            if (!Object.is(value, last)) {
                last = value;
                changed(value);
            }
        };

        this.#watches.add(compare);

        return () => this.#watches.delete(compare);
    }

    #change = () => {
        if (!this.#isStale) {
            this.#isStale = true;
            queueMicrotask(() => this.#settle());
        }
    };

    // Draws at once, so what runs next reads the page as it now is.
    #settle() {
        if (!this.#isStale) {
            return;
        }

        this.#isStale = false;
        this.#version++;
        this.#watches.forEach((compare) => compare());
        flushSync(() => this.#draws.forEach((draw) => draw()));
    }

    #proxy(source: object, host?: Host): object {
        const proxy = new Proxy(source, {
            get: (target, key, receiver) => {
                if (host && typeof key === 'string' && key in host) {
                    return host[key as keyof Host];
                }

                return this.#watched(Reflect.get(target, key, receiver) as unknown);
            },
            set: (target, key, value: unknown) => {
                const next = (isWatched(value) && this.#sources.get(value)) || value;
                const isSame = Object.hasOwn(target, key) && Object.is(Reflect.get(target, key), next);
                const isSet = Reflect.set(target, key, next);

                if (!isSame) {
                    this.#change();
                }

                return isSet;
            },
            deleteProperty: (target, key) => {
                this.#change();

                return Reflect.deleteProperty(target, key);
            },
        });

        this.#proxies.set(source, proxy);
        this.#sources.set(proxy, source);

        return proxy;
    }

    #watched(value: unknown) {
        if (!isWatched(value) || this.#sources.has(value)) {
            return value;
        }

        return this.#proxies.get(value) ?? this.#proxy(value);
    }
}
