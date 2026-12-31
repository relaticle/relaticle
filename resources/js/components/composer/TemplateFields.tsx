import { useStrings } from '../../lib/strings';
import { TextField } from '../Dialog';
import { SwitchField } from '../form/SwitchField';
import { TextBox } from './TextBox';

export type Template = { name: string; subject: string; text: string; isShared: boolean };

export const templateBody = ({ name, subject, text, isShared }: Template) => ({ name, subject, body_html: text, is_shared: isShared });

type Props = { template: Template; variables: Record<string, string>; errors: Record<string, string>; canShare?: boolean; onChange: (changed: Partial<Template>) => void };

export function TemplateFields({ template: { name, subject, text, isShared }, variables, errors, canShare = true, onChange }: Props) {
    const t = useStrings();
    const field = (key: string) => t(`composer.template_form.${key}`);

    return (
        <>
            <TextField label={field('name.label')} value={name} error={errors.name} maxLength={100} required onChange={(typed) => onChange({ name: typed })} />
            <TextField label={field('subject.label')} value={subject} error={errors.subject} required onChange={(typed) => onChange({ subject: typed })} />
            <TextBox label={field('body_html.label')} value={text} variables={variables} error={errors.body_html} onChange={(written) => onChange({ text: written })} />
            <SwitchField label={field('is_shared.label')} hint={field('is_shared.helper_text')} checked={isShared} disabled={!canShare} onChange={(shared) => onChange({ isShared: shared })} />
        </>
    );
}
