export const ATTRIBUTE_REQUESTED = 'attribute-requested';

export const openNewAttribute = (type?: string) => window.dispatchEvent(new CustomEvent(ATTRIBUTE_REQUESTED, { detail: { type } }));
