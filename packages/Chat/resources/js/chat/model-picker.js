// Model picker helpers shared by every composer surface. `models` is ChatClient::modelPicker().
export function modelPickerModule({ persistSelection = false, ...models }) {
    return {
        ...models,
        selectedModel: 'auto',
        // Set when a plan-locked option is clicked; the picker renders an
        // inline upgrade hint (a silent no-op taught users the row was broken).
        lockedModelHint: false,

        selectModel(value) {
            if (!this.allowedModels.includes(value)) {
                this.lockedModelHint = true;
                return;
            }
            this.lockedModelHint = false;
            this.selectedModel = value;
            if (persistSelection) {
                try { localStorage.setItem('chat:model', value); } catch (_) { /* ignore */ }
            }
        },

        // Auto has no provider, so it reads its icon and colour from the `auto` key.
        providerIconHtml(provider) {
            return this.providerIcons[provider ?? 'auto'] || '';
        },

        providerIconColor(provider) {
            return ({
                auto: 'text-primary-600 dark:text-primary-400',
                anthropic: 'text-anthropic',
                openai: 'text-gray-900 dark:text-gray-200',
                gemini: 'text-blue-500',
                ollama: 'text-gray-500 dark:text-gray-400',
                selfhosted: 'text-gray-500 dark:text-gray-400',
            })[provider ?? 'auto'] || '';
        },

        modelLabel(value) {
            const found = this.modelOptions.find((o) => o.value === value);
            return (found ?? this.modelOptions[0])?.label ?? '';
        },

        modelProvider(value) {
            const found = this.modelOptions.find((o) => o.value === value);
            return found?.provider ?? null;
        },
    };
}
