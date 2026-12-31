import { cn } from 'cn';
import { ImagePlus, Upload } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import { FieldError } from '@/components/ui/field';
import { useObjectUrl } from '../../lib/object-url';
import { cutOut, WHOLE } from '../../lib/photo';
import { useStrings } from '../../lib/strings';

export type LogoRules = { types: string[]; kilobytes: number };

type Props = {
    label: string;
    saved?: string | null;
    // Undefined until something is picked, and null once the logo is taken away.
    logo: File | null | undefined;
    rules: LogoRules;
    error?: string;
    onPick: (logo: File | null) => void;
};

// A square logo. What is picked is cut to its middle.
export function LogoField({ label, saved = null, logo, rules, error, onPick }: Props) {
    const t = useStrings();
    const id = useId();
    const input = useRef<HTMLInputElement>(null);
    const [isOver, setIsOver] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    const picked = useObjectUrl(logo);
    const shown = logo === undefined ? saved : picked;
    const note = problem ?? error;

    const pick = async (file: File | undefined) => {
        if (!file) {
            return;
        }

        if (!rules.types.includes(file.type)) {
            setProblem(t('logo.wrong_type', { type: file.type || file.name }));
        } else if (file.size > rules.kilobytes * 1024) {
            setProblem(t('logo.too_large'));
        } else {
            try {
                const { file: cut } = await cutOut(await createImageBitmap(file), WHOLE, { name: `${file.name.replace(/\.[^.]+$/, '')}.png`, type: 'image/png' });

                setProblem(null);
                onPick(cut);
            } catch {
                setProblem(t('logo.failed'));
            }
        }
    };

    return (
        <div role="group" aria-labelledby={`${id}-label`} className="flex items-center gap-4">
            <label
                className={cn(
                    'group/logo relative flex size-16 shrink-0 cursor-pointer items-center justify-center overflow-hidden rounded-xl border border-dashed bg-gray-50 transition has-focus-visible:border-ring has-focus-visible:ring-3 has-focus-visible:ring-ring/50 dark:bg-white/5',
                    shown ? 'border-transparent' : 'border-gray-300 text-gray-400 hover:border-primary-400 hover:text-primary-500 dark:border-white/15 dark:text-gray-500 dark:hover:border-primary-400 dark:hover:text-primary-400',
                    isOver && 'border-primary-500 bg-primary-50 text-primary-600 ring-4 ring-primary-500/15 dark:border-primary-400 dark:bg-primary-500/10 dark:text-primary-400',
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
                    ref={input}
                    type="file"
                    accept={rules.types.join(',')}
                    aria-label={t(shown ? 'logo.replace' : 'logo.upload')}
                    aria-invalid={note ? true : undefined}
                    aria-describedby={`${id}-text${note ? ` ${id}-error` : ''}`}
                    className="sr-only"
                    onChange={({ target }) => {
                        void pick(target.files?.[0]);
                        target.value = '';
                    }}
                />
                {shown ? (
                    <>
                        <img src={shown} alt="" className="absolute inset-0 size-full object-cover" />
                        <span className="absolute inset-0 flex items-center justify-center bg-gray-950/50 text-white opacity-0 transition group-hover/logo:opacity-100 group-has-focus-visible/logo:opacity-100">
                            <Upload className="size-5" />
                        </span>
                    </>
                ) : (
                    <ImagePlus className="size-6" />
                )}
            </label>
            <div className="min-w-0">
                <p id={`${id}-label`} className="text-sm/5 font-medium">
                    {label}
                </p>
                <p id={`${id}-text`} className="text-sm/5 text-gray-500 dark:text-gray-400">
                    {t('logo.description')}
                </p>
                {shown && (
                    <button
                        type="button"
                        className="touch-target relative mt-1 flex text-xs font-medium text-gray-500 outline-none transition hover:text-danger-600 focus-visible:underline max-sm:-mb-3 max-sm:h-11 max-sm:items-center max-sm:text-sm dark:text-gray-400 dark:hover:text-danger-400"
                        onClick={() => {
                            setProblem(null);
                            onPick(null);
                            input.current?.focus();
                        }}
                    >
                        {t('logo.remove')}
                    </button>
                )}
                {note && (
                    <FieldError id={`${id}-error`} className="mt-2">
                        {note}
                    </FieldError>
                )}
            </div>
        </div>
    );
}
