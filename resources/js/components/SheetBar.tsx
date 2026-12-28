import { ChevronLeft, X } from 'lucide-react';
import { useStrings } from '../lib/strings';

type Props = { title: string; onClose: () => void; onBack?: () => void };

export function SheetBar({ title, onClose, onBack }: Props) {
    const t = useStrings();

    return (
        <div className="fi-sheet-bar">
            <span aria-hidden="true" className="fi-sheet-handle" />
            {onBack && (
                <button type="button" aria-label={t('views.back')} className="fi-phone-bar-btn fi-sheet-back" onClick={onBack}>
                    <ChevronLeft className="fi-icon fi-size-md" />
                </button>
            )}
            <span className="fi-sheet-title">{title}</span>
            <button type="button" aria-label={t('ui.close')} className="fi-phone-bar-btn" onClick={onClose}>
                <X className="fi-icon fi-size-md" />
            </button>
        </div>
    );
}
