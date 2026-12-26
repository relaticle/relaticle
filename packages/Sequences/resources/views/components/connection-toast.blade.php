@use('Filament\Notifications\Notification')

<div x-data="{
    stop: null,
    init() {
        this.stop = Livewire.interceptRequest(({ request, onError, onFailure }) => {
            onFailure(() => this.show(request));
            onError(({ preventDefault }) => this.show(request) && preventDefault());
        });
    },
    destroy() {
        this.stop();
    },
    show({ payload }) {
        const sent = payload.components.flatMap(({ calls }) => calls)
            .some(({ method, params }) => method === '__dispatch' && params[0] === 'notificationSent');
        const toasts = document.querySelector('.fi-no');
        if (!sent || !toasts) return false;
        const toast = this.$refs.toast.content.cloneNode(true).firstElementChild;
        toast.dataset.connectionToast = '';
        toasts.querySelector('[data-connection-toast]')?.remove();
        toasts.append(toast);
        this.$nextTick(() => Alpine.$data(toast).close = () => toast.remove());
        return true;
    },
}">
    <template x-ref="toast">
        {{ Notification::make('connection-failed')->danger()->title(__('sequences::editor.failed')) }}
    </template>
</div>
