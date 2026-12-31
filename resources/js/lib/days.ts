const pad = (part: number) => String(part).padStart(2, '0');

// Dates travel as `2026-12-31` or `2026-12-31T09:30`, without a time zone.
export const toDate = (value: string) => {
    const [year = 0, month = 1, day = 1, hour = 0, minute = 0] = value.split(/[-T:]/).map(Number);

    return new Date(year, month - 1, day, hour, minute);
};

export const toDay = (date: Date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
export const toTime = (date: Date) => `${pad(date.getHours())}:${pad(date.getMinutes())}`;

export const dayAfter = (day: string, days: number) => {
    const date = toDate(day);

    date.setDate(date.getDate() + days);

    return toDay(date);
};
