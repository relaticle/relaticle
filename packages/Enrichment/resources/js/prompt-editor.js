import { Editor, Node } from '@tiptap/core';
import Document from '@tiptap/extension-document';
import Paragraph from '@tiptap/extension-paragraph';
import Text from '@tiptap/extension-text';
import Placeholder from '@tiptap/extension-placeholder';
import Suggestion from '@tiptap/suggestion';
import { PluginKey } from '@tiptap/pm/state';

// The same grammar AutofillSetting::VARIABLE reads on the server.
const TOKEN = /\{\{\s*([A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)?)\s*(?:\|([^{}|]*))?\}\}/g;
const GAP = 4;
const EDGE = 16;

const editors = new WeakMap();

const CHEVRON_RIGHT = '<svg class="fi-icon fi-size-md size-menu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>';
const CHEVRON_LEFT = '<svg class="fi-icon fi-size-md size-menu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>';
const WARNING = '<svg class="fi-icon size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>';
const SEARCH = '<svg class="fi-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21 21-4.34-4.34"/><circle cx="11" cy="11" r="8"/></svg>';
const SWAP = '<svg class="fi-icon fi-size-md size-menu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 3 4 7l4 4"/><path d="M4 7h16"/><path d="m16 21 4-4-4-4"/><path d="M20 17H4"/></svg>';
const TRASH = '<svg class="fi-icon fi-size-md size-menu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 11v6"/><path d="M14 11v6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M3 6h18"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>';

export function token({ path, fallback }) {
    const clean = String(fallback ?? '').replace(/[{}|]/g, '').trim();

    return clean === '' ? `{{${path}}}` : `{{${path}|${clean}}}`;
}

export function serialize(doc) {
    return (doc?.content ?? []).map((block) => (block.content ?? []).map((node) => {
        if (node.type === 'text') {
            return node.text;
        }

        return node.type === 'variable' ? token(node.attrs) : '';
    }).join('')).join('\n');
}

export function parse(text) {
    return {
        type: 'doc',
        content: String(text ?? '').split('\n').map((line) => {
            const content = [];
            let last = 0;

            for (const match of line.matchAll(TOKEN)) {
                if (match.index > last) {
                    content.push({ type: 'text', text: line.slice(last, match.index) });
                }

                content.push({ type: 'variable', attrs: { path: match[1], fallback: (match[2] ?? '').trim() } });
                last = match.index + match[0].length;
            }

            if (last < line.length) {
                content.push({ type: 'text', text: line.slice(last) });
            }

            return content.length > 0 ? { type: 'paragraph', content } : { type: 'paragraph' };
        }),
    };
}

function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function place(panel, rect) {
    const width = panel.offsetWidth;
    const height = panel.offsetHeight;
    const below = rect.bottom + GAP;
    const top = below + height > window.innerHeight - EDGE && rect.top - height - GAP > EDGE
        ? rect.top - height - GAP
        : below;

    panel.style.top = `${Math.max(EDGE, top)}px`;
    panel.style.left = `${Math.max(EDGE, Math.min(rect.left, window.innerWidth - width - EDGE))}px`;
    panel.style.maxHeight = `min(var(--spacing-menu-max), ${window.innerHeight - Math.max(EDGE, top) - EDGE}px)`;
}

// Owns the three floating parts of one editor: the variable picker, the chip tooltip and Variable settings.
class Popovers {
    constructor(layer, variables, texts) {
        this.layer = layer;
        this.variables = variables;
        this.texts = texts;
        this.labels = {};
        this.icons = {};

        for (const node of variables) {
            this.labels[node.path] = node.label;
            this.icons[node.path] = node.icon;
            for (const child of node.children ?? []) {
                this.labels[child.path] = `${node.label} › ${child.label}`;
                this.icons[child.path] = child.icon;
            }
        }

        this.picker = null;
        this.tooltipEl = null;
        this.settingsEl = null;
        this.onOutside = (event) => {
            if (this.picker?.panel.contains(event.target) || this.settingsEl?.contains(event.target)) {
                return;
            }

            if (this.picker && ! this.picker.fromSuggestion) {
                this.closePicker();
            }

            this.closeSettings();
        };
        document.addEventListener('mousedown', this.onOutside, true);
    }

    destroy() {
        document.removeEventListener('mousedown', this.onOutside, true);
        this.closePicker();
        this.hideTooltip();
        this.closeSettings();
    }

    // Picker

    openPicker({ rect, query = '', onPick, fromSuggestion = false, search = false }) {
        this.hideTooltip();
        this.closeSettings();

        if (! this.picker) {
            const panel = document.createElement('div');
            panel.className = 'fi-dropdown-panel fi-prompt-picker';
            panel.setAttribute('role', 'menu');
            panel.addEventListener('mousedown', (event) => {
                if (! event.target.closest('input')) {
                    event.preventDefault();
                }
            });
            this.layer.appendChild(panel);
            this.picker = { panel, view: null, active: 0 };
        }

        Object.assign(this.picker, { rect, query, onPick, fromSuggestion, search });
        if (! fromSuggestion) {
            this.picker.view = null;
            this.picker.active = 0;
        }

        this.renderPicker();

        if (search) {
            this.picker.panel.querySelector('input')?.focus();
        }
    }

    updatePicker({ rect, query }) {
        if (! this.picker) {
            return;
        }

        if (query !== this.picker.query) {
            this.picker.active = 0;
        }

        Object.assign(this.picker, { rect, query });
        this.renderPicker();
    }

    closePicker() {
        this.picker?.panel.remove();
        this.picker = null;
    }

    pickerRows() {
        const { view, query } = this.picker;
        const needle = query.trim().toLowerCase();
        const matches = (label) => needle === '' || label.toLowerCase().includes(needle);

        if (view !== null) {
            const branch = this.variables.find((node) => node.path === view);
            const rows = [{ kind: 'leaf', path: branch.path, label: branch.label, icon: branch.icon }];

            for (const child of branch.children) {
                rows.push({ kind: 'leaf', path: child.path, label: child.label, icon: child.icon, nested: true });
            }

            return rows.filter((row) => matches(row.label));
        }

        const rows = this.variables
            .filter((node) => matches(node.label))
            .map((node) => node.children ? { kind: 'branch', ...node } : { kind: 'leaf', ...node });

        if (needle !== '') {
            for (const node of this.variables) {
                for (const child of node.children ?? []) {
                    if (matches(child.label)) {
                        rows.push({ kind: 'leaf', path: child.path, label: `${node.label} › ${child.label}`, icon: child.icon });
                    }
                }
            }
        }

        return rows;
    }

    renderPicker() {
        const picker = this.picker;
        const rows = this.pickerRows();
        picker.active = Math.min(picker.active, Math.max(rows.length - 1, 0));
        const branch = picker.view === null ? null : this.variables.find((node) => node.path === picker.view);

        const search = picker.search
            ? `<label class="fi-view-settings-search fi-prompt-picker-search">${SEARCH}<input type="search" autocomplete="off" value="${escapeHtml(picker.query)}" placeholder="${escapeHtml(this.texts.search)}" aria-label="${escapeHtml(this.texts.search)}" /></label>`
            : '';
        const back = branch
            ? `<button type="button" class="fi-prompt-picker-back" data-back aria-label="${escapeHtml(this.texts.back)}">${CHEVRON_LEFT}<span>${escapeHtml(branch.label)}</span></button>`
            : '';
        const items = rows.map((row, index) => `
            <button type="button" role="menuitem" data-index="${index}" data-variable="${escapeHtml(row.path)}"
                class="fi-dropdown-list-item fi-color-gray${row.nested ? ' fi-prompt-picker-nested' : ''}${index === picker.active ? ' fi-prompt-picker-active' : ''}">
                ${row.icon}
                <span class="fi-dropdown-list-item-label">${escapeHtml(row.label)}</span>
                ${row.kind === 'branch' ? `<span class="fi-prompt-picker-count">${row.children.length}</span>${CHEVRON_RIGHT}` : ''}
            </button>`).join('');
        const empty = rows.length === 0 ? `<p class="fi-menu-empty">${escapeHtml(this.texts.noMatches)}</p>` : '';

        const hadFocus = picker.panel.querySelector('input') === document.activeElement;
        picker.panel.innerHTML = `${search}${back}<div class="fi-dropdown-list fi-prompt-picker-list">${items}${empty}</div>`;

        picker.panel.querySelector('[data-back]')?.addEventListener('click', () => this.back());
        picker.panel.querySelectorAll('[data-index]').forEach((button) => {
            button.addEventListener('click', () => this.choose(rows[Number(button.dataset.index)]));
            button.addEventListener('mousemove', () => {
                if (picker.active !== Number(button.dataset.index)) {
                    picker.active = Number(button.dataset.index);
                    picker.panel.querySelectorAll('[data-index]').forEach((other) => other.classList.toggle('fi-prompt-picker-active', other === button));
                }
            });
        });

        const input = picker.panel.querySelector('input');
        if (input) {
            input.addEventListener('input', () => {
                picker.query = input.value;
                picker.active = 0;
                this.renderPicker();
            });
            input.addEventListener('keydown', (event) => {
                if (this.pickerKey(event)) {
                    event.preventDefault();
                    event.stopPropagation();
                }
            });

            if (hadFocus) {
                input.focus();
                input.setSelectionRange(input.value.length, input.value.length);
            }
        }

        place(picker.panel, picker.rect);
        picker.panel.querySelector('.fi-prompt-picker-active')?.scrollIntoView({ block: 'nearest' });
    }

    choose(row) {
        if (! row) {
            return;
        }

        if (row.kind === 'branch') {
            this.picker.view = row.path;
            this.picker.active = 0;
            this.renderPicker();

            return;
        }

        const onPick = this.picker.onPick;
        this.closePicker();
        onPick(row.path);
    }

    back() {
        this.picker.view = null;
        this.picker.active = 0;
        this.renderPicker();
    }

    pickerKey(event) {
        if (! this.picker) {
            return false;
        }

        const rows = this.pickerRows();

        switch (event.key) {
            case 'ArrowDown':
                this.picker.active = rows.length === 0 ? 0 : (this.picker.active + 1) % rows.length;
                this.renderPicker();

                return true;
            case 'ArrowUp':
                this.picker.active = rows.length === 0 ? 0 : (this.picker.active - 1 + rows.length) % rows.length;
                this.renderPicker();

                return true;
            case 'Enter':
            case 'Tab':
                if (rows.length === 0) {
                    return false;
                }

                this.choose(rows[this.picker.active]);

                return true;
            case 'ArrowRight':
                if (rows[this.picker.active]?.kind === 'branch') {
                    this.choose(rows[this.picker.active]);

                    return true;
                }

                return false;
            case 'ArrowLeft':
                if (this.picker.view !== null) {
                    this.back();

                    return true;
                }

                return false;
            case 'Escape':
                if (this.picker.view !== null) {
                    this.back();
                } else {
                    this.closePicker();
                }

                return true;
            default:
                return false;
        }
    }

    // Tooltip

    showTooltip(chip, attrs) {
        if (this.settingsEl || this.picker) {
            return;
        }

        this.hideTooltip();
        const label = this.labels[attrs.path];
        const tooltip = document.createElement('div');
        tooltip.className = 'fi-prompt-tooltip';
        tooltip.setAttribute('role', 'tooltip');
        tooltip.innerHTML = `<p class="fi-prompt-tooltip-title">${escapeHtml(label ?? attrs.path)}</p>${label === undefined
            ? `<p class="fi-prompt-tooltip-note">${WARNING}<span>${escapeHtml(this.texts.unknown)}</span></p>`
            : (attrs.fallback ? '' : `<p class="fi-prompt-tooltip-note">${WARNING}<span>${escapeHtml(this.texts.noFallback)}</span></p>`)}`;
        this.layer.appendChild(tooltip);

        const rect = chip.getBoundingClientRect();
        const top = rect.top - tooltip.offsetHeight - GAP;
        tooltip.style.top = `${top < EDGE ? rect.bottom + GAP : top}px`;
        tooltip.style.left = `${Math.max(EDGE, Math.min(rect.left, window.innerWidth - tooltip.offsetWidth - EDGE))}px`;
        this.tooltipEl = tooltip;
    }

    hideTooltip() {
        this.tooltipEl?.remove();
        this.tooltipEl = null;
    }

    // Variable settings

    openSettings(chip, attrs, { setFallback, change, remove }) {
        this.hideTooltip();
        this.closePicker();
        this.closeSettings();

        const panel = document.createElement('div');
        panel.className = 'fi-dropdown-panel fi-prompt-settings';
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-label', this.texts.settings);
        panel.innerHTML = `
            <div class="fi-prompt-settings-body">
                <p class="fi-prompt-settings-title">${escapeHtml(this.texts.settings)}</p>
                <label class="fi-prompt-settings-label" for="fi-prompt-fallback">${escapeHtml(this.texts.fallback)}</label>
                <div class="fi-prompt-settings-input">
                    ${this.icons[attrs.path] ?? ''}
                    <input id="fi-prompt-fallback" type="text" maxlength="100" value="${escapeHtml(attrs.fallback)}" placeholder="${escapeHtml(this.texts.example)}" />
                </div>
            </div>
            <div class="fi-prompt-settings-footer">
                <button type="button" class="fi-btn fi-size-sm fi-color-gray fi-btn-color-gray fi-outlined fi-prompt-settings-change" data-change>${SWAP}<span>${escapeHtml(this.texts.change)}</span></button>
                <button type="button" class="fi-icon-btn fi-size-md fi-color-gray fi-prompt-settings-remove" data-remove aria-label="${escapeHtml(this.texts.remove)}" title="${escapeHtml(this.texts.remove)}">${TRASH}</button>
            </div>`;
        this.layer.appendChild(panel);
        this.settingsEl = panel;

        const input = panel.querySelector('input');
        input.addEventListener('input', () => setFallback(input.value));
        panel.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' || event.key === 'Enter') {
                event.preventDefault();
                event.stopPropagation();
                this.closeSettings();
            }
        });
        panel.querySelector('[data-change]').addEventListener('click', () => {
            const rect = chip.getBoundingClientRect();
            this.closeSettings();
            change(rect);
        });
        panel.querySelector('[data-remove]').addEventListener('click', () => {
            this.closeSettings();
            remove();
        });

        place(panel, chip.getBoundingClientRect());
        input.focus();
    }

    closeSettings() {
        this.settingsEl?.remove();
        this.settingsEl = null;
    }
}

function variableNode(popovers) {
    return Node.create({
        name: 'variable',
        group: 'inline',
        inline: true,
        atom: true,
        selectable: true,

        addAttributes() {
            return {
                path: { default: null },
                fallback: { default: '' },
            };
        },

        parseHTML() {
            return [{ tag: 'span[data-variable-path]' }];
        },

        renderHTML({ node }) {
            return ['span', { 'data-variable-path': node.attrs.path }, token(node.attrs)];
        },

        renderText({ node }) {
            return token(node.attrs);
        },

        addNodeView() {
            return ({ node: initial, getPos, editor }) => {
                let node = initial;
                const chip = document.createElement('span');
                chip.contentEditable = 'false';

                const paint = () => {
                    const label = popovers.labels[node.attrs.path];
                    chip.dataset.variablePath = node.attrs.path;
                    chip.textContent = `{ ${label ?? node.attrs.path} }`;
                    chip.className = [
                        'fi-prompt-variable',
                        label === undefined ? 'fi-prompt-variable-unknown' : '',
                        label !== undefined && ! node.attrs.fallback ? 'fi-prompt-variable-warning' : '',
                    ].filter(Boolean).join(' ');
                };
                const update = (attrs) => editor.chain().command(({ tr }) => {
                    tr.setNodeMarkup(getPos(), undefined, { ...node.attrs, ...attrs });

                    return true;
                }).run();

                chip.addEventListener('mouseenter', () => popovers.showTooltip(chip, node.attrs));
                chip.addEventListener('mouseleave', () => popovers.hideTooltip());
                chip.addEventListener('click', (event) => {
                    event.preventDefault();
                    if (! editor.isEditable) {
                        return;
                    }

                    popovers.openSettings(chip, node.attrs, {
                        setFallback: (fallback) => update({ fallback }),
                        change: (rect) => popovers.openPicker({ rect, search: true, onPick: (path) => update({ path }) }),
                        remove: () => editor.chain().focus().deleteRange({ from: getPos(), to: getPos() + node.nodeSize }).run(),
                    });
                });

                paint();

                return {
                    dom: chip,
                    update(next) {
                        if (next.type.name !== 'variable') {
                            return false;
                        }

                        node = next;
                        paint();

                        return true;
                    },
                    ignoreMutation: () => true,
                    stopEvent: (event) => event.type === 'click' || event.type === 'mousedown',
                };
            };
        },

        addProseMirrorPlugins() {
            return [Suggestion({
                editor: this.editor,
                char: '{',
                pluginKey: new PluginKey('promptVariable'),
                allowSpaces: true,
                allowedPrefixes: null,
                command: ({ editor, range, props }) => {
                    editor.chain().focus().insertContentAt(range, [{ type: 'variable', attrs: { path: props.path, fallback: '' } }]).run();
                },
                render: () => {
                    let command = null;
                    const onPick = (path) => command?.({ path });

                    return {
                        onStart: (props) => {
                            command = props.command;
                            popovers.openPicker({ rect: props.clientRect(), query: props.query, onPick, fromSuggestion: true });
                        },
                        onUpdate: (props) => {
                            command = props.command;
                            popovers.updatePicker({ rect: props.clientRect(), query: props.query });
                        },
                        onKeyDown: ({ event }) => {
                            const handled = popovers.pickerKey(event);
                            if (handled) {
                                event.stopPropagation();
                            }

                            return handled;
                        },
                        onExit: () => popovers.closePicker(),
                    };
                },
            })];
        },
    });
}

export function enrichmentPromptEditor({ state, variables, placeholder, texts, disabled }) {
    return {
        state,
        serialized: null,

        init() {
            const popovers = new Popovers(this.$refs.layer, variables, texts);
            const editor = new Editor({
                element: this.$refs.editor,
                editable: ! disabled,
                extensions: [
                    Document,
                    Paragraph,
                    Text,
                    Placeholder.configure({ placeholder: placeholder ?? '' }),
                    variableNode(popovers),
                ],
                content: parse(this.state),
                editorProps: {
                    attributes: { class: 'fi-prompt-editor-input', 'aria-multiline': 'true', role: 'textbox' },
                    handlePaste: (view, event) => {
                        const text = event.clipboardData?.getData('text/plain') ?? '';
                        if (! new RegExp(TOKEN.source).test(text)) {
                            return false;
                        }

                        const doc = parse(text);
                        const content = doc.content.length === 1 ? (doc.content[0].content ?? []) : doc.content;
                        editors.get(this.$refs.editor)?.chain().focus().insertContent(content).run();

                        return true;
                    },
                },
                onUpdate: ({ editor: current }) => {
                    this.serialized = serialize(current.getJSON());
                    this.state = this.serialized;
                },
            });

            editors.set(this.$refs.editor, { editor, popovers, chain: () => editor.chain() });
            this.serialized = serialize(editor.getJSON());

            this.$watch('state', (value) => {
                if ((value ?? '') === (this.serialized ?? '')) {
                    return;
                }

                this.serialized = value ?? '';
                editor.commands.setContent(parse(value), { emitUpdate: false });
            });
        },

        destroy() {
            const entry = editors.get(this.$refs.editor);
            entry?.popovers.destroy();
            entry?.editor.destroy();
            editors.delete(this.$refs.editor);
        },

        useVariable() {
            editors.get(this.$refs.editor)?.editor.chain().focus().insertContent('{').run();
        },
    };
}

const register = () => {
    if (! window.Alpine) {
        return false;
    }

    window.Alpine.data('enrichmentPromptEditor', enrichmentPromptEditor);

    return true;
};

if (! register()) {
    document.addEventListener('alpine:init', register);
}
