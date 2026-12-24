import { createDocument, Editor, Extension, Mark, Node } from '@tiptap/core'
import Document from '@tiptap/extension-document'
import Paragraph from '@tiptap/extension-paragraph'
import Text from '@tiptap/extension-text'
import HardBreak from '@tiptap/extension-hard-break'
import Placeholder from '@tiptap/extension-placeholder'
import { history, redo, undo } from '@tiptap/pm/history'
import { NodeSelection } from '@tiptap/pm/state'

const TOKEN = /\{\{\s*([a-z]+(?:\.[\p{L}\p{M}\p{N}_-]+){1,2})\s*(?:\|([^{}|<>]*))?\}\}/gu

// A TipTap editor wrapped in Alpine's reactive proxy fails ProseMirror's identity checks.
const editors = new WeakMap()
const received = new WeakMap()

const token = ({ path, fallback }) => (fallback ? `{{${path}|${fallback}}}` : `{{${path}}}`)

const mark = (name, tag, aliases, key) => Mark.create({
    name,
    parseHTML: () => [tag, ...aliases].map((alias) => ({ tag: alias })),
    renderHTML: () => [tag, 0],
    addKeyboardShortcuts() {
        return { [key]: () => this.editor.commands.toggleMark(name) }
    },
})

const Link = Mark.create({
    name: 'link',
    inclusive: false,
    addAttributes: () => ({ href: { default: null } }),
    parseHTML: () => [{ tag: 'a[href]' }],
    renderHTML: ({ mark }) => ['a', { href: mark.attrs.href, rel: 'noopener noreferrer nofollow', target: '_blank', class: 'underline' }, 0],
})

const History = Extension.create({
    name: 'history',
    addProseMirrorPlugins: () => [history()],
    addKeyboardShortcuts() {
        const run = (command) => () => command(this.editor.state, this.editor.view.dispatch)

        return { 'Mod-z': run(undo), 'Shift-Mod-z': run(redo), 'Mod-y': run(redo) }
    },
})

const variableNode = (describe) => Node.create({
    name: 'variable',
    group: 'inline',
    inline: true,
    atom: true,
    addAttributes: () => ({ path: { default: '' }, fallback: { default: '' } }),
    parseHTML: () => [{
        tag: 'span[data-variable]',
        getAttrs: (element) => ({ path: element.dataset.variable, fallback: element.dataset.fallback ?? '' }),
    }],
    renderHTML({ node }) {
        const { label, title, known } = describe(node.attrs)

        return ['span', {
            'data-variable-chip': node.attrs.path,
            'data-token': token(node.attrs),
            'data-known': known ? 'true' : 'false',
            class: 'chat-chip sequence-variable',
            title,
        }, label]
    },
    renderText: ({ node }) => token(node.attrs),
})

const tokensToContent = (text) => {
    const content = []
    let last = 0

    for (const match of text.matchAll(TOKEN)) {
        if (match.index > last) content.push({ type: 'text', text: text.slice(last, match.index) })
        content.push({ type: 'variable', attrs: { path: match[1], fallback: (match[2] ?? '').trim() } })
        last = match.index + match[0].length
    }
    if (last < text.length) content.push({ type: 'text', text: text.slice(last) })

    return content
}

const tokensToSpans = (html) => {
    const template = document.createElement('template')
    template.innerHTML = html
    const walker = document.createTreeWalker(template.content, NodeFilter.SHOW_TEXT)
    const texts = []
    while (walker.nextNode()) texts.push(walker.currentNode)

    for (const text of texts) {
        const parts = tokensToContent(text.data)
        if (!parts.some((part) => part.type === 'variable')) continue
        text.replaceWith(...parts.map((part) => {
            if (part.type === 'text') return document.createTextNode(part.text)
            const span = document.createElement('span')
            span.dataset.variable = part.attrs.path
            span.dataset.fallback = part.attrs.fallback

            return span
        }))
    }

    return template.innerHTML
}

const spansToTokens = (html) => {
    const template = document.createElement('template')
    template.innerHTML = html
    template.content.querySelectorAll('[data-token]').forEach((chip) => chip.replaceWith(document.createTextNode(chip.dataset.token)))

    return template.innerHTML
}

export default ({ step, field, rich, placeholder, variables, scopes, texts }) => ({
    picking: false,
    query: '',
    active: null,
    chip: null,
    marks: {},
    sent: null,

    init() {
        const editor = new Editor({
            element: this.$refs.editor,
            extensions: [
                rich ? Document : Document.extend({ content: 'paragraph' }),
                Paragraph, Text, History,
                Placeholder.configure({ placeholder }),
                variableNode((attrs) => this.describe(attrs)),
                ...(rich ? [HardBreak, Link, mark('bold', 'strong', ['b'], 'Mod-b'), mark('italic', 'em', ['i'], 'Mod-i')] : []),
            ],
            content: this.content(this.value()),
            editorProps: {
                attributes: { class: 'sequence-field', role: 'textbox', 'aria-multiline': rich ? 'true' : 'false', 'aria-label': texts.label },
                handleKeyDown: (view, event) => !rich && event.key === 'Enter',
                handleTextInput: (view, from, to, text) => {
                    if (text !== '{' || view.state.doc.textBetween(Math.max(0, from - 1), from) !== '{') return false
                    view.dispatch(view.state.tr.delete(from - 1, to))
                    this.openPicker()

                    return true
                },
                transformPastedText: (text) => (rich ? text : text.replace(/\s*\n\s*/g, ' ')),
            },
            onUpdate: () => this.push(),
            onSelectionUpdate: ({ editor }) => this.track(editor),
            onFocus: () => { this.picking = false },
        })
        editors.set(this.$refs.editor, editor)
        this.receive(this.value())
        this.$watch(() => this.value(), (value) => {
            if (value !== this.sent) {
                const { from, to } = editor.state.selection
                this.receive(value)
                if (received.get(this.$refs.editor).document.eq(editor.state.doc)) return
                editor.commands.setContent(this.content(value), { emitUpdate: false })
                editor.commands.setTextSelection({ from, to })
            }
        })
    },

    destroy() {
        editors.get(this.$refs.editor)?.destroy()
    },

    editor() {
        return editors.get(this.$refs.editor)
    },

    value() {
        return this.$wire.steps[step]?.[field] ?? ''
    },

    receive(value) {
        this.sent = value
        received.set(this.$refs.editor, { value, document: createDocument(this.content(value), this.editor().schema) })
    },

    content(value) {
        if (rich) return tokensToSpans(value)

        return { type: 'doc', content: [{ type: 'paragraph', content: tokensToContent(value) }] }
    },

    push() {
        const editor = this.editor()
        const original = received.get(this.$refs.editor)
        const typed = () => (rich ? (editor.isEmpty ? '' : spansToTokens(editor.getHTML())) : editor.getText())
        const value = original.document.eq(editor.state.doc) ? original.value : typed()
        if (!this.$wire.steps[step] || value === this.sent) return
        this.sent = value
        this.$wire.steps[step][field] = value
        this.$refs.editor.dispatchEvent(new Event('input', { bubbles: true }))
    },

    refresh() {
        this.$nextTick(() => this.editor().commands.setContent(this.content(this.value()), { emitUpdate: false }))
    },

    track(editor) {
        const node = editor.state.selection.node
        this.chip = node?.type.name === 'variable' ? { ...node.attrs, ...this.describe(node.attrs) } : null
        this.marks = { bold: editor.isActive('bold'), italic: editor.isActive('italic') }
    },

    describe({ path, fallback }) {
        const variable = variables()[path]
        const label = variable ? `${scopes[variable.scope]} › ${variable.label}` : texts.unknown
        const title = [variable?.detail, variable?.protected ? texts.protected : null, fallback ? `${texts.fallback}: ${fallback}` : null]

        return {
            label: fallback ? `${label} | ${fallback}` : label,
            title: title.filter(Boolean).join(' · '),
            known: !!variable,
            protected: !!variable?.protected,
            takesFallback: variable?.fallback !== false,
        }
    },

    setEditable(editable) {
        this.editor()?.setEditable(editable, false)
    },

    toggle(name) {
        this.editor().chain().focus().toggleMark(name).run()
        this.track(this.editor())
    },

    focusEditor() {
        this.editor().commands.focus()
    },

    setFallback(value) {
        const editor = this.editor()
        const position = editor.state.selection.from
        const node = editor.state.doc.nodeAt(position)
        if (node?.type.name !== 'variable') return
        const fallback = value.replace(/[{}|<>]/g, '').slice(0, 100)
        const change = editor.state.tr.setNodeMarkup(position, undefined, { ...node.attrs, fallback })
        editor.view.dispatch(change.setSelection(NodeSelection.create(change.doc, position)))
    },

    groups() {
        const words = this.query.trim().toLowerCase().split(/\s+/).filter(Boolean)
        const matches = Object.values(variables()).filter((variable) => {
            const text = `${scopes[variable.scope]} ${variable.label} ${variable.detail ?? ''}`.toLowerCase()

            return words.every((word) => text.includes(word))
        })

        return Object.keys(scopes)
            .map((scope) => ({ scope, label: scopes[scope], items: matches.filter((variable) => variable.scope === scope) }))
            .filter((group) => group.items.length)
    },

    options() {
        return this.groups().flatMap((group) => group.items)
    },

    openPicker() {
        this.$root.style.setProperty('--menu-room', `${window.innerHeight - this.$root.getBoundingClientRect().bottom - 16}px`)
        this.picking = true
        this.query = ''
        this.active = this.options()[0]?.path ?? null
        this.$nextTick(() => this.$refs.search.focus())
    },

    closePicker() {
        if (!this.picking) return
        this.picking = false
        this.focusEditor()
    },

    move(by) {
        const options = this.options()
        const index = options.findIndex((variable) => variable.path === this.active)
        this.active = options[(index + by + options.length) % options.length]?.path ?? null
        this.$nextTick(() => this.$refs.list.querySelector('[aria-selected=true]')?.scrollIntoView({ block: 'nearest' }))
    },

    wordingText() {
        return this.editor().getText({ blockSeparator: '\n\n' })
    },

    wordingSelection() {
        const { from, to } = this.editor().state.selection

        return from === to ? '' : this.editor().state.doc.textBetween(from, to, '\n\n', (node) => (node.type.name === 'variable' ? token(node.attrs) : '\n'))
    },

    placeWording(text) {
        const lines = (block) => block.split('\n').flatMap((line, index) => [...(index ? [{ type: 'hardBreak' }] : []), ...tokensToContent(line)])
        const blocks = text.trim().split(/\n{2,}/)
        const content = !rich
            ? tokensToContent(text.trim().replace(/\s*\n\s*/g, ' '))
            : blocks.length === 1 ? lines(blocks[0]) : blocks.map((block) => ({ type: 'paragraph', content: lines(block) }))
        this.editor().chain().focus().insertContent(content).run()
    },

    insert(path = this.active) {
        if (!path) return
        this.picking = false
        this.editor().chain().focus().insertContent([{ type: 'variable', attrs: { path } }, { type: 'text', text: ' ' }]).run()
    },
})
