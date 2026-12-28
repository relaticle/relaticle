import { ChevronDown, Send, Sparkles, Trash, Undo2, X, type LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { ask, changeCompanies, type Change } from '../../lib/ask';
import { openAutofill } from '../../lib/autofill';
import { openExport } from '../../lib/export';
import { openMassSend } from '../../lib/mass-send';
import { focusSoon } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { Popover } from '../Popover';
import { Button, MenuButton, MenuItem } from '../ui';
import type { BulkAction, DeletedMode } from './types';
import type { Selection } from './useSelection';

const ICONS: Partial<Record<BulkAction['name'], LucideIcon>> = { massSend: Send, autofillSelected: Sparkles, restore: Undo2 };
const IN_MORE: BulkAction['name'][] = ['delete', 'force-delete'];
const FOR_DELETED: BulkAction['name'][] = ['restore', 'force-delete'];

type Props = { actions: BulkAction[]; selection: Selection; deleted: DeletedMode; url: string; onChanged: () => void };

export function BulkBar({ actions, selection, deleted, url, onChanged }: Props) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);
    const { ids, clear } = selection;
    const count = t('bulk_bar.selected_count', { count: ids.length });
    const fitting = actions.filter(({ name }) => (FOR_DELETED.includes(name) ? deleted !== null : name !== 'delete' || deleted !== 'only'));
    const direct = fitting.filter(({ name }) => !IN_MORE.includes(name));
    const more = fitting.filter(({ name }) => IN_MORE.includes(name));

    const run = ({ name, question }: BulkAction) => {
        if (name === 'export') {
            openExport(ids);

            return;
        }

        if (name === 'massSend') {
            void openMassSend(url, ids);

            return;
        }

        if (!question) {
            openAutofill({ ids, onDone: clear });

            return;
        }

        ask({
            ...question,
            tone: IN_MORE.includes(name) ? 'danger' : undefined,
            run: async () => {
                await changeCompanies(url, name as Change, ids);
                clear();
                onChanged();
            },
        });
    };

    if (ids.length === 0) {
        return null;
    }

    return (
        <div role="toolbar" aria-label={t('bulk_bar.label')} className="fi-bulk-bar">
            <button
                type="button"
                className="fi-bulk-bar-selection"
                aria-label={`${count}. ${t('bulk_bar.clear')}`}
                onClick={() => {
                    clear();
                    focusSoon('.fi-ta-page-checkbox');
                }}
            >
                <span className="fi-bulk-bar-count">{new Intl.NumberFormat(document.documentElement.lang || undefined).format(ids.length)}</span>
                <span className="fi-bulk-bar-selected">{t('bulk_bar.selected')}</span>
                <X className="fi-icon fi-size-md fi-bulk-bar-clear" />
            </button>
            <span className="sr-only" role="status" aria-live="polite">
                {count}
            </span>
            {fitting.length > 0 && (
                <div className="fi-bulk-bar-actions">
                    {direct.map((action) => (
                        <Button key={action.name} tone={action.name === 'massSend' ? 'primary' : 'gray'} icon={ICONS[action.name]} onClick={() => run(action)}>
                            {action.label}
                        </Button>
                    ))}
                    {more.length > 0 && (
                        <div>
                            <MenuButton isOpen={isOpen} onClick={() => setIsOpen(!isOpen)}>
                                {t('bulk_bar.more')}
                                <ChevronDown className="fi-icon fi-size-sm" />
                            </MenuButton>
                            {isOpen && (
                                <Popover title={t('bulk_bar.more')} role="menu" align="end" gap={8} detached className="fi-dropdown-panel" onClose={() => setIsOpen(false)}>
                                    <div className="fi-dropdown-list">
                                        {more.map((action) => (
                                            <MenuItem
                                                key={action.name}
                                                icon={Trash}
                                                danger
                                                onClick={() => {
                                                    setIsOpen(false);
                                                    run(action);
                                                }}
                                            >
                                                {action.label}
                                            </MenuItem>
                                        ))}
                                    </div>
                                </Popover>
                            )}
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}
