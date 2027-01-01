import { Plus } from 'lucide-react';
import { useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Popover, PopoverTrigger } from '@/components/ui/popover';
import { openNewAttribute } from '../../lib/new-attribute';
import { useLeaveWith } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { Panel, PanelItem, whenChanged } from '../Panel';
import { PathIcon } from '../PathIcon';
import { BackButton, HiddenColumns } from './HiddenColumns';
import type { AttributeType } from './types';
import type { RecordTable } from './useRecordTable';

export function AddColumn({ table, types }: { table: RecordTable; types: AttributeType[] }) {
    const t = useStrings();
    const trigger = useRef<HTMLButtonElement>(null);
    const [isOpen, setIsOpen] = useState(false);
    const [isCreating, setIsCreating] = useState(false);
    const hidden = table.state.columns.filter((column) => !column.shown);

    const close = () => {
        setIsOpen(false);
        setIsCreating(false);
    };

    useLeaveWith(trigger, isOpen, close);

    if (hidden.length === 0 && types.length === 0) {
        return null;
    }

    const onBack = isCreating ? () => setIsCreating(false) : undefined;

    return (
        <Popover open={isOpen} onOpenChange={whenChanged({ onOpen: () => setIsOpen(true), onClose: close, onBack })}>
            <PopoverTrigger ref={trigger} aria-haspopup="menu" render={<Button variant="ghost" size="sm" className="gap-1.5 px-2 text-sm text-muted-foreground" />}>
                <Plus className="size-4" />
                {t('views.add_column')}
            </PopoverTrigger>
            <Panel
                step={isCreating ? 'types' : 'columns'}
                title={t(isCreating ? 'views.create_attribute' : 'views.add_column')}
                label={t('views.add_column')}
                role="group"
                align="end"
                sideOffset={2}
                className="w-xs overflow-hidden"
                onClose={close}
                onBack={onBack}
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
            </Panel>
        </Popover>
    );
}

function AttributeTypes({ types, onBack, onDone }: { types: AttributeType[]; onBack: () => void; onDone: () => void }) {
    const t = useStrings();

    return (
        <>
            <div className="-mx-1 -mt-1 mb-1 flex h-10 shrink-0 items-center border-b border-(--border-subtle) pr-3 pl-1 text-sm">
                <BackButton onBack={onBack} />
                {t('views.create_attribute')}
            </div>
            <div className="min-h-0 flex-1 overflow-y-auto">
                {types.map(({ type, label, icon }) => (
                    <PanelItem
                        key={type}
                        aria-label={t('views.create_attribute_type', { type: label })}
                        onClick={() => {
                            onDone();
                            openNewAttribute({ type });
                        }}
                    >
                        <PathIcon d={icon} />
                        {label}
                    </PanelItem>
                ))}
            </div>
        </>
    );
}
