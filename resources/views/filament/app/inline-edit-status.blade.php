<div
    role="status"
    aria-live="polite"
    class="fi-inline-edit-status sr-only"
    x-data="{
        message: '',
        focusRow: null,
        init() {
            $wire.$intercept(({ action, onSend, onError, onFailure, onFinish }) => {
                const isInlineSave = action.name === 'saveInlineEdit' || (['$commit', '$set'].includes(action.name) && $wire.editingField)

                if (! isInlineSave && action.name !== 'saveFieldValue') {
                    return
                }

                const row = isInlineSave ? $wire.editingRow : null

                const fail = () => {
                    this.message = @js(__('filament/record-page.inline_edit.failed'));
                    this.$dispatch('inline-edit-failed', { row })
                }

                onSend(() => this.message = @js(__('filament/record-page.inline_edit.saving')));
                onError(fail)
                onFailure(fail)
                onFinish(() => {
                    this.message === @js(__('filament/record-page.inline_edit.saving')) && (this.message = '')
                    this.restoreFocus()
                })
            })
        },
        restoreFocus() {
            const row = this.focusRow
            this.focusRow = null

            if (row && [null, document.body].includes(document.activeElement)) {
                document.querySelector(`[data-inline-row='${CSS.escape(row)}']`)?.focus()
            }
        },
    }"
    x-on:inline-edit-saved.window="message = @js(__('filament/record-page.inline_edit.saved')); focusRow = $event.detail.row"
    x-on:inline-edit-refused.window="focusRow = $event.detail.row"
    x-on:inline-edit-invalid.window="message = $event.detail.message"
    x-text="message"
></div>
