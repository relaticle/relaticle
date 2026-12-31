import { de, enUS, es, fr, it, type DayPickerLocale } from 'react-day-picker/locale';
import { Calendar } from '@/components/ui/calendar';
import { toDate, toDay } from '../lib/days';

const LOCALES: Record<string, DayPickerLocale> = { de, es, fr, it };
const MONDAY = 1;

type Props = { value: string | null; today?: string; earliest?: string; onPick: (day: string | null) => void };

// A day is as big as a finger on a phone, and seven of them always fit side by side.
export function DayCalendar({ value, today, earliest, onPick }: Props) {
    const chosen = value ? toDate(value) : undefined;

    return (
        <Calendar
            mode="single"
            className="max-sm:mx-auto max-sm:p-0 max-sm:[--cell-size:min(--spacing(11),calc((100vw-2rem)/7))] max-sm:[&_button]:text-base"
            captionLayout="dropdown"
            startMonth={earliest ? toDate(earliest) : new Date(1900, 0)}
            endMonth={new Date(new Date().getFullYear() + 20, 11)}
            locale={LOCALES[document.documentElement.lang] ?? enUS}
            weekStartsOn={MONDAY}
            today={today ? toDate(today) : undefined}
            disabled={earliest ? { before: toDate(earliest) } : undefined}
            selected={chosen}
            defaultMonth={chosen}
            onSelect={(date) => onPick(date ? toDay(date) : null)}
        />
    );
}
