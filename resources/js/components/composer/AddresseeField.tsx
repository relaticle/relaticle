import { useId, useRef, useState, type KeyboardEvent, type ReactNode } from 'react';
import { cn } from 'cn';
import type { Addressee } from '../../lib/composer';
import { CaretPanel } from '../form/CaretPanel';
import { PathIcon } from '../PathIcon';

const SHOWN = 8;

export function Avatar({ of: { avatarUrl, iconPath, circular }, className }: { of: Pick<Addressee, 'avatarUrl' | 'iconPath' | 'circular'>; className?: string }) {
    const look = cn('shrink-0 ring-1 ring-gray-950/5 dark:ring-white/10', circular ? 'rounded-full' : 'rounded', className);

    return avatarUrl ? (
        <img src={avatarUrl} alt="" className={cn(look, 'object-cover')} />
    ) : (
        <span aria-hidden="true" className={cn(look, 'flex items-center justify-center bg-gray-100 text-gray-600 dark:bg-white/5 dark:text-gray-300')}>
            {iconPath && <PathIcon d={iconPath} className="size-3/5" />}
        </span>
    );
}

const matching = (addressees: Addressee[], query: string, isTaken: (addressee: Addressee) => boolean) => {
    const needle = query.trim().toLowerCase();

    if (needle === '') {
        return [];
    }

    return addressees.filter((addressee) => !isTaken(addressee) && [addressee.label, addressee.description, addressee.email].some((text) => text?.toLowerCase().includes(needle))).slice(0, SHOWN);
};

type Props = {
    label: string;
    placeholder?: string;
    addressees: Addressee[];
    isTaken: (addressee: Addressee) => boolean;
    className?: string;
    // For a field inside a box of its own, which the list then hangs from and is as wide as.
    hasBox?: boolean;
    onPick: (addressee: Addressee) => void;
    // For a field that takes an address as it is typed. Answers whether the text was one.
    onType?: (text: string) => boolean;
    onErase?: () => void;
};

export function AddresseeField({ label, placeholder, addressees, isTaken, className, hasBox = false, onPick, onType, onErase }: Props) {
    const [query, setQuery] = useState('');
    const [marked, setMarked] = useState(0);
    const field = useRef<HTMLInputElement>(null);
    const list = useId();
    const found = matching(addressees, query, isTaken);
    const active = Math.min(marked, found.length - 1);

    const ask = (text: string) => {
        setQuery(text);
        setMarked(0);
    };

    const pick = (addressee: Addressee) => {
        ask('');
        onPick(addressee);
    };

    const take = (text: string) => {
        const isTaken = text.trim() !== '' && onType?.(text.trim()) === true;

        if (isTaken) {
            ask('');
        }

        return isTaken;
    };

    // The comma is read from the text, because the keyboard of an Android phone does not name its keys.
    const type = (text: string) => {
        const typed = onType ? text.replace(/,$/, '') : text;

        if (typed === text || !take(typed)) {
            ask(typed);
        }
    };

    const press = (event: KeyboardEvent) => {
        const { key, nativeEvent } = event;
        const step = { ArrowDown: 1, ArrowUp: -1 }[key];

        if (nativeEvent.isComposing) {
            return;
        }

        if (step && found.length > 0) {
            event.preventDefault();
            setMarked(Math.max(0, Math.min(active + step, found.length - 1)));
        } else if (key === 'Escape' && query !== '') {
            // The Escape that clears the field must not close the email around it.
            event.preventDefault();
            event.stopPropagation();
            ask('');
        } else if (key === 'Enter') {
            event.preventDefault();

            if (found[active]) {
                pick(found[active]);
            } else {
                take(query);
            }
        } else if (key === 'Tab' && take(query)) {
            event.preventDefault();
        } else if (key === 'Backspace' && query === '') {
            onErase?.();
        }
    };

    const option = (addressee: Addressee, index: number): ReactNode => (
        <button
            key={`${addressee.type}:${addressee.id}`}
            id={`${list}-${index}`}
            type="button"
            role="option"
            tabIndex={-1}
            aria-selected={index === active}
            className="flex min-h-11 w-full items-center gap-2.5 rounded-md px-2 py-1.5 text-left aria-selected:bg-accent"
            onMouseDown={(event) => event.preventDefault()}
            onClick={() => pick(addressee)}
            onMouseMove={() => index !== active && setMarked(index)}
        >
            <Avatar of={addressee} className="size-7" />
            <span className="min-w-0 flex-1">
                <span title={addressee.label} className="block truncate text-sm font-medium">
                    {addressee.label}
                </span>
                <span className="block truncate text-xs text-muted-foreground">{addressee.description}</span>
            </span>
            {addressee.type === 'company_team' && <span className="shrink-0 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600 dark:bg-white/10 dark:text-gray-300">{addressee.countLabel}</span>}
        </button>
    );

    return (
        <>
            <input
                ref={field}
                type="text"
                role="combobox"
                autoComplete="off"
                aria-label={label}
                aria-expanded={found.length > 0}
                aria-controls={list}
                aria-activedescendant={found.length > 0 ? `${list}-${active}` : undefined}
                placeholder={placeholder}
                value={query}
                className={cn('min-w-0 border-0 bg-transparent p-0 text-sm text-foreground shadow-none outline-none placeholder:text-gray-400 focus:ring-0', className)}
                inputMode={onType && 'email'}
                autoCapitalize={onType && 'none'}
                onChange={(event) => type(event.target.value)}
                onKeyDown={press}
                onBlur={() => take(query)}
            />
            {found.length > 0 && field.current && (
                <CaretPanel id={list} near={field.current} anchor={() => (hasBox ? field.current?.parentElement : field.current)?.getBoundingClientRect() ?? null} label={label} active={active} className={hasBox ? 'w-66 max-sm:w-[calc(100vw-2rem)]' : 'w-[min(20rem,calc(100vw-1.5rem))]'}>
                    {found.map(option)}
                </CaretPanel>
            )}
        </>
    );
}
