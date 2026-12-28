import { ChevronLeft, Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { openDialog } from '../../lib/dialogs';
import { useStrings } from '../../lib/strings';
import { PathIcon } from '../PathIcon';
import { Popover } from '../Popover';
import { IconButton, MenuItem } from '../ui';
import { HiddenColumns } from './HiddenColumns';
import type { AttributeType } from './types';
import type { CompaniesTable } from './useCompaniesTable';

export function AddColumn({ table, types }: { table: CompaniesTable; types: AttributeType[] }) {
    const t = useStrings();
    const trigger = useRef<HTMLButtonElement>(null);
    const [isOpen, setIsOpen] = useState(false);
    const [isCreating, setIsCreating] = useState(false);
    const hidden = table.state.columns.filter((column) => !column.shown);

    if (hidden.length === 0 && types.length === 0) {
        return null;
    }

    const close = () => {
        setIsOpen(false);
        setIsCreating(false);
    };

    return (
        <span className="fi-ta-add-column">
            <button ref={trigger} type="button" data-pop-trigger aria-haspopup="menu" aria-expanded={isOpen} className="fi-ta-add-column-trigger" onClick={() => setIsOpen(!isOpen)}>
                <Plus className="fi-icon fi-size-md" />
                <span>{t('views.add_column')}</span>
            </button>
            {isOpen &&
                createPortal(
                    <Popover
                        key={isCreating ? 'types' : 'columns'}
                        title={t(isCreating ? 'views.create_attribute' : 'views.add_column')}
                        label={t('views.add_column')}
                        role="group"
                        align="end"
                        gap={2}
                        detached
                        anchor={trigger.current}
                        className="fi-dropdown-panel fi-width-xs fi-ta-add-column-menu"
                        onClose={close}
                        onBack={isCreating ? () => setIsCreating(false) : undefined}
                    >
                        {isCreating ? (
                            <AttributeTypes types={types} onBack={() => setIsCreating(false)} onDone={close} />
                        ) : (
                            <HiddenColumns
                                columns={hidden}
                                itemLabel="views.add_column_attribute"
                                onPick={(column) => {
                                    close();
                                    table.columns.show(column.name);
                                    trigger.current?.focus();
                                }}
                                onCreate={types.length > 0 ? () => setIsCreating(true) : undefined}
                                createsInSteps
                            />
                        )}
                    </Popover>,
                    document.body,
                )}
        </span>
    );
}

/** One line per type. A pick opens the form with that type chosen. */
function AttributeTypes({ types, onBack, onDone }: { types: AttributeType[]; onBack: () => void; onDone: () => void }) {
    const t = useStrings();

    return (
        <div className="fi-view-settings-view">
            <div className="fi-view-settings-search">
                <IconButton icon={ChevronLeft} label={t('views.back')} onClick={onBack} />
                <span className="fi-view-settings-label">{t('views.create_attribute')}</span>
            </div>
            <div className="fi-view-settings-scroll">
                <div className="fi-dropdown-list">
                    {types.map(({ type, label, icon }) => (
                        <MenuItem
                            key={type}
                            role="button"
                            tabIndex={0}
                            aria-label={t('views.create_attribute_type', { type: label })}
                            onClick={() => {
                                onDone();
                                openDialog('createTableAttribute', { type });
                            }}
                        >
                            <span className="flex items-center gap-2">
                                <PathIcon d={icon} className="lucide fi-icon fi-size-md" />
                                {label}
                            </span>
                        </MenuItem>
                    ))}
                </div>
            </div>
        </div>
    );
}
