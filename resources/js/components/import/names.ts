import type { ColumnMapping } from './types';

// An attribute, or the matcher of a link, takes one column of the file.
export const nameOf = ({ target, entityLink }: Pick<ColumnMapping, 'target' | 'entityLink'>) => `${entityLink ?? ''}>${target}`;
