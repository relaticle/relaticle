import { Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { request } from '../../lib/http';
import type { FormEntity } from '../../lib/record-form';
import { useStrings } from '../../lib/strings';
import { Picker } from './Picker';
import type { ControlProps, FormOption } from './types';

const TYPING_DELAY = 250;

type Props = ControlProps<string[]> & {
    urls: { options: string; conflicts: string };
    record?: string;
    onConfirm: (id: string) => void;
    onCreate?: (entity: FormEntity, take: (record: FormOption) => void) => void;
};
type Question = { text: string; chosen: FormOption[]; id: string };

export function RecordPicker({ id, field, value, error, urls, record, onChange, onConfirm, onCreate }: Props) {
    const t = useStrings();
    const [found, setFound] = useState<FormOption[]>([]);
    const [status, setStatus] = useState<'loading' | 'ready' | 'failed'>('loading');
    const [chosen, setChosen] = useState(() => (field.options ?? []).filter((option) => value.includes(option.id)));
    const [question, setQuestion] = useState<Question | null>(null);
    const [query, setQuery] = useState('');
    const running = useRef<{ timer?: number; request?: AbortController }>({});

    const isListed = ({ id }: Pick<FormOption, 'id'>) => chosen.some((option) => option.id === id);

    const search = (text: string, delay = TYPING_DELAY) => {
        setQuery(text);
        setStatus('loading');
        clearTimeout(running.current.timer);
        running.current.request?.abort();
        running.current.timer = window.setTimeout(async () => {
            const asked = (running.current.request = new AbortController());
            const query = new URLSearchParams([...(field.targets ?? []).map((target) => ['types[]', target]), ['search', text]]);

            try {
                setFound(await request<FormOption[]>(`${urls.options}?${query}`, { signal: asked.signal }));
                setStatus('ready');
            } catch {
                if (!asked.signal.aborted) {
                    setFound([]);
                    setStatus('failed');
                }
            }
        }, delay);
    };

    const choose = (next: FormOption[]) => {
        // A linked record that was deleted has no option to show. Its link stays.
        const unseen = field.multiple ? value.filter((id) => !isListed({ id })) : [];

        setChosen(next);
        onChange([...next.map((option) => option.id), ...unseen]);
    };

    const pick = async (next: FormOption[]) => {
        const added = next.find((option) => !value.includes(option.id));

        if (added && field.asksBeforeMoving) {
            const query = new URLSearchParams({ target: added.id, ...(record ? { record } : {}) });
            const { conflict } = await request<{ conflict: string | null }>(`${urls.conflicts}/${field.asksBeforeMoving}?${query}`).catch(() => ({ conflict: null }));

            if (conflict) {
                setQuestion({ text: conflict, chosen: next, id: added.id });

                return;
            }
        }

        choose(next);
    };

    const options = query === '' ? [...chosen, ...found.filter((option) => !isListed(option))] : found;

    const { creates } = field;

    return (
        <>
            <div className="flex items-start gap-2">
                <Picker
                    id={id}
                    label={field.label}
                    options={options}
                    chosen={chosen}
                    isMultiple={field.multiple}
                    isOrdered={field.type !== 'records'}
                    isOneLine
                    placeholder={field.placeholder ?? t('form.choose_record')}
                    searchLabel={t('form.search_records')}
                    empty={t({ loading: 'form.loading', failed: 'form.failed', ready: 'form.no_results' }[status])}
                    disabled={field.readOnly}
                    invalid={error !== undefined}
                    describedBy={error && `${id}-error`}
                    className="min-w-0 flex-1"
                    onChange={(next) => void pick(next)}
                    onOpen={() => search('', 0)}
                    onSearch={search}
                />
                {creates && onCreate && (
                    <Button variant="outline" size="icon" aria-label={creates.label} title={creates.label} className="size-9 shrink-0 text-muted-foreground max-sm:size-12" onClick={() => onCreate(creates.entity, (record) => choose([record]))}>
                        <Plus />
                    </Button>
                )}
            </div>
            <AlertDialog open={question !== null} onOpenChange={(open) => !open && setQuestion(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>{t('form.move_title')}</AlertDialogTitle>
                        <AlertDialogDescription>{question?.text}</AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>{t('form.move_cancel')}</AlertDialogCancel>
                        <AlertDialogAction
                            onClick={() => {
                                if (question) {
                                    onConfirm(question.id);
                                    choose(question.chosen);
                                    setQuestion(null);
                                }
                            }}
                        >
                            {t('form.move')}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}
