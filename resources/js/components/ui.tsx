import type { LucideIcon } from 'lucide-react';
import type { ButtonHTMLAttributes, ReactNode, Ref } from 'react';

const TONES = {
    gray: '',
    primary:
        'fi-color fi-color-primary fi-bg-color-600 hover:fi-bg-color-500 dark:fi-bg-color-600 dark:hover:fi-bg-color-500 fi-text-color-0 hover:fi-text-color-0 dark:fi-text-color-0 dark:hover:fi-text-color-0',
    danger: 'fi-color fi-color-danger fi-bg-color-600 hover:fi-bg-color-500 dark:fi-bg-color-600 dark:hover:fi-bg-color-500 fi-text-color-0 hover:fi-text-color-0 dark:fi-text-color-0 dark:hover:fi-text-color-0',
};

type ButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & { tone?: keyof typeof TONES; icon?: LucideIcon; ref?: Ref<HTMLButtonElement> };

export function Button({ tone = 'gray', icon: Icon, className = '', children, ...props }: ButtonProps) {
    return (
        <button type="button" {...props} className={`fi-btn fi-size-sm ${TONES[tone]} ${props.disabled ? 'fi-disabled' : ''} ${className}`}>
            {Icon && <Icon className="fi-icon fi-size-sm" />}
            {children}
        </button>
    );
}

type MenuButtonProps = ButtonProps & { isOpen: boolean; opens?: 'menu' | 'dialog' };

export function MenuButton({ isOpen, opens = 'menu', ...props }: MenuButtonProps) {
    return (
        <div className="fi-dropdown-trigger">
            <Button data-pop-trigger aria-haspopup={opens} aria-expanded={isOpen} {...props} />
        </div>
    );
}

type IconButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & { label: string; icon: LucideIcon; ref?: Ref<HTMLButtonElement> };

export function IconButton({ label, icon: Icon, className = '', ...props }: IconButtonProps) {
    return (
        <button type="button" title={label} aria-label={label} {...props} className={`fi-icon-btn fi-size-sm ${className}`}>
            <Icon className="fi-icon fi-size-md" />
        </button>
    );
}

type MenuItemProps = ButtonHTMLAttributes<HTMLButtonElement> & { icon?: LucideIcon; danger?: boolean; children: ReactNode };

export function MenuItem({ icon: Icon, danger = false, className = '', children, ...props }: MenuItemProps) {
    const tone = danger ? 'fi-color fi-color-danger fi-text-color-600 hover:fi-text-color-700 dark:fi-text-color-400 dark:hover:fi-text-color-400' : '';

    return (
        <button type="button" role="menuitem" tabIndex={-1} data-pop-item {...props} className={`fi-dropdown-list-item ${tone} ${props.disabled ? 'fi-disabled' : ''} ${className}`}>
            {Icon && <Icon className={`fi-icon fi-size-md ${danger ? 'fi-color fi-color-danger' : ''}`} />}
            <span className="fi-dropdown-list-item-label">{children}</span>
        </button>
    );
}
