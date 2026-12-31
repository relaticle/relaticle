import { cn } from 'cn';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useStrings } from '../lib/strings';
import { CornerClose } from './Dialog';

export type Place = { id: string; label: string; color: string | null; isHollow?: boolean };

type Props = { places: Place[]; current: string | null; name?: string; onPick: (place: Place) => void; onClose: () => void };

// Lists the stages or board columns a record can go to.
export function MoveTo({ places, current, name, onPick, onClose }: Props) {
    const t = useStrings();
    const label = t('move_to.label');

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent showCloseButton={false} className="max-h-[calc(100dvh-2rem)] grid-rows-[auto_minmax(0,1fr)] sm:max-w-sm">
                <DialogHeader className="pr-8">
                    <DialogTitle>{label}</DialogTitle>
                    {name && <DialogDescription className="wrap-anywhere">{name}</DialogDescription>}
                    <CornerClose />
                </DialogHeader>
                <div role="radiogroup" aria-label={label} className="divide-y divide-gray-950/5 overflow-y-auto border-y border-gray-950/5 dark:divide-white/10 dark:border-white/10">
                    {places.map((place) => {
                        const isCurrent = place.id === current;

                        return (
                            <button
                                key={place.id}
                                type="button"
                                role="radio"
                                aria-checked={isCurrent}
                                disabled={isCurrent}
                                className="flex w-full items-center gap-3 px-1 py-3 text-start text-sm outline-none hover:bg-muted focus-visible:bg-muted disabled:hover:bg-transparent max-sm:min-h-12 max-sm:text-base"
                                onClick={() => onPick(place)}
                            >
                                <Dot color={place.color} isHollow={place.isHollow} />
                                <span className="min-w-0 flex-1 truncate">{place.label}</span>
                                <span className={cn('size-4 shrink-0 rounded-full border', isCurrent ? 'border-5 border-primary-600 dark:border-primary-500' : 'border-gray-300 dark:border-white/20')} />
                            </button>
                        );
                    })}
                </div>
            </DialogContent>
        </Dialog>
    );
}

type DotProps = {
    color: string | null;
    // A ring, for the cards without a value.
    isHollow?: boolean;
    className?: string;
};

export const Dot = ({ color, isHollow = false, className }: DotProps) => (
    <span aria-hidden="true" className={cn('size-2 shrink-0 rounded-full', isHollow ? 'border-[1.5px] border-gray-400' : 'bg-gray-400', className)} style={color ? { backgroundColor: color } : undefined} />
);
