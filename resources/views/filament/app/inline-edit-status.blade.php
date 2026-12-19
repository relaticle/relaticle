<div
    role="status"
    aria-live="polite"
    class="fi-inline-edit-status sr-only"
    x-data="{
        message: '',
        init() {
            $wire.$intercept(({ action, onSend, onError, onFailure, onFinish }) => {
                if (! ['saveInlineEdit', 'saveFieldValue'].includes(action.name) && ! (action.name === '$commit' && $wire.editingField)) {
                    return
                }

                const fail = () => {
                    this.message = @js(__('filament/record-page.inline_edit.failed'));
                    this.$dispatch('inline-edit-failed')
                }

                onSend(() => this.message = @js(__('filament/record-page.inline_edit.saving')));
                onError(fail)
                onFailure(fail)
                onFinish(() => this.message === @js(__('filament/record-page.inline_edit.saving')) && (this.message = ''));
            })
        },
    }"
    x-on:inline-edit-saved.window="message = @js(__('filament/record-page.inline_edit.saved'))"
    x-text="message"
></div>
