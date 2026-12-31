// The browser may speak another language than the page.
export const formatNumber = (count: number) => count.toLocaleString(document.documentElement.lang || undefined);
