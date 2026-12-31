// The items of a value that holds several, as the file writes them.
export const itemsOf = (value: string) => [...new Set(value.split(',').map((item) => item.trim()))].filter(Boolean);
