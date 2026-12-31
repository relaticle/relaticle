import { cn } from 'cn';
import { csrfToken } from '../../lib/page-request';
import type { MenuRow, Workspace } from '../../lib/frame';
import { ButtonLink } from '../ButtonLink';
import { actionText, itemLook, PanelItem } from '../Panel';
import { PathIcon } from '../PathIcon';

const postTo = (url: string) => {
    const form = Object.assign(document.createElement('form'), { method: 'post', action: url });

    form.append(Object.assign(document.createElement('input'), { type: 'hidden', name: '_token', value: csrfToken() }));
    document.body.append(form);
    form.submit();
};

export const MenuLinks = ({ rows, onChosen }: { rows: MenuRow[]; onChosen: () => void }) =>
    rows.map(({ name, label, icon, url, isNewTab, isPost }) =>
        isPost ? (
            <PanelItem key={name} className={actionText} onClick={() => postTo(url)}>
                <PathIcon d={icon} />
                {label}
            </PanelItem>
        ) : (
            <ButtonLink key={name} variant="ghost" href={url} target={isNewTab ? '_blank' : undefined} rel={isNewTab ? 'noopener' : undefined} data-panel-item="" className={cn(itemLook, actionText)} onClick={onChosen}>
                <PathIcon d={icon} />
                {label}
            </ButtonLink>
        ),
    );

export const WorkspaceImage = ({ workspace: { name, image }, className }: { workspace: Workspace; className?: string }) =>
    image ? (
        <img src={image} alt="" loading="lazy" className={cn('size-6 max-w-none shrink-0 rounded-md object-cover', className)} />
    ) : (
        <span aria-hidden="true" className={cn('flex size-6 shrink-0 items-center justify-center rounded-md bg-gray-950 text-xs font-semibold text-white', className)}>
            {name.charAt(0).toUpperCase()}
        </span>
    );
