import { cn } from 'cn';
import { Plus } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { focusSoon } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { ColorDot, nameBox, nameInput, Swatches } from './Swatches';
import type { BoardState } from './useBoard';

export const NAME_LIMIT = 255;

const bringIntoView = (form: HTMLFormElement | null) => form?.scrollIntoView({ block: 'nearest', inline: 'nearest' });

// Adds a column at the end of the board: a stage, a status or an option of the attribute that makes the columns.
// Over lanes it stands in the low row of headings.
export function NewColumn({ state, isShort = false }: { state: BoardState; isShort?: boolean }) {
    const t = useStrings();
    const { board } = state;
    const label = t('boards.stage_menu.add', { noun: board.noun });
    const [isOpen, setIsOpen] = useState(false);
    const [name, setName] = useState('');
    const [color, setColor] = useState(board.newColor);
    const [showsColors, setShowsColors] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const close = () => {
        setIsOpen(false);
        setName('');
        setColor(board.newColor);
        setShowsColors(false);
        setError(null);
        focusSoon('[data-new-column]');
    };

    const hideColors = (focus: string) => {
        setShowsColors(false);
        focusSoon(focus);
    };

    const add = (event: FormEvent) => {
        event.preventDefault();

        if (name.trim() === '') {
            setError(t('flowforge.column_name_required'));
        } else {
            state.send('post', 'columns', { name, color }, { onDone: close, onRefused: setError });
        }
    };

    if (!isOpen) {
        return (
            <Button
                variant="ghost"
                data-new-column=""
                aria-label={label}
                title={label}
                className={cn('order-last w-12 shrink-0 rounded-lg border border-dashed border-gray-300 text-gray-500 hover:bg-gray-100 dark:border-white/15 dark:text-gray-400 dark:hover:bg-white/5', isShort ? 'mt-1 h-7' : 'mt-2 h-12')}
                onClick={() => setIsOpen(true)}
            >
                <Plus />
            </Button>
        );
    }

    return (
        <form
            ref={bringIntoView}
            aria-label={label}
            className={cn('order-last flex w-75 scroll-mr-6 shrink-0 flex-col gap-2 rounded-2xl bg-gray-50 p-3 dark:bg-gray-950/50', !isShort && 'mt-2')}
            onSubmit={add}
            onKeyDown={(event) => event.key === 'Escape' && (showsColors ? hideColors('[data-color-dot]') : close())}
        >
            <div className={cn(nameBox, error && 'border-destructive')}>
                <ColorDot color={color} label={t('flowforge.column_color')} isOpen={showsColors} onToggle={() => setShowsColors(!showsColors)} />
                <input
                    autoFocus
                    data-new-column-name=""
                    value={name}
                    maxLength={NAME_LIMIT}
                    autoComplete="off"
                    placeholder={t('boards.stage_menu.add_placeholder', { noun: board.noun })}
                    aria-label={t('flowforge.column_name')}
                    aria-invalid={error ? true : undefined}
                    className={nameInput}
                    onChange={(event) => {
                        setName(event.target.value);
                        setError(null);
                    }}
                />
            </div>
            {error && (
                <p role="alert" className="text-xs text-destructive">
                    {error}
                </p>
            )}
            {showsColors && (
                <Swatches
                    colors={board.swatches}
                    chosen={color}
                    onPick={(picked) => {
                        setColor(picked);
                        hideColors('[data-new-column-name]');
                    }}
                />
            )}
            <div className="flex justify-end gap-2">
                <Button variant="ghost" onClick={close}>
                    {t('ui.cancel')}
                </Button>
                <Button type="submit">
                    {t('boards.phone.add')}
                </Button>
            </div>
        </form>
    );
}
