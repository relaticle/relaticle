// The analytics script of the document listens, when there is one. A page without https has no `randomUUID`.
export const track = (name: string) => document.dispatchEvent(new CustomEvent('analytics-event', { detail: { name, id: crypto.randomUUID?.() } }));
