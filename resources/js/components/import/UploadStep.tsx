import { router } from '@inertiajs/react';
import { BookOpen, Columns3, ExternalLink, ListOrdered, LoaderCircle, Trash, Upload, type LucideIcon } from 'lucide-react';
import { useEffect, useRef, useState, type DragEvent } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { useFrame } from '../../lib/frame';
import { Refused, request } from '../../lib/http';
import { useStrings } from '../../lib/strings';
import { cardLook, navButton, StepNav } from './parts';
import type { FoundFile, WizardPage } from './types';

export function UploadStep({ page }: { page: WizardPage }) {
    const t = useStrings();
    const url = `${useFrame().url}/imports`;
    const [file, setFile] = useState<FoundFile | null>(null);
    const [problem, setProblem] = useState<string | null>(null);
    const [isReading, setIsReading] = useState(false);
    const [isLeaving, setIsLeaving] = useState(false);
    const upload = useRef<AbortController | null>(null);

    useEffect(() => () => upload.current?.abort(), []);

    const read = async (chosen: File | undefined) => {
        if (!chosen || isReading) {
            return;
        }

        if (chosen.size > page.maxBytes) {
            setProblem(t('upload.too_large'));

            return;
        }

        const { signal } = (upload.current = new AbortController());
        const body = new FormData();

        body.append('file', chosen);
        setProblem(null);
        setIsReading(true);

        try {
            setFile(await request<FoundFile>(`${url}/${page.type}`, { method: 'POST', body, signal }));
        } catch (failure) {
            if (signal.aborted) {
                return;
            }

            setProblem((failure instanceof Refused && Object.values(failure.errors)[0]) || t('upload.failed'));
        }

        setIsReading(false);
    };

    const remove = (found: FoundFile) => {
        setFile(null);
        router.delete(`${url}/${found.id}`, { preserveScroll: true });
    };

    return (
        <>
            <div className="flex min-h-48 flex-1 flex-col">{file ? <Found file={file} onRemove={() => remove(file)} /> : <DropZone problem={problem} isReading={isReading} onFile={(chosen) => void read(chosen)} />}</div>
            <StepNav className="items-center justify-between">
                <a href={page.guideUrl} target="_blank" rel="noopener" className="inline-flex items-center gap-1.5 text-sm text-gray-500 transition-colors hover:text-primary-600 max-sm:min-h-12 max-sm:pr-2 tablet:min-h-11 dark:text-gray-400 dark:hover:text-primary-400">
                    <BookOpen className="size-4" />
                    {t('upload.guide')}
                    <ExternalLink className="size-3" />
                </a>
                <Button
                    className={navButton}
                    disabled={!file || isLeaving}
                    onClick={() => file && router.visit(file.url, { replace: true, onStart: () => setIsLeaving(true), onFinish: () => setIsLeaving(false) })}
                >
                    {isLeaving ? t('upload.processing') : t('actions.continue.label')}
                </Button>
            </StepNav>
        </>
    );
}

function DropZone({ problem, isReading, onFile }: { problem: string | null; isReading: boolean; onFile: (file: File | undefined) => void }) {
    const t = useStrings();
    const [isOver, setIsOver] = useState(false);
    const input = useRef<HTMLInputElement>(null);

    const leave = ({ currentTarget, relatedTarget }: DragEvent) => {
        if (!(relatedTarget instanceof Node && currentTarget.contains(relatedTarget))) {
            setIsOver(false);
        }
    };

    return (
        <div
            aria-busy={isReading}
            className={cn(
                'relative grid flex-1 place-items-center rounded-xl border border-dashed p-6 transition-all duration-200 md:p-12',
                isOver ? 'border-primary-500 bg-primary-50 ring-2 ring-primary-500/20 dark:bg-primary-950' : 'border-gray-300 bg-gray-50 dark:border-gray-700 dark:bg-gray-900',
            )}
            onDragOver={(event) => {
                event.preventDefault();
                setIsOver(true);
            }}
            onDragLeave={leave}
            onDrop={(event) => {
                event.preventDefault();
                setIsOver(false);
                onFile(event.dataTransfer.files[0]);
            }}
        >
            <input
                ref={input}
                type="file"
                accept=".csv,text/csv"
                aria-label={t('upload.choose_label')}
                className="hidden"
                onChange={({ target }) => {
                    onFile(target.files?.[0]);
                    // The same file can be chosen again once it is fixed.
                    target.value = '';
                }}
            />
            {/* It keeps its place while the file is read, so nothing under it moves. */}
            <div className={cn('flex flex-col items-center text-center', isReading && 'invisible')}>
                <Upload strokeWidth={1.75} className="size-12 text-gray-400 dark:text-gray-600" />
                <p className="mt-6 text-sm text-gray-700 max-sm:hidden dark:text-gray-400">{t('upload.drop')}</p>
                <p className="mt-2 text-xs text-gray-500 dark:text-gray-400">{t('upload.limits')}</p>
                <div className="mt-6 flex w-full max-w-xs items-center gap-4 max-sm:hidden">
                    <div className="flex-1 border-t border-dashed border-gray-300 dark:border-gray-600" />
                    <span className="text-sm text-gray-500 dark:text-gray-400">{t('upload.or')}</span>
                    <div className="flex-1 border-t border-dashed border-gray-300 dark:border-gray-600" />
                </div>
                <Button variant="outline" className="mt-6 h-9 px-3 max-sm:h-12 max-sm:rounded-xl max-sm:px-6 max-sm:text-base" onClick={() => input.current?.click()}>
                    {t('upload.choose')}
                </Button>
                {problem && (
                    <p role="alert" className="mt-3 text-sm text-danger-600 dark:text-danger-400">
                        {problem}
                    </p>
                )}
            </div>
            {isReading && (
                <div role="status" className="absolute inset-0 flex flex-col items-center justify-center text-center">
                    <LoaderCircle className="size-10 animate-spin text-primary-500" />
                    <p className="mt-4 text-sm font-medium text-gray-700 dark:text-gray-300">{t('upload.analyzing')}</p>
                    <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">{t('upload.detecting')}</p>
                </div>
            )}
        </div>
    );
}

function Found({ file, onRemove }: { file: FoundFile; onRemove: () => void }) {
    const t = useStrings();

    return (
        <div className="flex flex-1 items-center justify-center rounded-xl border border-dashed border-gray-200 p-4 md:p-12 dark:border-gray-700">
            <div data-slot="import-file" className={cn(cardLook, 'w-full max-w-sm p-5 shadow-sm dark:bg-gray-800')}>
                <div className="flex items-start justify-between gap-2">
                    <div className="min-w-0">
                        <p className="text-sm font-medium wrap-anywhere text-gray-950 dark:text-white">{file.name}</p>
                        <p className="text-xs text-gray-500 dark:text-gray-400">{file.kind}</p>
                    </div>
                    <Button variant="ghost" size="icon-sm" aria-label={t('actions.remove_file')} title={t('actions.remove_file')} className="text-gray-400 hover:text-danger-500 max-sm:-my-3 max-sm:-mr-3 max-sm:size-11" onClick={onRemove}>
                        <Trash />
                    </Button>
                </div>
                <div className="my-4 border-t border-dashed border-gray-200 dark:border-gray-700" />
                <div className="grid grid-cols-2 gap-3">
                    <Total icon={Columns3} label={t('upload.columns_found')} value={file.columnCount} />
                    <Total icon={ListOrdered} label={t('upload.rows_found')} value={file.rowCount} />
                </div>
                {file.columns.length > 0 && (
                    <div className="mt-4 border-t border-dashed border-gray-200 pt-4 dark:border-gray-700">
                        <p className="mb-2 text-xs text-gray-500 dark:text-gray-400">{t('upload.columns')}</p>
                        <div className="flex flex-wrap gap-1.5">
                            {file.columns.map((column, index) => (
                                <span key={index} className={tagLook}>
                                    {column}
                                </span>
                            ))}
                            {file.more && <span className={cn(tagLook, 'text-gray-500 dark:text-gray-400')}>{file.more}</span>}
                        </div>
                    </div>
                )}
            </div>
        </div>
    );
}

function Total({ icon: Icon, label, value }: { icon: LucideIcon; label: string; value: string | number }) {
    return (
        <div className="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
            <p className="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                <Icon className="size-3.5" />
                {label}
            </p>
            <p className="mt-1 text-xl font-semibold text-gray-950 dark:text-white">{value}</p>
        </div>
    );
}

const tagLook = 'inline-flex items-center rounded bg-gray-100 px-2 py-0.5 text-xs text-gray-600 dark:bg-gray-700 dark:text-gray-300';
