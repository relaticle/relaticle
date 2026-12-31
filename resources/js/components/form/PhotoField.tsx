import { CaretsToAxisDashedHorizontal, CaretsToAxisDashedVertical, Pencil, RotateCcw, RotateCw, X, ZoomIn, ZoomOut, type LucideIcon } from 'lucide-react';
import { useEffect, useId, useMemo, useState, type KeyboardEvent, type PointerEvent } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { FieldError } from '@/components/ui/field';
import { cutOut, draw, moved, WHOLE, within, type Cut, type Photo } from '../../lib/photo';
import { useStrings } from '../../lib/strings';
import { tellFailure } from '../../lib/toast';
import { Dialog } from '../Dialog';

type Props = { label: string; saved: string | null; photo: Photo | null; types: string[]; error?: string; onPick: (photo: Photo | null) => void };

const corner = 'absolute bottom-1 rounded-full bg-gray-950/60 text-white hover:bg-gray-950/80 hover:text-white max-sm:size-11';

// A round photo. What is picked is cut to its middle, and the pencil chooses another part.
export function PhotoField({ label, saved, photo, types, error, onPick }: Props) {
    const t = useStrings();
    const id = useId();
    const [isOver, setIsOver] = useState(false);
    const [hasNoImage, setHasNoImage] = useState(false);
    const [editing, setEditing] = useState<Photo | null>(null);
    const picked = useMemo(() => photo && URL.createObjectURL(photo.file), [photo]);
    const shown = picked ?? saved;
    const problem = hasNoImage ? t('photo.no_image') : error;

    useEffect(() => () => void (picked && URL.revokeObjectURL(picked)), [picked]);

    const read = async (file: File) => cutOut(await createImageBitmap(file), WHOLE, file);

    const pick = async (file: File | undefined) => {
        if (file) {
            const cut = await read(file).catch(() => null);

            setHasNoImage(cut === null);

            if (cut) {
                onPick(cut);
            }
        }
    };

    const edit = async () => {
        if (photo) {
            setEditing(photo);
        } else if (saved) {
            try {
                const blob = await fetch(saved).then((response) => response.blob());

                setEditing(await read(new File([blob], saved.split('/').pop() ?? '', { type: blob.type })));
            } catch {
                tellFailure();
            }
        }
    };

    return (
        <div className="flex flex-col gap-2">
            <span id={`${id}-label`} className="text-sm font-medium">
                {label}
            </span>
            <div className="relative size-32">
                <label
                    className={cn(
                        'flex size-full cursor-pointer items-center justify-center overflow-hidden rounded-full border border-input text-center text-sm text-gray-700 transition-colors has-focus-visible:border-ring has-focus-visible:ring-3 has-focus-visible:ring-ring/50 dark:bg-input/30 dark:text-gray-400',
                        isOver && 'border-ring ring-3 ring-ring/50',
                    )}
                    onDragOver={(event) => {
                        event.preventDefault();
                        setIsOver(true);
                    }}
                    onDragLeave={() => setIsOver(false)}
                    onDrop={(event) => {
                        event.preventDefault();
                        setIsOver(false);
                        void pick(event.dataTransfer.files[0]);
                    }}
                >
                    <input
                        type="file"
                        accept={types.join(',')}
                        aria-labelledby={`${id}-label`}
                        aria-invalid={problem ? true : undefined}
                        aria-describedby={problem ? `${id}-error` : undefined}
                        className="sr-only"
                        onChange={({ target }) => {
                            void pick(target.files?.[0]);
                            target.value = '';
                        }}
                    />
                    {shown ? (
                        <img src={shown} alt="" className="size-full object-cover" />
                    ) : (
                        <span className="px-3">
                            {t('photo.drop')} <span className="font-medium text-primary dark:text-primary-400">{t('photo.browse')}</span>
                        </span>
                    )}
                </label>
                {photo && (
                    <Button variant="ghost" size="icon-xs" aria-label={t('photo.edit.actions.cancel.label')} className={cn(corner, 'left-7 max-sm:left-1')} onClick={() => onPick(null)}>
                        <X />
                    </Button>
                )}
                {shown && (
                    <Button variant="ghost" size="icon-xs" aria-label={t('photo.edit.label')} className={cn(corner, 'right-7 max-sm:right-1')} onClick={() => void edit().catch(tellFailure)}>
                        <Pencil />
                    </Button>
                )}
            </div>
            {problem && <FieldError id={`${id}-error`}>{problem}</FieldError>}
            {editing && <Editor photo={editing} onCut={onPick} onClose={() => setEditing(null)} />}
        </div>
    );
}

const ZOOM_STEP = 1.25;
const KEY_STEP = 0.05;
const DRAWN_AT = 640;

const ARROWS: Record<string, [number, number]> = { ArrowLeft: [-KEY_STEP, 0], ArrowRight: [KEY_STEP, 0], ArrowUp: [0, -KEY_STEP], ArrowDown: [0, KEY_STEP] };

const TOOLS: [string, LucideIcon, (cut: Cut) => Cut][] = [
    ['zoom_in', ZoomIn, (cut) => ({ ...cut, zoom: cut.zoom * ZOOM_STEP })],
    ['zoom_out', ZoomOut, (cut) => ({ ...cut, zoom: cut.zoom / ZOOM_STEP })],
    // A mirrored picture turns the other way round.
    ['rotate_left', RotateCcw, (cut) => ({ ...cut, turns: (cut.turns + 4 - cut.flipX * cut.flipY) % 4, x: cut.y, y: 1 - cut.x })],
    ['rotate_right', RotateCw, (cut) => ({ ...cut, turns: (cut.turns + 4 + cut.flipX * cut.flipY) % 4, x: 1 - cut.y, y: cut.x })],
    ['flip_horizontal', CaretsToAxisDashedVertical, (cut) => ({ ...cut, flipX: cut.flipX === 1 ? -1 : 1, x: 1 - cut.x })],
    ['flip_vertical', CaretsToAxisDashedHorizontal, (cut) => ({ ...cut, flipY: cut.flipY === 1 ? -1 : 1, y: 1 - cut.y })],
];

function Editor({ photo: { file, image, cut: first }, onCut, onClose }: { photo: Photo; onCut: (photo: Photo) => void; onClose: () => void }) {
    const t = useStrings();
    // The dialog puts the canvas on the page a moment later.
    const [canvas, setCanvas] = useState<HTMLCanvasElement | null>(null);
    const [cut, setCut] = useState(first);

    useEffect(() => {
        if (canvas) {
            draw(canvas, image, cut, DRAWN_AT);
        }
    }, [canvas, image, cut]);

    const drag = ({ buttons, movementX, movementY, currentTarget }: PointerEvent<HTMLCanvasElement>) => {
        if (buttons > 0) {
            setCut((current) => moved(image, current, movementX / currentTarget.clientWidth, movementY / currentTarget.clientHeight));
        }
    };

    const press = (event: KeyboardEvent) => {
        const step = ARROWS[event.key];

        if (step) {
            event.preventDefault();
            setCut((current) => moved(image, current, ...step));
        }
    };

    const save = async () => {
        try {
            onCut(await cutOut(image, cut, file));
            onClose();
        } catch {
            tellFailure();
        }
    };

    return (
        <Dialog heading={t('photo.edit.label')} submit={t('photo.edit.actions.save.label')} onSubmit={() => void save()} onClose={onClose}>
            <canvas
                ref={setCanvas}
                role="img"
                tabIndex={0}
                aria-label={t('photo.edit.label')}
                className="mx-auto aspect-square w-full max-w-72 cursor-move touch-none rounded-full bg-muted outline-none focus-visible:ring-3 focus-visible:ring-ring/50"
                onPointerDown={(event) => event.currentTarget.setPointerCapture(event.pointerId)}
                onPointerMove={drag}
                onKeyDown={press}
            />
            <div className="flex flex-wrap justify-center gap-1">
                {TOOLS.map(([name, Icon, change]) => (
                    <Button key={name} variant="outline" size="icon" aria-label={t(`photo.edit.actions.${name}.label`)} title={t(`photo.edit.actions.${name}.label`)} className="max-sm:size-11" onClick={() => setCut((current) => within(image, change(current)))}>
                        <Icon />
                    </Button>
                ))}
                <Button variant="ghost" className="max-sm:h-11" onClick={() => setCut(WHOLE)}>
                    {t('photo.edit.actions.reset.label')}
                </Button>
            </div>
        </Dialog>
    );
}
