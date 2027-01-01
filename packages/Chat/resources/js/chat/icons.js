// The icon paths come from the page: ChatServiceProvider prints them from CrmEntity and AttributeIcon, so a new
// record type or attribute type reaches these scripts with no second copy to keep in step.
const records = window.RECORD_CHIP_ICONS ?? {};
// A proposal can change more than a record: a custom attribute has an icon and no `/r/` page to chip.
const proposals = window.PROPOSAL_ICONS ?? records;
const attributes = window.ATTRIBUTE_ICONS ?? {};

// hasOwn, not a truthiness read: `constructor` would otherwise resolve through Object.prototype.
const own = (icons, name) => (Object.hasOwn(icons, name) ? icons[name] : '');

export const isRecordChip = (type) => Object.hasOwn(records, type);
export const recordChipIcon = (type) => own(proposals, type);
export const attributeIcon = (type) => own(attributes, type);
