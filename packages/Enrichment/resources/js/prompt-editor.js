import { Editor, Extension, Node } from '@tiptap/core';
import Document from '@tiptap/extension-document';
import Paragraph from '@tiptap/extension-paragraph';
import Text from '@tiptap/extension-text';
import Placeholder from '@tiptap/extension-placeholder';
import Suggestion from '@tiptap/suggestion';
import { history, redo, undo } from '@tiptap/pm/history';
import { keymap } from '@tiptap/pm/keymap';
import { NodeSelection, PluginKey } from '@tiptap/pm/state';

// The same grammar AutofillSetting::VARIABLE reads on the server.
const TOKEN = /\{\{\s*([A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)?)\s*(?:\|([^{}|]*))?\}\}/g;
const SUGGESTION_KEY = new PluginKey('promptVariable');
const GAP = 4;
const EDGE = 16;

const editors = new WeakMap();

const CHEVRON_RIGHT = '<svg class="fi-icon fi-size-md size-menu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>';
const CHEVRON_LEFT = '<svg class="fi-icon fi-size-md size-menu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>';
const WARNING = '<svg class="fi-icon size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>';
const SEARCH = '<svg class="fi-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21 21-4.34-4.34"/><circle cx="11" cy="11" r="8"/></svg>';
const SWAP = '<svg class="fi-icon fi-size-md size-menu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 3 4 7l4 4"/><path d="M4 7h16"/><path d="m16 21 4-4-4-4"/><path d="M20 17H4"/></svg>';
const TRASH = '<svg class="fi-icon fi-size-md size-menu-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 11v6"/><path d="M14 11v6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M3 6h18"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>';

function cleanFallback(value) {
    return String(value ?? '').replace(/[{}|]/g, '').trim();
}

function token({ path, fallback }) {
    const clean = cleanFallback(fallback);

    return clean === '' ? `{{${path}}}` : `{{${path}|${clean}}}`;
}

function serialize(doc) {
    return (doc?.content ?? []).map((block) => (block.content ?? []).map((node) => {
        if (node.type === 'text') {
            return node.text;
        }

        return node.type === 'variable' ? token(node.attrs) : '';
    }).join('')).join('\n');
}

function parse(text) {
    return {
        type: 'doc',
        content: String(text ?? '').split('\n').map((line) => {
            const content = [];
            let last = 0;

            for (const match of line.matchAll(TOKEN)) {
                if (match.index > last) {
                    content.push({ type: 'text', text: line.slice(last, match.index) });
                }

                content.push({ type: 'variable', attrs: { path: match[1], fallback: cleanFallback(match[2]) } });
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
    panel.style.maxHeight = '';
    const width = panel.offsetWidth;
    const height = panel.offsetHeight;
    const roomBelow = window.innerHeight - rect.bottom - GAP - EDGE;
    const roomAbove = rect.top - GAP - EDGE;
    const flipAbove = height > roomBelow && roomAbove > roomBelow;
    const room = Math.max(80, flipAbove ? roomAbove : roomBelow);
    const placedHeight = Math.min(height, room);
    const top = flipAbove
        ? Math.max(EDGE, rect.top - GAP - placedHeight)
        : Math.max(EDGE, rect.bottom + GAP);

    panel.style.top = `${top}px`;
    panel.style.left = `${Math.max(EDGE, Math.min(rect.left, window.innerWidth - width - EDGE))}px`;
    panel.style.maxHeight = `min(var(--spacing-menu-max), ${room}px)`;
}

function coordsRect(coords) {
    if (! coords) {
        return null;
    }

    return {
        left: coords.left,
        right: coords.right,
        top: coords.top,
        bottom: coords.bottom,
    };
}

// Owns the three floating parts of one editor: the variable picker, the chip tooltip and Variable settings.
class Popovers {
    constructor(root, variables, texts) {
        this.root = root;
        this.host = root.closest('.fi-modal-window') ?? document.body;
        this.variables = variables;
        this.texts = texts;
        this.labels = {};
        this.icons = {};
        this.onExitSuggestion = null;
        this.onRestoreFocus = null;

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
        this.anchor = null;
        this.onOutside = (event) => {
            if (this.picker?.panel.contains(event.target) || this.settingsEl?.contains(event.target)) {
                return;
            }

            if (this.picker) {
                if (this.picker.fromSuggestion) {
                    if (! this.root.contains(event.target)) {
                        this.onExitSuggestion?.();
                    }
                } else {
                    this.closePicker();
                }
            }

            this.closeSettings();
        };
        this.onScroll = (event) => {
            if (this.picker?.panel.contains(event.target) || this.settingsEl?.contains(event.target)) {
                return;
            }

            if (! event.target?.contains?.(this.root)) {
                return;
            }

            if (! this.anchorMoved()) {
                return;
            }

            this.hideTooltip();
            if (this.picker) {
                if (this.picker.fromSuggestion) {
                    this.onExitSuggestion?.();
                } else {
                    this.closePicker();
                }
            }

            this.closeSettings();
        };
        this.onResize = () => {
            this.hideTooltip();
            if (this.picker) {
                if (this.picker.fromSuggestion) {
                    this.onExitSuggestion?.();
                } else {
                    this.closePicker();
                }
            }

            this.closeSettings();
        };

        document.addEventListener('mousedown', this.onOutside, true);
        window.addEventListener('scroll', this.onScroll, true);
        window.addEventListener('resize', this.onResize);
    }

    destroy() {
        document.removeEventListener('mousedown', this.onOutside, true);
        window.removeEventListener('scroll', this.onScroll, true);
        window.removeEventListener('resize', this.onResize);
        this.closePicker();
        this.hideTooltip();
        this.closeSettings();
    }

    captureAnchor() {
        const rect = this.root.getBoundingClientRect();
        this.anchor = { top: rect.top, left: rect.left };
    }

    anchorMoved() {
        if (! this.anchor) {
            return true;
        }

        const rect = this.root.getBoundingClientRect();

        return Math.abs(rect.top - this.anchor.top) >= 1 || Math.abs(rect.left - this.anchor.left) >= 1;
    }

    // Picker

    openPicker({ rect, query = '', onPick, fromSuggestion = false, search = false }) {
        if (! rect) {
            return;
        }

        this.hideTooltip();
        this.closeSettings();

        if (! this.picker || this.picker.search !== search) {
            this.closePicker();
            const panel = document.createElement('div');
            panel.className = 'fi-dropdown-panel fi-prompt-picker';
            panel.setAttribute('role', 'menu');
            panel.addEventListener('mousedown', (event) => {
                if (! event.target.closest('input')) {
                    event.preventDefault();
                }
            });
            panel.addEventListener('keydown', (event) => {
                if (this.pickerKey(event)) {
                    event.preventDefault();
                    event.stopPropagation();
                }
            });

            let searchInput = null;
            if (search) {
                const label = document.createElement('label');
                label.className = 'fi-view-settings-search fi-prompt-picker-search';
                label.innerHTML = `${SEARCH}<input type="search" autocomplete="off" placeholder="${escapeHtml(this.texts.search)}" aria-label="${escapeHtml(this.texts.search)}" />`;
                searchInput = label.querySelector('input');
                searchInput.value = query;
                searchInput.addEventListener('input', () => {
                    if (! this.picker) {
                        return;
                    }

                    this.picker.query = searchInput.value;
                    this.picker.active = 0;
                    this.renderPicker();
                });
                panel.appendChild(label);
            }

            const body = document.createElement('div');
            body.className = 'contents';
            panel.appendChild(body);
            this.host.appendChild(panel);
            this.picker = { panel, body, searchInput, view: null, active: 0 };
        }

        Object.assign(this.picker, { rect, query, onPick, fromSuggestion, search });
        if (! fromSuggestion) {
            this.picker.view = null;
            this.picker.active = 0;
            if (this.picker.searchInput && this.picker.searchInput.value !== query) {
                this.picker.searchInput.value = query;
            }
        }

        this.renderPicker();
        this.captureAnchor();

        if (search) {
            this.picker.searchInput?.focus({ preventScroll: true });
        }
    }

    updatePicker({ rect, query }) {
        if (! this.picker || ! rect) {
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
            if (! branch) {
                return [];
            }

            const rows = [{ kind: 'leaf', path: branch.path, label: branch.label, icon: branch.icon }];

            for (const child of branch.children ?? []) {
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

        picker.body.innerHTML = `${back}<div class="fi-dropdown-list fi-prompt-picker-list">${items}${empty}</div>`;

        picker.body.querySelector('[data-back]')?.addEventListener('click', () => this.back());
        picker.body.querySelectorAll('[data-index]').forEach((button) => {
            button.addEventListener('click', () => this.choose(rows[Number(button.dataset.index)]));
            button.addEventListener('mousemove', () => {
                if (picker.active !== Number(button.dataset.index)) {
                    picker.active = Number(button.dataset.index);
                    picker.body.querySelectorAll('[data-index]').forEach((other) => other.classList.toggle('fi-prompt-picker-active', other === button));
                }
            });
        });

        place(picker.panel, picker.rect);
        picker.body.querySelector('.fi-prompt-picker-active')?.scrollIntoView({ block: 'nearest' });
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
        const inSearch = event.target === this.picker.searchInput && this.picker.searchInput.value !== '';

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
                if (! inSearch && rows[this.picker.active]?.kind === 'branch') {
                    this.choose(rows[this.picker.active]);

                    return true;
                }

                return false;
            case 'ArrowLeft':
                if (! inSearch && this.picker.view !== null) {
                    this.back();

                    return true;
                }

                return false;
            case 'Escape':
                if (this.picker.view !== null) {
                    this.back();
                } else {
                    const restore = ! this.picker.fromSuggestion;
                    this.closePicker();
                    if (restore) {
                        this.onRestoreFocus?.();
                    }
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
        const fallback = cleanFallback(attrs.fallback);
        const tooltip = document.createElement('div');
        tooltip.className = 'fi-prompt-tooltip';
        tooltip.setAttribute('role', 'tooltip');
        tooltip.innerHTML = `<p class="fi-prompt-tooltip-title">${escapeHtml(label ?? attrs.path)}</p>${label === undefined
            ? `<p class="fi-prompt-tooltip-note">${WARNING}<span>${escapeHtml(this.texts.unknown)}</span></p>`
            : (fallback ? '' : `<p class="fi-prompt-tooltip-note">${WARNING}<span>${escapeHtml(this.texts.noFallback)}</span></p>`)}`;
        this.host.appendChild(tooltip);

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
        this.host.appendChild(panel);
        this.settingsEl = panel;

        const input = panel.querySelector('input');
        input.addEventListener('input', () => setFallback(input.value));
        panel.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' || (event.key === 'Enter' && event.target === input)) {
                event.preventDefault();
                event.stopPropagation();
                this.closeSettings();
                this.onRestoreFocus?.();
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
        this.captureAnchor();
        input.focus({ preventScroll: true });
    }

    closeSettings() {
        this.settingsEl?.remove();
        this.settingsEl = null;
    }
}

function openChipSettings(popovers, editor, chip, node, getPos) {
    if (! editor.isEditable) {
        return;
    }

    const update = (attrs) => editor.chain().command(({ tr }) => {
        const pos = getPos();
        if (typeof pos !== 'number') {
            return false;
        }

        const current = tr.doc.nodeAt(pos);
        if (! current || current.type.name !== 'variable') {
            return false;
        }

        tr.setNodeMarkup(pos, undefined, { ...current.attrs, ...attrs });

        return true;
    }).run();

    popovers.openSettings(chip, node.attrs, {
        setFallback: (fallback) => update({ fallback }),
        change: (rect) => popovers.openPicker({ rect, search: true, onPick: (path) => update({ path }) }),
        remove: () => {
            const pos = getPos();
            if (typeof pos === 'number') {
                editor.chain().focus().deleteRange({ from: pos, to: pos + node.nodeSize }).run();
            }
        },
    });
}

const promptHistory = Extension.create({
    name: 'promptHistory',

    addProseMirrorPlugins() {
        return [
            history(),
            keymap({
                'Mod-z': undo,
                'Shift-Mod-z': redo,
                'Mod-y': redo,
            }),
        ];
    },
});

function variableNode(popovers) {
    return Node.create({
        name: 'variable',
        group: 'inline',
        inline: true,
        atom: true,
        selectable: true,

        addAttributes() {
            return {
                path: {
                    default: null,
                    parseHTML: (element) => element.getAttribute('data-variable-path'),
                },
                fallback: {
                    default: '',
                    parseHTML: (element) => cleanFallback(element.getAttribute('data-variable-fallback')),
                },
            };
        },

        parseHTML() {
            return [{ tag: 'span[data-variable-path]' }];
        },

        renderHTML({ node }) {
            const fallback = cleanFallback(node.attrs.fallback);

            return ['span', {
                'data-variable-path': node.attrs.path,
                ...(fallback ? { 'data-variable-fallback': fallback } : {}),
            }, token(node.attrs)];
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
                    const fallback = cleanFallback(node.attrs.fallback);
                    chip.dataset.variablePath = node.attrs.path;
                    chip.textContent = `{\u00A0${label ?? node.attrs.path}\u00A0}`;
                    chip.className = [
                        'fi-prompt-variable',
                        label === undefined ? 'fi-prompt-variable-unknown' : '',
                        label !== undefined && ! fallback ? 'fi-prompt-variable-warning' : '',
                    ].filter(Boolean).join(' ');
                };

                chip.addEventListener('mouseenter', () => popovers.showTooltip(chip, node.attrs));
                chip.addEventListener('mouseleave', () => popovers.hideTooltip());
                chip.addEventListener('click', (event) => {
                    event.preventDefault();
                    openChipSettings(popovers, editor, chip, node, getPos);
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
                pluginKey: SUGGESTION_KEY,
                allowSpaces: true,
                allowedPrefixes: null,
                command: ({ editor, range, props }) => {
                    editor.chain().focus().insertContentAt(range, [{ type: 'variable', attrs: { path: props.path, fallback: '' } }]).run();
                },
                render: () => {
                    let command = null;
                    const onPick = (path) => command?.({ path });
                    const rectFor = (props) => props.clientRect?.() ?? coordsRect(props.editor?.view?.coordsAtPos(props.range.from));

                    return {
                        onStart: (props) => {
                            command = props.command;
                            popovers.openPicker({ rect: rectFor(props), query: props.query, onPick, fromSuggestion: true });
                        },
                        onUpdate: (props) => {
                            command = props.command;
                            popovers.updatePicker({ rect: rectFor(props), query: props.query });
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

function enrichmentPromptEditor({ state, variables, placeholder, texts, disabled }) {
    return {
        state,
        serialized: null,

        init() {
            const popovers = new Popovers(this.$el, variables, texts);
            const editorId = this.$refs.editor.id;
            const label = editorId ? document.querySelector(`label[for="${CSS.escape(editorId)}"]`) : null;
            if (label && ! label.id) {
                label.id = `${editorId}-label`;
            }

            const attributes = {
                class: 'fi-prompt-editor-input',
                'aria-multiline': 'true',
                role: 'textbox',
                ...(label?.id ? { 'aria-labelledby': label.id } : {}),
            };

            const editor = new Editor({
                element: this.$refs.editor,
                editable: ! disabled,
                extensions: [
                    Document,
                    Paragraph,
                    Text,
                    promptHistory,
                    Placeholder.configure({ placeholder: placeholder ?? '' }),
                    variableNode(popovers),
                ],
                content: parse(this.state),
                editorProps: {
                    attributes,
                    handleKeyDown: (view, event) => {
                        if (event.key === 'Escape' && popovers.picker?.view !== null) {
                            event.preventDefault();
                            event.stopPropagation();
                            popovers.back();

                            return true;
                        }

                        if ((event.key === 'Enter' || event.key === ' ') && ! popovers.picker && ! popovers.settingsEl) {
                            const { selection } = view.state;
                            if (selection instanceof NodeSelection && selection.node.type.name === 'variable') {
                                const dom = view.nodeDOM(selection.from);
                                if (dom instanceof HTMLElement) {
                                    event.preventDefault();
                                    openChipSettings(popovers, editor, dom, selection.node, () => selection.from);

                                    return true;
                                }
                            }
                        }

                        return false;
                    },
                    handlePaste: (view, event) => {
                        const text = event.clipboardData?.getData('text/plain') ?? '';
                        if (! new RegExp(TOKEN.source).test(text)) {
                            return false;
                        }

                        const doc = parse(text);
                        const content = doc.content.length === 1 ? (doc.content[0].content ?? []) : doc.content;
                        editors.get(this.$refs.editor)?.editor.chain().focus().insertContent(content).run();

                        return true;
                    },
                },
                onUpdate: ({ editor: current }) => {
                    this.serialized = serialize(current.getJSON());
                    this.state = this.serialized;
                },
            });

            popovers.onExitSuggestion = () => {
                if (! editor.isDestroyed) {
                    editor.view.dispatch(editor.state.tr.setMeta(SUGGESTION_KEY, { exit: true }));
                }
            };
            popovers.onRestoreFocus = () => {
                if (! editor.isDestroyed) {
                    editor.commands.focus();
                }
            };

            const onLabelClick = () => {
                if (! editor.isDestroyed) {
                    editor.commands.focus();
                }
            };
            label?.addEventListener('click', onLabelClick);

            editors.set(this.$refs.editor, { editor, popovers, label, onLabelClick });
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
            entry?.label?.removeEventListener('click', entry.onLabelClick);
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
