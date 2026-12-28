import { CalendarDays } from 'lucide-react';
import { useState } from 'react';
import { de, enUS, es, fr, it, type DayPickerLocale } from 'react-day-picker/locale';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import { Input } from '@/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { useIsPhone } from '../../lib/screen';
import { ClearButton, controlSize } from './Picker';
import type { ControlProps } from './types';

const LOCALES: Record<string, DayPickerLocale> = { de, es, fr, it };
const MONDAY = 1;

const parts = (value: string) => value.split(/[-T:]/).map(Number);
const toDate = (value: string) => {
    const [year = 0, month = 1, day = 1, hour = 0, minute = 0] = parts(value);

    return new Date(year, month - 1, day, hour, minute);
};
const pad = (part: number) => String(part).padStart(2, '0');
const toDay = (date: Date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
const toTime = (date: Date) => `${pad(date.getHours())}:${pad(date.getMinutes())}`;

export function DateControl({ id, field, value, error, hasTime, onChange }: ControlProps<string | null> & { hasTime: boolean }) {
    const isPhone = useIsPhone();
    const [isOpen, setIsOpen] = useState(false);
    const language = document.documentElement.lang;
    const written = (date: Date) => [new Intl.DateTimeFormat(language || undefined, { dateStyle: 'medium' }).format(date), hasTime && toTime(date)].filter(Boolean).join(' ');
    const time = value?.split('T')[1];
    const isCleared = !value;

    const face = (
        <>
            <span className={cn('truncate', isCleared && 'text-muted-foreground')}>{written(value ? toDate(value) : new Date())}</span>
            <CalendarDays className="text-muted-foreground" />
        </>
    );
    const look = cn(controlSize, 'w-full justify-between border-input bg-transparent px-2.5 font-normal hover:bg-transparent aria-expanded:bg-transparent dark:bg-input/30');
    const described = { 'aria-invalid': error ? true : undefined, 'aria-describedby': error && `${id}-error` };

    // The phone's own date picker lies over the field, which still shows the date as the rest of the app writes it.
    if (isPhone) {
        return (
            <div className="relative">
                <Button variant="outline" tabIndex={-1} aria-hidden="true" disabled={field.readOnly} className={look}>
                    {face}
                </Button>
                <input id={id} type={hasTime ? 'datetime-local' : 'date'} value={value ?? ''} disabled={field.readOnly} className="absolute inset-0 size-full cursor-pointer text-base opacity-0" onChange={(event) => onChange(event.target.value || null)} {...described} />
                {!isCleared && !field.readOnly && <ClearButton onClear={() => onChange(null)} />}
            </div>
        );
    }

    return (
        <Popover open={isOpen} onOpenChange={setIsOpen}>
            <div className="relative">
                <PopoverTrigger id={id} aria-labelledby={`${id}-label ${id}`} disabled={field.readOnly} render={<Button variant="outline" className={look} />} {...described}>
                    {face}
                </PopoverTrigger>
                {!isCleared && !field.readOnly && <ClearButton onClear={() => onChange(null)} />}
            </div>
            <PopoverContent align="start" className="w-auto">
                <Calendar
                    mode="single"
                    captionLayout="dropdown"
                    startMonth={new Date(1900, 0)}
                    endMonth={new Date(new Date().getFullYear() + 20, 11)}
                    locale={LOCALES[language] ?? enUS}
                    weekStartsOn={MONDAY}
                    selected={value ? toDate(value) : undefined}
                    defaultMonth={value ? toDate(value) : undefined}
                    onSelect={(date) => {
                        onChange(date ? `${toDay(date)}${hasTime ? `T${time ?? toTime(new Date())}` : ''}` : null);

                        if (!hasTime) {
                            setIsOpen(false);
                        }
                    }}
                />
                {hasTime && <Input type="time" aria-label={field.label} value={time ?? ''} onChange={(event) => event.target.value && onChange(`${value?.split('T')[0] ?? toDay(new Date())}T${event.target.value}`)} />}
            </PopoverContent>
        </Popover>
    );
}
