import { cn } from 'cn';
import { ImagePlus, Upload } from 'lucide-react';
import { useId, useRef, useState } from 'react';
import { cutOut, WHOLE } from '../../lib/photo';
import { useStrings } from '../../lib/strings';

export type Logo = { file: File; url: string };
export type LogoRules = { types: string[]; maxBytes: number; description: string; tooLarge: string; wrongType: string };

type Props = { label: string; rules: LogoRules; logo: Logo | null; refusal?: string; onChange: (logo: Logo | null) => void };

// Picks the logo or takes one that is dropped on it. It leaves with the rest of the form.
export function LogoPicker({ label, rules, logo, refusal, onChange }: Props) {
    const t = useStrings();
    const id = useId();
    const input = useRef<HTMLInputElement>(null);
    const tile = useRef<HTMLButtonElement>(null);
    const [isDragging, setIsDragging] = useState(false);
    const [problem, setProblem] = useState<string | null>(null);
    const error = problem ?? refusal;

    const change = (next: Logo | null) => {
        if (logo) {
            URL.revokeObjectURL(logo.url);
        }

        setProblem(null);
        onChange(next);
    };

    const take = async (file?: File) => {
        if (!file) {
            return;
        }

        if (!rules.types.includes(file.type)) {
            setProblem(rules.wrongType.replace(':mime', file.type || file.name));
        } else if (file.size > rules.maxBytes) {
            setProblem(rules.tooLarge);
        } else {
            try {
                const { file: square } = await cutOut(await createImageBitmap(file), WHOLE, file);

                change({ file: square, url: URL.createObjectURL(square) });
            } catch {
                setProblem(t('logo.failed'));
            }
        }
    };

    return (
        <div role="group" aria-labelledby={`${id}-label`} className="flex items-center gap-4">
            <button
                ref={tile}
                type="button"
                aria-label={t(logo ? 'logo.replace' : 'logo.upload')}
                aria-describedby={`${id}-description`}
                className={cn(
                    'group relative flex size-16 shrink-0 items-center justify-center overflow-hidden rounded-xl border border-dashed bg-gray-50 transition duration-150 outline-none focus-visible:ring-2 focus-visible:ring-primary-500 dark:bg-white/5',
                    isDragging
                        ? 'border-primary-500 bg-primary-50 text-primary-600 ring-4 ring-primary-500/15 dark:border-primary-400 dark:bg-primary-500/10 dark:text-primary-400'
                        : logo
                          ? 'border-transparent'
                          : 'border-gray-300 text-gray-400 hover:border-primary-400 hover:text-primary-500 dark:border-white/15 dark:text-gray-500 dark:hover:border-primary-400 dark:hover:text-primary-400',
                )}
                onClick={() => input.current?.click()}
                onDragOver={(event) => {
                    event.preventDefault();
                    setIsDragging(true);
                }}
                onDragLeave={() => setIsDragging(false)}
                onDrop={(event) => {
                    event.preventDefault();
                    setIsDragging(false);
                    void take(event.dataTransfer.files[0]);
                }}
            >
                {logo ? (
                    <>
                        <img src={logo.url} alt="" className="absolute inset-0 size-full object-cover" />
                        <span className="absolute inset-0 flex items-center justify-center bg-gray-950/50 text-white opacity-0 transition duration-150 group-hover:opacity-100 group-focus-visible:opacity-100">
                            <Upload className="size-5" />
                        </span>
                    </>
                ) : (
                    <ImagePlus className="size-6" />
                )}
            </button>
            <div className="min-w-0 text-sm">
                <p id={`${id}-label`} className="font-medium text-gray-950 dark:text-white">
                    {label}
                </p>
                <p id={`${id}-description`} className="text-gray-500 dark:text-gray-400">
                    {rules.description}
                </p>
                {logo && (
                    <button
                        type="button"
                        className="relative mt-1 text-xs font-medium text-gray-500 transition after:absolute after:-inset-3 hover:text-danger-600 dark:text-gray-400 dark:hover:text-danger-400"
                        onClick={() => {
                            change(null);
                            tile.current?.focus();
                        }}
                    >
                        {t('logo.remove')}
                    </button>
                )}
                {error && (
                    <p role="alert" className="mt-2 text-destructive">
                        {error}
                    </p>
                )}
            </div>
            <input
                ref={input}
                type="file"
                tabIndex={-1}
                aria-hidden="true"
                accept={rules.types.join(',')}
                className="sr-only"
                onChange={({ target }) => {
                    void take(target.files?.[0]);
                    target.value = '';
                }}
            />
        </div>
    );
}
