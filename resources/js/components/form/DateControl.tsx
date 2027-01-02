import { CalendarDays } from 'lucide-react';
import { useRef, useState } from 'react';
import { cn } from 'cn';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { toDate, toDay, toTime } from '../../lib/days';
import { useIsPhone } from '../../lib/screen';
import { DayCalendar } from '../DayCalendar';
import { ClearButton, controlSize } from './Picker';
import type { ControlProps } from './types';

type Props = ControlProps<string | null> & { hasTime: boolean; earliest?: string };

export function DateControl({ id, field, value, error, hasTime, earliest, onChange, onShut }: Props) {
    const isPhone = useIsPhone();
    const [isOpen, setIsOpen] = useState(onShut !== undefined);
    const box = useRef<HTMLDivElement>(null);
    const language = document.documentElement.lang;
    const written = (date: Date) => [new Intl.DateTimeFormat(language || undefined, { dateStyle: 'medium' }).format(date), hasTime && toTime(date)].filter(Boolean).join(' ');
    const time = value?.split('T')[1];
    const isCleared = !value;

    const face = (
        <>
            <span className={cn('truncate', isCleared && 'text-muted-foreground')}>{isCleared && field.readOnly ? '—' : written(value ? toDate(value) : new Date())}</span>
            <CalendarDays className="text-muted-foreground" />
        </>
    );
    const look = cn(controlSize, 'w-full justify-between border-input bg-transparent px-2.5 font-normal text-foreground hover:bg-transparent aria-expanded:bg-transparent dark:bg-input/30');
    const described = { 'aria-invalid': error ? true : undefined, 'aria-describedby': error && `${id}-error` };

    // The phone's own date picker lies over the field, which still shows the date as the rest of the app writes it.
    if (isPhone) {
        return (
            <div className="relative">
                <Button variant="outline" tabIndex={-1} aria-hidden="true" disabled={field.readOnly} className={look}>
                    {face}
                </Button>
                <input id={id} type={hasTime ? 'datetime-local' : 'date'} min={earliest && `${earliest}${hasTime ? 'T00:00' : ''}`} value={value ?? ''} disabled={field.readOnly} className="absolute inset-0 size-full cursor-pointer text-base opacity-0" onChange={(event) => onChange(event.target.value || null)} {...described} />
                {!isCleared && !field.readOnly && <ClearButton onClear={() => onChange(null)} />}
            </div>
        );
    }

    return (
        <Popover
            open={isOpen}
            onOpenChange={(open, details) => {
                // The button that clears the date stands beside the calendar.
                if (onShut && details.reason === 'outside-press' && box.current?.contains(details.event.target as Node)) {
                    details.cancel();

                    return;
                }

                setIsOpen(open);

                if (!open) {
                    onShut?.(details.reason === 'escape-key');
                }
            }}
        >
            <div ref={box} className="relative" onMouseDown={(event) => onShut && isOpen && event.preventDefault()}>
                <PopoverTrigger id={id} aria-labelledby={`${id}-label ${id}`} disabled={field.readOnly} render={<Button variant="outline" className={look} />} {...described}>
                    {face}
                </PopoverTrigger>
                {!isCleared && !field.readOnly && <ClearButton onClear={() => onChange(null)} />}
            </div>
            <PopoverContent align="start" className="w-auto">
                <DayCalendar
                    value={value}
                    earliest={earliest}
                    onPick={(day) => {
                        onChange(day && `${day}${hasTime ? `T${time ?? toTime(new Date())}` : ''}`);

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
