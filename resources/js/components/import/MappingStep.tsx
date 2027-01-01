import { router } from '@inertiajs/react';
import { Eye, MoveRight, TriangleAlert } from 'lucide-react';
import { memo, useCallback, useMemo, useState } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { useStrings } from '../../lib/strings';
import { tellFailure } from '../../lib/toast';
import { Dialog } from '../Dialog';
import { nameOf } from './names';
import { cardLook, capsLook, headLook, navButton, panelLook, StepNav } from './parts';
import { TargetPicker } from './TargetPicker';
import type { ColumnMapping, Mapping, Target } from './types';

type Props = { url: string; mapping: Mapping; onStartOver: () => void };

export function MappingStep({ url, mapping: { columns, targets, mapping: saved, matchers, warning }, onStartOver }: Props) {
    const t = useStrings();
    const [mapping, setMapping] = useState(saved);
    const [shown, setShown] = useState(0);
    const [isAsking, setIsAsking] = useState(false);
    const [isSaving, setIsSaving] = useState(false);
    const filled = mapping.filter((column) => column.entityLink === null).map((column) => column.target);
    const missing = targets.filter((target) => target.isRequired && !filled.includes(target.key));
    const findsRecords = matchers.length === 0 || matchers.some((matcher) => filled.includes(matcher));
    const used = useMemo(() => new Set(mapping.map(nameOf)), [mapping]);

    const map = useCallback((source: string, target: string | null, entityLink: string | null = null) => {
        setMapping((current) => {
            if (target === null) {
                return current.filter((column) => column.source !== source);
            }

            const next: ColumnMapping = { source, target, entityLink, dateFormat: null, numberFormat: null };

            return current.some((column) => column.source === source) ? current.map((column) => (column.source === source ? next : column)) : [...current, next];
        });
    }, []);

    const save = () => {
        setIsAsking(false);
        router.put(`${url}/mapping`, { columns: mapping }, { onStart: () => setIsSaving(true), onError: () => void tellFailure(), onFinish: () => setIsSaving(false) });
    };

    return (
        <>
            <div className="flex min-h-48 flex-1 flex-col gap-4 md:overflow-hidden">
                <div className="flex min-h-0 flex-1 gap-4">
                    <div className={panelLook}>
                        <div className={cn(headLook, capsLook, 'flex shrink-0 items-center max-md:hidden')}>
                            <span className="flex-1">{t('mapping.column')}</span>
                            <span className="w-6" />
                            <span className="flex flex-1 justify-end">
                                <span className="w-52">{t('mapping.target')}</span>
                            </span>
                        </div>
                        <ul className="flex-1 md:overflow-y-auto">
                            {columns.map((column, index) => (
                                <Row key={column.name} index={index} name={column.name} sample={column.samples[0] ?? ''} mapped={mapping.find(({ source }) => source === column.name)} targets={targets} used={used} isShown={index === shown} onShow={setShown} onMap={map} />
                            ))}
                        </ul>
                    </div>
                    <div className={cn(cardLook, 'w-56 shrink-0 max-md:hidden')}>
                        <div className={cn(headLook, capsLook, 'flex items-center justify-between gap-2')}>
                            {t('mapping.preview')}
                            <Eye className="size-3.5 text-gray-400" />
                        </div>
                        <p className="truncate border-b border-gray-200 bg-primary-50/50 px-3 py-1.5 text-xs font-medium text-gray-900 dark:border-gray-700 dark:bg-primary-950/20 dark:text-white">{columns[shown]?.name}</p>
                        <ul key={shown} className="flex-1 overflow-y-auto">
                            {columns[shown]?.samples.map((sample, index) => (
                                <li key={index} className="truncate border-b border-gray-100 px-3 py-1.5 text-xs text-gray-600 last:border-b-0 dark:border-gray-800 dark:text-gray-300">
                                    {sample || '—'}
                                </li>
                            ))}
                        </ul>
                        <p className={cn(headLook, 'border-t border-b-0 py-1.5 text-[0.625rem] text-gray-500 dark:text-gray-400')}>{t('mapping.samples')}</p>
                    </div>
                </div>
                {missing.length > 0 && (
                    <div className="flex items-center gap-2 rounded-xl border border-warning-200 bg-warning-50 px-3 py-2 dark:border-warning-800 dark:bg-warning-950/50">
                        <TriangleAlert className="size-4 shrink-0 text-warning-500" />
                        <p className="text-xs text-warning-700 dark:text-warning-300">
                            <span className="font-medium text-warning-800 dark:text-warning-200">{t('mapping.required')}</span> {missing.map((target) => target.label).join(', ')}
                        </p>
                    </div>
                )}
            </div>
            <StepNav>
                <Button variant="outline" className={navButton} onClick={onStartOver}>
                    {t('actions.start_over.label')}
                </Button>
                <Button className={navButton} disabled={missing.length > 0 || isSaving} onClick={() => (findsRecords ? save() : setIsAsking(true))}>
                    {t('actions.continue.label')}
                </Button>
            </StepNav>
            {isAsking && (
                <Dialog heading={t('actions.continue.heading')} description={warning} submit={t('actions.continue.submit')} cancel={t('actions.continue.back')} onSubmit={save} onClose={() => setIsAsking(false)} />
            )}
        </>
    );
}

type RowProps = {
    index: number;
    name: string;
    sample: string;
    mapped: ColumnMapping | undefined;
    targets: Target[];
    used: Set<string>;
    isShown: boolean;
    onShow: (index: number) => void;
    onMap: (source: string, target: string | null, entityLink?: string | null) => void;
};

const Row = memo(function Row({ index, name, sample, mapped, targets, used, isShown, onShow, onMap }: RowProps) {
    return (
        <li
            data-slot="import-column"
            className={cn('flex gap-1.5 border-b border-gray-100 px-3 py-2.5 transition-colors last:border-b-0 max-md:flex-col max-sm:gap-2 max-sm:px-4 max-sm:py-3 md:items-center md:gap-0 md:py-2 dark:border-gray-800', isShown && 'sm:bg-primary-50/50 sm:dark:bg-primary-950/20')}
            onMouseEnter={() => onShow(index)}
            onFocus={() => onShow(index)}
        >
            <div className="min-w-0 flex-1">
                <p className="text-sm wrap-break-word text-gray-900 max-sm:text-base/6 max-sm:font-medium md:truncate dark:text-white">{name}</p>
                <p className="truncate text-xs text-gray-500 max-sm:text-sm/5 md:hidden dark:text-gray-400">{sample}</p>
            </div>
            <MoveRight className="mx-1 size-4 text-gray-300 max-md:hidden dark:text-gray-600" />
            <div className="flex justify-end md:flex-1">
                <TargetPicker column={name} mapped={mapped} targets={targets} used={used} onMap={(target, entityLink) => onMap(name, target, entityLink)} />
            </div>
        </li>
    );
});
