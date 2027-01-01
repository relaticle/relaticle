export type ModelOption = { value: string; label: string; provider: string | null };
export type Models = { modelOptions: ModelOption[]; allowedModels: string[]; [detail: string]: unknown };

export type ModelPicker = {
    selectedModel: string;
    modelOptions: ModelOption[];
    allowedModels: string[];
    lockedModelHint: boolean;
    paymentLocked: boolean;
    upgradeUrl: string | null;
    currentPlanLabel: string | null;
    selectModel(value: string): void;
    modelLabel(value: string): string;
    modelProvider(value: string): string | null;
    providerIconHtml(provider: string | null): string;
    providerIconColor(provider: string | null): string;
};

export function modelPickerModule(models: Models & { persistSelection?: boolean }): ModelPicker;
