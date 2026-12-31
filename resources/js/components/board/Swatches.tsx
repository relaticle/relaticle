import { cn } from 'cn';
import { useStrings } from '../../lib/strings';
import { Dot } from '../MoveTo';
import type { Board } from './types';

type Props = { colors: Board['swatches']; chosen: string | null; onPick: (color: string) => void };

export function Swatches({ colors, chosen, onPick }: Props) {
    const t = useStrings();

    return (
        <div className="grid grid-cols-4 gap-1">
            {colors.map(({ value, label }) => (
                <button
                    key={value}
                    type="button"
                    title={label}
                    aria-label={t('boards.stage_menu.set_color', { color: label })}
                    aria-pressed={value === chosen}
                    className="flex h-8 items-center tablet:h-11 justify-center rounded-menu-item outline-none hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring aria-pressed:bg-muted aria-pressed:ring-1 aria-pressed:ring-gray-950/10 max-sm:h-11 dark:aria-pressed:ring-white/20"
                    onClick={() => onPick(value)}
                >
                    <Dot color={value} className="size-4" />
                </button>
            ))}
        </div>
    );
}

// The dot in front of a column's name. It opens the colors.
export function ColorDot({ color, label, isOpen, onToggle, className }: { color: string | null; label: string; isOpen: boolean; onToggle: () => void; className?: string }) {
    return (
        <button
            type="button"
            aria-label={label}
            title={label}
            aria-expanded={isOpen}
            className={cn('touch-target relative flex size-6 shrink-0 items-center justify-center rounded-md outline-none hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring max-sm:size-9', className)}
            onClick={onToggle}
        >
            <Dot color={color} className="size-3.5 max-sm:size-5" />
        </button>
    );
}

export const nameBox = 'flex h-9 items-center gap-1 tablet:h-11 rounded-lg border bg-background pr-2 pl-1.5 focus-within:border-primary-500 focus-within:ring-1 focus-within:ring-primary-500 max-sm:h-11 dark:bg-white/5';
export const nameInput = 'min-w-0 flex-1 border-0 bg-transparent p-0 text-sm font-medium shadow-none ring-0 outline-none placeholder:font-normal placeholder:text-gray-400 focus:ring-0 focus:outline-none max-sm:text-base dark:placeholder:text-gray-500';
