import { ArrowRightLeft, CircleHelp } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useStrings } from '../../lib/strings';
import { Choice } from '../form/Choice';
import { Required } from '../form/Required';
import { PathIcon } from '../PathIcon';
import { SheetBar } from '../SheetBar';
import { newRow, type Draft, type Row } from './draft';
import { OptionList } from './OptionList';
import type { AttributeFormData, AttributeType } from './types';

const COMPLETED = 'completed';

type Props = { type: AttributeType; draft: Draft; form: AttributeFormData; errors: Record<string, string>; wrong: Record<string, string>; onChange: (changed: Partial<Draft>) => void };

export function OptionFields({ type, draft, form: { colors, sections, limits }, errors, wrong, onChange }: Props) {
    const t = useStrings();
    const words = { name: t('form.options.name'), add: t('form.options.add') };
    const showsColors = type.hasColors && draft.hasColors;

    const color = ({ color: chosen }: Row, change: (changed: Partial<Row>) => void) => {
        const isKnown = !chosen || colors.some(({ value }) => value === chosen.toLowerCase());

        return (
            <Choice
                label={t('form.options.color')}
                isLabelHidden
                value={chosen && isKnown ? chosen.toLowerCase() : chosen}
                placeholder={t('form.options.color_placeholder')}
                // A color from before the palette stays until somebody picks another.
                choices={[...colors, ...(isKnown ? [] : [{ value: chosen, label: chosen }])].map((entry) => ({ ...entry, color: entry.value }))}
                className="gap-0 max-sm:order-last sm:w-38"
                onChange={(picked) => change({ color: picked })}
            />
        );
    };

    if (!type.hasSections) {
        return (
            <OptionList
                isFramed
                label={type.needsOptions ? <Required>{t('form.options.label')}</Required> : t('form.options.label')}
                words={words}
                options={draft.options}
                errors={wrong}
                error={errors.options}
                more={showsColors ? color : undefined}
                onAdd={draft.options.length < limits.options ? newRow : undefined}
                onChange={(options) => onChange({ options })}
            />
        );
    }

    // Where an option stands says what it means. One from before there were sections waits in a list of its own.
    const list = (section: string | null, label: ReactNode) => (
        <OptionList
            key={section}
            isFramed
            label={label}
            words={words}
            options={draft.statuses.filter((row) => row.section === section)}
            errors={wrong}
            error={section === COMPLETED ? errors.options : undefined}
            more={(row, change) => (
                <>
                    {showsColors && color(row, change)}
                    <MoveOption row={row} sections={sections} onMove={(to) => onChange({ statuses: [...draft.statuses.filter((other) => other !== row), { ...row, section: to }] })} />
                </>
            )}
            onAdd={section !== null && draft.statuses.length < limits.options ? () => newRow(section) : undefined}
            onChange={(rows) => onChange({ statuses: [...draft.statuses.filter((row) => row.section !== section), ...rows] })}
        />
    );

    return (
        <>
            {sections.map(({ value, label, hint, icon }) =>
                list(
                    value,
                    <SectionName icon={<PathIcon d={icon} className="size-4" />} hint={hint}>
                        {label}
                    </SectionName>,
                ),
            )}
            {draft.statuses.some(({ section }) => section === null) &&
                list(
                    null,
                    <SectionName icon={<CircleHelp className="size-4" />} hint={t('form.options.uncategorized_hint')}>
                        {t('form.options.category_placeholder')}
                    </SectionName>,
                )}
        </>
    );
}

const SectionName = ({ icon, hint, children }: { icon: ReactNode; hint: string; children: string }) => (
    <span className="flex flex-wrap items-center gap-x-1.5">
        <span className="shrink-0 text-gray-400 dark:text-gray-500">{icon}</span>
        {children}
        <span className="font-normal text-muted-foreground">{hint}</span>
    </span>
);

function MoveOption({ row, sections, onMove }: { row: Row; sections: AttributeFormData['sections']; onMove: (section: string) => void }) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);
    const label = t('form.options.move');

    return (
        <DropdownMenu open={isOpen} onOpenChange={setIsOpen}>
            <DropdownMenuTrigger render={<Button variant="ghost" size="icon" aria-label={`${label} ${row.name}`.trim()} title={label} className="text-muted-foreground max-sm:size-11" />}>
                <ArrowRightLeft />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" aria-label={label} heading={<SheetBar title={t('form.options.move_heading', { name: row.name })} onClose={() => setIsOpen(false)} />}>
                {sections
                    .filter(({ value }) => value !== row.section)
                    .map(({ value, label: section, icon }) => (
                        <DropdownMenuItem key={value} onClick={() => onMove(value)}>
                            <PathIcon d={icon} />
                            {section}
                        </DropdownMenuItem>
                    ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
