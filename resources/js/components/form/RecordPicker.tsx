import { Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { request } from '../../lib/http';
import type { FormEntity } from '../../lib/record-form';
import { useStrings } from '../../lib/strings';
import { Picker } from './Picker';
import type { ControlProps, FormOption } from './types';
import { useRecordSearch } from './useRecordSearch';

type Props = ControlProps<string[]> & {
    urls: { options: string; conflicts: string };
    record?: string;
    onConfirm: (id: string) => void;
    onCreate?: (entity: FormEntity, take: (record: FormOption) => void) => void;
};
type Question = { text: string; chosen: FormOption[]; id: string };

export function RecordPicker({ id, field, value, error, urls, record, onChange, onShut, onConfirm, onCreate }: Props) {
    const t = useStrings();
    const { found, status, search } = useRecordSearch(urls.options, field.targets ?? []);
    const [chosen, setChosen] = useState(() => (field.options ?? []).filter((option) => value.includes(option.id)));
    const [question, setQuestion] = useState<Question | null>(null);
    const [query, setQuery] = useState('');
    const move = useRef<HTMLButtonElement>(null);
    const isAsking = useRef(false);
    const isShut = useRef(false);

    const isListed = ({ id }: Pick<FormOption, 'id'>) => chosen.some((option) => option.id === id);

    const choose = (next: FormOption[]) => {
        // A linked record that was deleted has no option to show. Its link stays.
        const unseen = field.multiple ? value.filter((id) => !isListed({ id })) : [];

        setChosen(next);
        onChange([...next.map((option) => option.id), ...unseen]);
    };

    // The list may close while it is still asked whether a record may move.
    const answered = () => {
        isAsking.current = false;

        if (isShut.current) {
            isShut.current = false;
            onShut?.(false);
        }
    };

    const pick = async (next: FormOption[]) => {
        const added = next.find((option) => !value.includes(option.id));

        if (added && field.asksBeforeMoving) {
            isAsking.current = true;
            const query = new URLSearchParams({ target: added.id, ...(record ? { record } : {}) });
            const { conflict } = await request<{ conflict: string | null }>(`${urls.conflicts}/${field.asksBeforeMoving}?${query}`).catch(() => ({ conflict: null }));

            if (conflict) {
                setQuestion({ text: conflict, chosen: next, id: added.id });

                return;
            }
        }

        choose(next);
        answered();
    };

    const options = query === '' ? [...chosen, ...found.filter((option) => !isListed(option))] : found;
    const isAllChosen = field.multiple && status === 'ready' && found.length > 0 && found.every(isListed);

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
                    empty={t(isAllChosen ? (query === '' ? 'form.search_more' : 'form.all_chosen') : { loading: 'form.loading', failed: 'form.failed', ready: 'form.no_results' }[status])}
                    isSearching={status === 'loading'}
                    disabled={field.readOnly}
                    invalid={error !== undefined}
                    describedBy={error && `${id}-error`}
                    className="min-w-0 flex-1"
                    onChange={(next) => void pick(next)}
                    onShut={
                        onShut &&
                        ((isCancelled) => {
                            if (isAsking.current) {
                                isShut.current = true;
                            } else {
                                onShut(isCancelled);
                            }
                        })
                    }
                    onOpen={() => {
                        setQuery('');
                        search('', 0);
                    }}
                    onSearch={(text) => {
                        setQuery(text);
                        search(text);
                    }}
                />
                {creates && onCreate && (
                    <Button variant="outline" size="icon" aria-label={creates.label} title={creates.label} className="size-9 shrink-0 text-muted-foreground max-sm:size-12" onClick={() => onCreate(creates.entity, (record) => choose([record]))}>
                        <Plus />
                    </Button>
                )}
            </div>
            <AlertDialog
                open={question !== null}
                onOpenChange={(open) => {
                    if (!open) {
                        setQuestion(null);
                        answered();
                    }
                }}
            >
                <AlertDialogContent initialFocus={move}>
                    <AlertDialogHeader>
                        <AlertDialogTitle>{t('form.move_title')}</AlertDialogTitle>
                        <AlertDialogDescription>{question?.text}</AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>{t('form.move_cancel')}</AlertDialogCancel>
                        <AlertDialogAction
                            ref={move}
                            onClick={() => {
                                if (question) {
                                    onConfirm(question.id);
                                    choose(question.chosen);
                                    setQuestion(null);
                                    answered();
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
