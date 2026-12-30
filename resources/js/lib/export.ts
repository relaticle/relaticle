export const EXPORT_REQUESTED = 'export-requested';

// Without `ids` the export holds every record the list shows.
export const openExport = (ids?: string[]) => window.dispatchEvent(new CustomEvent(EXPORT_REQUESTED, { detail: { ids } }));
