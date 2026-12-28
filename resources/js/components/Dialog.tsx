import { X } from 'lucide-react';
import { useEffect, useId, useRef, type FormEvent, type KeyboardEvent, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { useStrings } from '../lib/strings';
import { Button } from './ui';

const focusable = 'a[href], button:not([disabled]):not([tabindex="-1"]), input:not([disabled]), select:not([disabled]), textarea:not([disabled])';

type Props = {
    heading: string;
    description?: string;
    submit: string;
    tone?: 'primary' | 'danger';
    width?: 'md' | '3xl';
    busy?: boolean;
    children?: ReactNode;
    onSubmit: () => void;
    onClose: () => void;
};

export function Dialog({ heading, description, submit, tone = 'primary', width = 'md', busy = false, children, onSubmit, onClose }: Props) {
    const t = useStrings();
    const id = useId();
    const form = useRef<HTMLFormElement>(null);

    useEffect(() => {
        const opener = document.activeElement;

        (form.current?.querySelector<HTMLElement>('.fi-modal-content input') ?? form.current?.querySelector<HTMLElement>('[type=submit]'))?.focus();

        return () => {
            if (opener instanceof HTMLElement && opener.isConnected) {
                opener.focus();
            }
        };
    }, []);

    const keepFocus = (event: KeyboardEvent) => {
        if (event.key === 'Escape') {
            event.stopPropagation();
            onClose();
        }

        if (event.key !== 'Tab') {
            return;
        }

        const stops = [...(form.current?.querySelectorAll<HTMLElement>(focusable) ?? [])];
        const edge = event.shiftKey ? stops[0] : stops.at(-1);

        if (document.activeElement === edge) {
            event.preventDefault();
            (event.shiftKey ? stops.at(-1) : stops[0])?.focus();
        }
    };

    const save = (event: FormEvent) => {
        event.preventDefault();
        event.stopPropagation();

        if (!busy) {
            onSubmit();
        }
    };

    return createPortal(
        <div role="dialog" aria-modal="true" aria-labelledby={id} className="fi-modal fi-absolute-positioning-context fi-modal-open" onKeyDown={keepFocus}>
            <div aria-hidden="true" className="fi-modal-close-overlay" />
            <div className="fi-modal-window-ctn fi-clickable" onMouseDown={(event) => event.target === event.currentTarget && onClose()}>
                <form ref={form} onSubmit={save} className={`fi-modal-window fi-modal-window-has-close-btn fi-modal-window-has-footer fi-align-start fi-width-${width} ${children ? 'fi-modal-window-has-content' : ''}`}>
                    <div className="fi-modal-header">
                        <button type="button" tabIndex={-1} title={t('ui.close')} aria-label={t('ui.close')} className="fi-icon-btn fi-size-md fi-modal-close-btn" onClick={onClose}>
                            <X className="fi-icon fi-size-lg" />
                        </button>
                        <div>
                            <h2 id={id} className="fi-modal-heading">
                                {heading}
                            </h2>
                            {description && <p className="fi-modal-description">{description}</p>}
                        </div>
                    </div>
                    {children && <div className="fi-modal-content">{children}</div>}
                    <div className="fi-modal-footer fi-align-start">
                        <div className="fi-modal-footer-actions">
                            <Button type="submit" tone={tone} disabled={busy}>
                                {submit}
                            </Button>
                            <Button onClick={onClose}>{t('ui.cancel')}</Button>
                        </div>
                    </div>
                </form>
            </div>
        </div>,
        document.body,
    );
}

type FieldProps = { label: string; value: string; onChange: (value: string) => void; hint?: string; error?: string; placeholder?: string; maxLength?: number; required?: boolean };

export function TextField({ label, value, onChange, hint, error, placeholder, maxLength = 255, required = false }: FieldProps) {
    const id = useId();

    return (
        <div className="fi-fo-field">
            <div className="fi-fo-field-label-col">
                <div className="fi-fo-field-label-ctn">
                    <label htmlFor={id} className="fi-fo-field-label">
                        <span className="fi-fo-field-label-content">
                            {label}
                            {required && (
                                <sup aria-hidden="true" className="fi-fo-field-label-required-mark">
                                    *
                                </sup>
                            )}
                        </span>
                    </label>
                </div>
            </div>
            <div className="fi-fo-field-content-col">
                <div className={`fi-fo-text-input fi-input-wrp ${error ? 'fi-invalid' : ''}`}>
                    <div className="fi-input-wrp-content-ctn">
                        <input
                            id={id}
                            type="text"
                            className="fi-input"
                            value={value}
                            required={required}
                            maxLength={maxLength}
                            placeholder={placeholder}
                            aria-invalid={error ? true : undefined}
                            aria-describedby={error || hint ? `${id}-note` : undefined}
                            onChange={(event) => onChange(event.target.value)}
                        />
                    </div>
                </div>
                {(error || hint) && (
                    <p id={`${id}-note`} className={error ? 'fi-fo-field-wrp-error-message' : 'fi-sc-text'}>
                        {error ?? hint}
                    </p>
                )}
            </div>
        </div>
    );
}
