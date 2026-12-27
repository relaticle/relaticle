import { createDocument, Editor, Extension, Mark, Node, wrappingInputRule } from '@tiptap/core'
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
// Where the browser finds each image. A new one is shown from the computer it came from until its step is saved.
const pictures = new Map()

// The server takes the id of an AI block as a ULID: ten characters of time, then sixteen at random.
const ulid = () => {
    const digits = '0123456789ABCDEFGHJKMNPQRSTVWXYZ'
    let time = Date.now()
    let head = ''
    for (let place = 0; place < 10; place++) {
        head = digits[time % 32] + head
        time = Math.floor(time / 32)
    }

    return head + [...crypto.getRandomValues(new Uint8Array(16))].map((byte) => digits[byte % 32]).join('')
}

const isAi = (path) => path.startsWith('ai.')

const token = ({ path, fallback }) => (fallback ? `{{${path}|${fallback}}}` : `{{${path}}}`)

const mark = (name, tag, aliases, key) => Mark.create({
    name,
    parseHTML: () => [tag, ...aliases].map((alias) => ({ tag: alias })),
    renderHTML: () => [tag, 0],
    addKeyboardShortcuts() {
        return { [key]: () => this.editor.commands.toggleMark(name) }
    },
})

// The server drops every other kind of link, and a text it changes would never count as saved.
const address = (text) => {
    const typed = text.trim()
    const named = /^(https?|mailto|tel):/i.test(typed)
    const mail = !named && /^[^\s@:/]+@[^\s@:/]+\.[^\s@:/]+$/.test(typed)
    const full = named ? typed : `${mail ? 'mailto:' : 'https://'}${typed}`
    if (/[\s{}]/.test(typed) || !URL.canParse(full)) return null
    const url = new URL(full)

    return named || mail || /\.[^.]/.test(url.hostname) ? url.href.replaceAll('`', '%60') : null
}

const Link = Mark.create({
    name: 'link',
    inclusive: false,
    addAttributes: () => ({ href: { default: null } }),
    parseHTML: () => [{
        tag: 'a[href]',
        getAttrs: (element) => {
            const href = address(element.getAttribute('href'))

            return href ? { href } : false
        },
    }],
    renderHTML: ({ mark }) => ['a', { href: mark.attrs.href, rel: 'noopener noreferrer nofollow', target: '_blank', class: 'underline' }, 0],
})

const list = (name, tag, key, find) => Node.create({
    name,
    group: 'block list',
    content: 'listItem+',
    parseHTML: () => [{ tag }],
    renderHTML: () => [tag, 0],
    addKeyboardShortcuts() {
        return { [key]: () => this.editor.commands.toggleList(name, 'listItem') }
    },
    addInputRules() {
        return [wrappingInputRule({ find, type: this.type })]
    },
})

const ListItem = Node.create({
    name: 'listItem',
    content: 'paragraph block*',
    defining: true,
    parseHTML: () => [{ tag: 'li' }],
    renderHTML: () => ['li', 0],
    addKeyboardShortcuts() {
        return {
            Enter: () => this.editor.commands.splitListItem('listItem'),
            Tab: () => this.editor.commands.sinkListItem('listItem'),
            'Shift-Tab': () => this.editor.commands.liftListItem('listItem'),
        }
    },
})

// An added image is stored as the path of its file. One that came with a template keeps its web address.
const imageNode = (picture) => Node.create({
    name: 'image',
    group: 'inline',
    inline: true,
    draggable: true,
    addAttributes: () => Object.fromEntries(['data-id', 'src', 'alt', 'width', 'height'].map((name) => [name, { default: null }])),
    parseHTML: () => [{ tag: 'img[data-id]' }, { tag: 'img[src^="https://"]' }],
    renderHTML({ node }) {
        const { 'data-id': path, src, ...rest } = node.attrs

        return ['img', Object.fromEntries(Object.entries({ 'data-id': path, src: path ? picture(path) : src, ...rest }).filter(([, value]) => value !== null))]
    },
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
            class: `chat-chip sequence-variable${isAi(node.attrs.path) ? ' sequence-ai' : ''}`,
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
    template.content.querySelectorAll('img[data-id]').forEach((image) => image.removeAttribute('src'))

    return template.innerHTML
}

// Without variables the text is final, so braces in it are only braces.
export default ({ step, field, rich, media, answered, placeholder, variables, scopes, texts, autofocus = false }) => ({
    picking: false,
    place: {},
    linking: null,
    writing: null,
    uploading: false,
    query: '',
    active: null,
    chip: null,
    marks: {},
    sent: null,

    init() {
        const editor = new Editor({
            element: this.$refs.editor,
            autofocus,
            extensions: [
                rich ? Document : Document.extend({ content: 'paragraph' }),
                Paragraph, Text, History,
                Placeholder.configure({ showOnlyWhenEditable: false, placeholder: ({ editor }) => (editor.isEditable ? placeholder : (texts.missing ?? '')) }),
                ...(variables ? [variableNode((attrs) => this.describe(attrs))] : []),
                ...(rich ? [
                    HardBreak, Link, mark('bold', 'strong', ['b'], 'Mod-b'), mark('italic', 'em', ['i'], 'Mod-i'), mark('strike', 's', ['del', 'strike'], 'Mod-Shift-s'),
                    ListItem, list('bulletList', 'ul', 'Mod-Shift-8', /^\s*[-*]\s$/), list('orderedList', 'ol', 'Mod-Shift-7', /^\s*1\.\s$/),
                ] : []),
                ...(rich && media ? [imageNode((path) => this.picture(path))] : []),
            ],
            content: this.content(this.value()),
            editorProps: {
                attributes: { class: 'sequence-field', role: 'textbox', 'aria-multiline': rich ? 'true' : 'false', 'aria-label': texts.label },
                handleKeyDown: (view, event) => !rich && event.key === 'Enter',
                handleTextInput: (view, from, to, text) => {
                    if (!variables || text !== '{' || view.state.doc.textBetween(Math.max(0, from - 1), from) !== '{') return false
                    view.dispatch(view.state.tr.delete(from - 1, to))
                    this.openPicker()

                    return true
                },
                transformPastedText: (text) => (rich ? text : text.replace(/\s*\n\s*/g, ' ')),
            },
            onUpdate: () => this.push(),
            onSelectionUpdate: ({ editor }) => this.track(editor),
            onFocus: () => {
                this.picking = false
                this.linking = null
                if (!this.writing?.id) this.writing = null
            },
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

    // A later email of one conversation shows the subject of the first one and keeps its own for when that changes.
    from() {
        return (!rich && answered()) || step
    },

    isAnswer() {
        return this.from() !== step && !/^\s*re:/i.test(this.value())
    },

    value() {
        return this.$wire.steps[this.from()]?.[field] ?? ''
    },

    receive(value) {
        this.sent = value
        received.set(this.$refs.editor, { value, document: createDocument(this.content(value), this.editor().schema) })
    },

    content(value) {
        if (rich) return variables ? tokensToSpans(value) : value

        return { type: 'doc', content: [{ type: 'paragraph', content: tokensToContent(value) }] }
    },

    push() {
        const editor = this.editor()
        const original = received.get(this.$refs.editor)
        const typed = () => (rich ? (editor.isEmpty ? '' : spansToTokens(editor.getHTML())) : editor.getText())
        const value = original.document.eq(editor.state.doc) ? original.value : typed()
        if (!this.$wire.steps[step] || this.from() !== step || value === this.sent) return
        this.sent = value
        this.$wire.steps[step][field] = value
        this.$refs.editor.dispatchEvent(new Event('input', { bubbles: true }))
    },

    refresh() {
        this.$nextTick(() => this.editor().commands.setContent(this.content(this.value()), { emitUpdate: false }))
    },

    track(editor) {
        const node = editor.isEditable ? editor.state.selection.node : null
        this.chip = node?.type.name === 'variable' ? { ...node.attrs, ...this.describe(node.attrs) } : null
        const prompt = this.chip && isAi(this.chip.path) ? this.prompts().find(({ id }) => `ai.${id}` === this.chip.path) : null
        if (prompt && prompt.id !== this.writing?.id) this.writing = { ...prompt, missing: false }
        if (!prompt && this.writing?.id) this.writing = null
        this.marks = Object.fromEntries(['bold', 'italic', 'strike', 'link', 'bulletList', 'orderedList'].map((name) => [name, editor.isActive(name)]))
    },

    describe({ path, fallback }) {
        const variable = variables()[path]
        const label = !variable ? texts.unknown : isAi(path)
            ? `${texts.mark} ${variable.label.length > 60 ? `${variable.label.slice(0, 60).trim()}…` : variable.label}`
            : `${scopes[variable.scope]} › ${variable.label}`
        const title = [variable?.detail, variable && isAi(path) ? variable.label : null, variable?.protected ? texts.protected : null, fallback ? `${texts.fallback}: ${fallback}` : null]

        return {
            label: fallback ? `${label} | ${fallback}` : label,
            title: title.filter(Boolean).join(' · '),
            known: !!variable,
            protected: !!variable?.protected,
            takesFallback: variable?.fallback !== false,
        }
    },

    setEditable(editable) {
        const editor = this.editor()
        const own = editable && this.from() === step
        editor?.setEditable(own, false)
        editor?.view.dom.setAttribute('aria-readonly', own ? 'false' : 'true')
    },

    toggle(name) {
        this.editor().chain().focus().toggleMark(name).run()
        this.track(this.editor())
    },

    toggleList(name) {
        this.editor().chain().focus().toggleList(name, 'listItem').run()
        this.track(this.editor())
    },

    prompts() {
        return this.$wire.steps[step]?.prompts ?? []
    },

    openWriter() {
        this.picking = false
        this.linking = null
        this.writing = { id: null, instruction: '', length: 'sentence', missing: false }
        this.$nextTick(() => {
            this.reveal('[data-ai-form]')
            this.$refs.instruction?.focus({ preventScroll: true })
        })
    },

    // The caret goes behind a chosen block, so the next click chooses it again.
    closeWriter() {
        this.writing = null
        this.editor().commands.focus(this.editor().state.selection.to)
    },

    // The instruction is stored beside the text, and the text holds only the id.
    applyWriter() {
        const { id, length } = this.writing
        const instruction = this.writing.instruction.trim()
        this.writing.missing = !instruction
        if (!instruction) return this.$refs.instruction.focus()
        const prompt = { id: id ?? ulid(), instruction, length }
        this.$wire.steps[step].prompts = id ? this.prompts().map((known) => (known.id === id ? prompt : known)) : [...this.prompts(), prompt]
        if (!id) {
            this.writing = null

            return this.insert(`ai.${prompt.id}`)
        }
        // ProseMirror keeps the DOM of a node that did not change, and here only its label did.
        const { label, title } = this.describe({ path: `ai.${id}` })
        this.$refs.editor.querySelectorAll(`[data-variable-chip="ai.${id}"]`).forEach((chip) => Object.assign(chip, { textContent: label, title }))
        this.$refs.editor.dispatchEvent(new Event('input', { bubbles: true }))
        this.closeWriter()
    },

    openLink() {
        this.picking = false
        this.writing = null
        this.linking = { address: (this.editor().getAttributes('link').href ?? '').replace(/^mailto:/, ''), wrong: false }
        this.$nextTick(() => {
            this.reveal('[data-link-form]')
            this.$refs.address.focus({ preventScroll: true })
            this.$refs.address.select()
        })
    },

    // A form opens under the text, which may be below the window. It opens with `hidden`, because x-show waits a frame longer than $nextTick in Safari.
    reveal(form) {
        this.$root.querySelector(form)?.scrollIntoView({ block: 'nearest' })
    },

    showChip() {
        if (!this.chip) return
        const form = isAi(this.chip.path) ? '[data-ai-form]' : '[data-variable-fallback]'
        this.$nextTick(() => this.reveal(form))
    },

    closeLink() {
        this.linking = null
        this.focusEditor()
    },

    applyLink() {
        const typed = this.linking.address.trim()
        const href = address(typed)
        this.linking.wrong = !href
        if (!href) return this.$refs.address.focus()
        const editor = this.editor()
        const mark = { type: 'link', attrs: { href } }
        const change = editor.chain().focus()
        if (editor.isActive('link')) change.extendMarkRange('link').setMark('link', mark.attrs)
        else if (editor.state.selection.empty) change.insertContent({ type: 'text', text: typed, marks: [mark] })
        else change.setMark('link', mark.attrs)
        change.run()
        this.linking = null
        this.track(editor)
    },

    removeLink() {
        this.editor().chain().focus().extendMarkRange('link').unsetMark('link').run()
        this.linking = null
        this.track(this.editor())
    },

    picture(path) {
        if (!pictures.has(path) && this.$wire.images[path]) pictures.set(path, this.$wire.images[path])

        return pictures.get(path) ?? null
    },

    async upload(input, image) {
        const files = [...input.files]
        input.value = ''
        if (!files.length || this.uploading) return
        const large = files.filter((file) => file.size > media.max).map((file) => file.name)
        if (large.length) return new FilamentNotification().title(media.tooLarge.replace(':files', () => large.join(', '))).danger().send()
        this.uploading = true
        try {
            // Livewire takes one file at a time when its temporary files are in a bucket.
            for (const [index, file] of files.entries()) {
                if (!await new Promise((resolve) => this.$wire.upload(`uploads.${step}.${index}`, file, () => resolve(true), () => resolve(false)))) return
            }
            if (!this.$wire.steps[step]) return
            if (!image) return await this.$wire.addFiles(step)
            const added = await this.$wire.addImage(step)
            if (!added || !this.editor()) return
            pictures.set(added.id, URL.createObjectURL(files[0]))
            this.editor().chain().focus().insertContent({ type: 'image', attrs: { 'data-id': added.id, alt: added.alt } }).run()
        } finally {
            this.uploading = false
        }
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
        const matches = Object.values(variables()).filter((variable) => variable.scope !== 'ai').filter((variable) => {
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
        this.place = this.placement()
        this.linking = null
        this.writing = null
        this.picking = true
        this.query = ''
        this.active = this.options()[0]?.path ?? null
        this.$nextTick(() => (window.avoidsSearchFocus() ? this.$refs.picker : this.$refs.search).focus({ preventScroll: true }))
    },

    // The list opens under its button, or above it where the window has more room. On a phone it is a sheet.
    placement() {
        if (window.phoneScreen.matches) return {}
        const field = this.$root.getBoundingClientRect()
        const button = this.$refs.insert.getBoundingClientRect()
        const below = window.innerHeight - button.bottom - 16
        const above = button.top - this.$refs.header.getBoundingClientRect().bottom - 16
        const up = below < 320 && above > below

        return {
            '--menu-room': `${up ? above : below}px`,
            left: `${Math.max(0, Math.min(button.left - field.left, field.width - 320))}px`,
            ...(up ? { bottom: `${field.bottom - button.top + 4}px` } : { top: `${button.bottom - field.top + 4}px` }),
        }
    },

    close() {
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

    insert(path = this.active) {
        if (!path) return
        this.picking = false
        this.editor().chain().focus().insertContent({ type: 'variable', attrs: { path } }).run()
    },
})
