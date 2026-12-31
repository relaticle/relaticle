import { cn } from 'cn';
import { Check, ChevronsUpDown, Lock } from 'lucide-react';
import { useState } from 'react';
import { Popover, PopoverTrigger } from '@/components/ui/popover';
import type { ModelOption, ModelPicker as Picker } from '../../../../packages/Chat/resources/js/chat/model-picker';
import { useStrings } from '../../lib/strings';
import { itemLook, Panel, whenChanged } from '../Panel';
import { Markup } from './parts';

export function ModelPicker({ picker }: { picker: Picker }) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);
    const provider = picker.modelProvider(picker.selectedModel);
    const icon = picker.selectedModel !== 'auto' && picker.providerIconHtml(provider);

    const close = () => {
        setIsOpen(false);
        picker.lockedModelHint = false;
    };

    const pick = ({ value }: ModelOption) => {
        picker.selectModel(value);

        if (picker.allowedModels.includes(value)) {
            close();
        }
    };

    return (
        <Popover open={isOpen} onOpenChange={whenChanged({ onOpen: () => setIsOpen(true), onClose: close })}>
            <PopoverTrigger
                data-model-picker=""
                aria-haspopup="listbox"
                aria-label={t('models.select')}
                className={cn(
                    'chat-button h-chat-control gap-1 border px-2 max-sm:h-chat-touch',
                    isOpen
                        ? 'border-(--border-default) bg-(--surface-control-hover-bg) text-gray-900 dark:text-white'
                        : 'border-transparent bg-transparent text-gray-600 hover:border-(--border-default) hover:bg-(--surface-control-hover-bg) hover:text-gray-900 dark:text-gray-300 dark:hover:text-white',
                )}
            >
                {icon && <Markup html={icon} aria-hidden="true" className={cn('inline-flex size-3.5 shrink-0 items-center justify-center', picker.providerIconColor(provider))} />}
                <span>{picker.modelLabel(picker.selectedModel)}</span>
                <ChevronsUpDown className="size-3" aria-hidden="true" />
            </PopoverTrigger>
            <Panel title={t('models.select')} side="top" align="end" onClose={close} className="w-64 overflow-hidden" data-model-menu="">
                <div role="listbox" aria-label={t('models.options')} data-model-options="" className="min-h-0 overflow-y-auto overscroll-contain">
                    {picker.modelOptions.map((option) => (
                        <Option key={option.value} picker={picker} option={option} onPick={() => pick(option)} />
                    ))}
                </div>
                {picker.lockedModelHint && (
                    <div role="status" className="mt-1 shrink-0 border-t border-(--border-subtle) px-2 pt-2 pb-1 text-xs text-gray-500 dark:text-gray-400">
                        <span>{t(picker.paymentLocked ? 'models.after_payment' : 'models.on_pro')}</span>{' '}
                        {picker.upgradeUrl && (
                            <a href={picker.upgradeUrl} className="chat-link text-primary-600 dark:text-primary-400">
                                {t(picker.paymentLocked ? 'models.billing' : 'models.upgrade')}
                            </a>
                        )}
                    </div>
                )}
            </Panel>
        </Popover>
    );
}

function Option({ picker, option, onPick }: { picker: Picker; option: ModelOption; onPick: () => void }) {
    const t = useStrings();
    const isAllowed = picker.allowedModels.includes(option.value);
    const isChosen = isAllowed && picker.selectedModel === option.value;

    return (
        <button
            type="button"
            role="option"
            aria-selected={isChosen}
            aria-disabled={!isAllowed}
            data-panel-item=""
            data-model-option=""
            className={cn(
                itemLook,
                'items-center text-sm outline-none hover:bg-muted [&_svg:not([class*=text-])]:text-inherit dark:[&_svg:not([class*=text-])]:text-inherit',
                isAllowed ? 'text-gray-950 dark:text-white' : 'cursor-default text-gray-500 dark:text-gray-400',
            )}
            onClick={onPick}
        >
            <Markup
                html={picker.providerIconHtml(option.provider)}
                aria-hidden="true"
                data-model-option-icon=""
                className={cn('inline-flex size-menu-icon shrink-0 items-center justify-center', picker.providerIconColor(option.provider))}
            />
            <span title={option.label} className="flex-1 truncate text-start">
                {option.label}
            </span>
            {!isAllowed && (
                <span className="ms-auto inline-flex shrink-0 items-center gap-1 rounded-full bg-amber-100 px-2 py-0.5 text-[length:var(--text-micro)] font-medium text-amber-700 dark:bg-amber-900/30 dark:text-amber-300">
                    <Lock className="size-2.5" aria-hidden="true" />
                    <span>{t(picker.paymentLocked ? 'models.locked' : 'models.pro')}</span>
                </span>
            )}
            {isChosen && <Check className="ml-auto size-menu-icon text-primary-600 dark:text-primary-400" aria-hidden="true" />}
        </button>
    );
}
