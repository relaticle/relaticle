import { useRef, useState } from 'react';
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog';
import { request } from '../../lib/http';
import { useStrings } from '../../lib/strings';
import { Picker } from './Picker';
import type { ControlProps, FormOption } from './types';

const TYPING_DELAY = 250;

type Props = ControlProps<string[]> & { urls: { options: string; conflicts: string }; record?: string; onConfirm: (id: string) => void };
type Question = { text: string; chosen: FormOption[]; id: string };

export function RecordPicker({ id, field, value, error, urls, record, onChange, onConfirm }: Props) {
    const t = useStrings();
    const [found, setFound] = useState<FormOption[]>([]);
    const [status, setStatus] = useState<'loading' | 'ready' | 'failed'>('loading');
    const [chosen, setChosen] = useState(() => (field.options ?? []).filter((option) => value.includes(option.id)));
    const [question, setQuestion] = useState<Question | null>(null);
    const [query, setQuery] = useState('');
    const running = useRef<{ timer?: number; request?: AbortController }>({});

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
        setChosen(next);
        onChange(next.map((option) => option.id));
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

    const isListed = (option: FormOption) => chosen.some((other) => other.id === option.id);
    const options = query === '' ? [...chosen, ...found.filter((option) => !isListed(option))] : found;

    return (
        <>
            <Picker
                id={id}
                label={field.label}
                options={options}
                chosen={chosen}
                isMultiple={field.multiple}
                placeholder={field.placeholder ?? t('form.choose_record')}
                searchLabel={t('form.search_records')}
                empty={t({ loading: 'form.loading', failed: 'form.failed', ready: 'form.no_results' }[status])}
                disabled={field.readOnly}
                invalid={error !== undefined}
                describedBy={error && `${id}-error`}
                onChange={(next) => void pick(next)}
                onOpen={() => search('', 0)}
                onSearch={search}
            />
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
