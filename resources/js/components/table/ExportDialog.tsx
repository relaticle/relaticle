import { useId, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { EXPORT_REQUESTED } from '../../lib/export';
import { request } from '../../lib/http';
import { useStrings } from '../../lib/strings';
import { showToast, tellFailure, type Toast } from '../../lib/toast';
import { useWindowEvent } from '../../lib/window-event';
import { Dialog } from '../Dialog';

type ExportColumn = { name: string; label: string };
type Choice = ExportColumn & { original: string; isOn: boolean };

export function ExportDialog({ url }: { url: string }) {
    const t = useStrings();
    const id = useId();
    const [ids, setIds] = useState<string[]>();
    const [choices, setChoices] = useState<Choice[] | null>(null);
    const [busy, setBusy] = useState(false);

    useWindowEvent<{ ids?: string[] }>(EXPORT_REQUESTED, async (asked) => {
        try {
            const columns = await request<ExportColumn[]>(`${url}/export`);

            setIds(asked.ids);
            setChoices(columns.map((column) => ({ ...column, original: column.label, isOn: true })));
        } catch {
            tellFailure();
        }
    });

    if (!choices) {
        return null;
    }

    const change = (name: string, changed: Partial<Choice>) => setChoices(choices.map((choice) => (choice.name === name ? { ...choice, ...changed } : choice)));
    const turnAll = (isOn: boolean) => setChoices(choices.map((choice) => ({ ...choice, isOn })));
    const picked = choices.filter(({ isOn }) => isOn);

    const start = async () => {
        if (picked.length === 0) {
            showToast({ status: 'danger', title: t('no_columns.title'), body: t('no_columns.body') });

            return;
        }

        setBusy(true);

        try {
            const toast = await request<Toast | null>(`${url}/export${window.location.search}`, { method: 'POST', body: { columns: picked.map(({ name, label }) => ({ name, label })), ids } });

            if (toast) {
                showToast(toast);
            } else {
                window.Livewire?.dispatch('notificationsSent');
            }

            setChoices(null);
        } catch {
            tellFailure();
        } finally {
            setBusy(false);
        }
    };

    return (
        <Dialog heading={t('company.pages.list.actions.export.heading')} submit={t('export.actions.export.label')} width="md" busy={busy} onSubmit={() => void start()} onClose={() => setChoices(null)}>
            <div role="group" aria-labelledby={id} className="flex flex-col gap-2">
                <div className="flex min-h-8 items-center gap-2">
                    <span id={id} className="mr-auto text-sm font-medium">
                        {t('export.form.columns.label')}
                    </span>
                    {picked.length < choices.length && (
                        <Button variant="link" size="sm" onClick={() => turnAll(true)}>
                            {t('export.form.columns.actions.select_all.label')}
                        </Button>
                    )}
                    {picked.length > 0 && (
                        <Button variant="link" size="sm" onClick={() => turnAll(false)}>
                            {t('export.form.columns.actions.deselect_all.label')}
                        </Button>
                    )}
                </div>
                {choices.map(({ name, label, original, isOn }) => (
                    <div key={name} className="flex items-center gap-3">
                        <Checkbox aria-label={t('export.form.columns.form.is_enabled.label', { column: original })} checked={isOn} onCheckedChange={(checked) => change(name, { isOn: checked })} />
                        <Input
                            type="text"
                            aria-label={t('export.form.columns.form.label.label', { column: original })}
                            value={label}
                            placeholder={original}
                            required={isOn}
                            disabled={!isOn}
                            maxLength={255}
                            className="h-9 max-sm:h-11 max-sm:text-base"
                            onChange={(event) => change(name, { label: event.target.value })}
                        />
                    </div>
                ))}
            </div>
        </Dialog>
    );
}
