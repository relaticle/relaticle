export const ATTRIBUTE_REQUESTED = 'attribute-requested';

export type CreatedAttribute = { code: string; name: string; fitsOnCards: boolean };
// `onCreated` takes the attribute in place of the table that lists it.
export type AttributeRequest = { type?: string; onCreated?: (created: CreatedAttribute) => void };

export const openNewAttribute = (asked: AttributeRequest = {}) => window.dispatchEvent(new CustomEvent(ATTRIBUTE_REQUESTED, { detail: asked }));
