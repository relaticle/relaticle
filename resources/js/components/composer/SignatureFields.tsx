import { TextField } from '../Dialog';
import { SwitchField } from '../form/SwitchField';
import { TextBox } from './TextBox';

export type SignatureText = { name: string; text: string; isDefault: boolean };

export const NO_SIGNATURE: SignatureText = { name: '', text: '', isDefault: false };

export const signatureBody = ({ name, text, isDefault }: SignatureText) => ({ name, content_html: text, is_default: isDefault });

type Props = { signature: SignatureText; labels: Record<keyof SignatureText, string>; errors: Record<string, string>; onChange: (changed: Partial<SignatureText>) => void };

export function SignatureFields({ signature: { name, text, isDefault }, labels, errors, onChange }: Props) {
    return (
        <>
            <TextField label={labels.name} value={name} error={errors.name} maxLength={100} required onChange={(typed) => onChange({ name: typed })} />
            <TextBox label={labels.text} value={text} error={errors.content_html} isPlain onChange={(written) => onChange({ text: written })} />
            <SwitchField label={labels.isDefault} checked={isDefault} onChange={(isOn) => onChange({ isDefault: isOn })} />
        </>
    );
}
