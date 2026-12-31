import { usePage } from '@inertiajs/react';
import { CircleUser, CircleX, EllipsisVertical, LogOut, Mail, Search, Send, UserMinus, UserPlus } from 'lucide-react';
import { useId, useState } from 'react';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Field, FieldError } from '@/components/ui/field';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { CompareRoles, type Comparison } from '../../components/CompareRoles';
import { Dialog } from '../../components/Dialog';
import { MEMBERS_INVITED, openInvite } from '../../components/frame/InviteMembers';
import { Questions } from '../../components/Questions';
import { Message } from '../../components/record/Message';
import { PagedList } from '../../components/settings/PagedList';
import { Section, SectionButton } from '../../components/settings/Section';
import { WorkspacePage } from '../../components/settings/SettingsPage';
import { usePagedList } from '../../components/settings/usePagedList';
import { SheetBar } from '../../components/SheetBar';
import type { Rows } from '../../components/table/types';
import { ToneBadge } from '../../components/ToneBadge';
import { ask } from '../../lib/ask';
import { useFrame } from '../../lib/frame';
import { send } from '../../lib/send';
import { useStrings } from '../../lib/strings';
import { fieldErrors } from '../../lib/toast';
import { useWindowEvent } from '../../lib/window-event';

type Entry = {
    id: string;
    name: string;
    email: string;
    image: string | null;
    subtitle: string | null;
    role: string;
    roleLabel: string;
    isOwner: boolean;
    invitation: 'pending' | 'expired' | null;
    can: { changeRole: boolean; remove: boolean; resend: boolean; revoke: boolean; leave: boolean };
};

type Props = {
    canInvite: boolean;
    asked: { search: string; perPage: number };
    sizes: number[];
    list: Pick<Rows, 'total' | 'overview' | 'page' | 'lastPage' | 'pages'> & { data: Entry[] };
    roles: { value: string; label: string; description: string }[];
    compare: Comparison;
};

const LIST = ['list', 'asked'];

export default function Members() {
    const t = useStrings();
    const { canInvite } = usePage<Props>().props;

    return (
        <WorkspacePage title={t('title')}>
            {canInvite && (
                <Section isAside heading={t('sections.invite.title')} description={t('sections.invite.description')}>
                    <SectionButton onClick={openInvite}>
                        <UserPlus />
                        {t('actions.invite_people')}
                    </SectionButton>
                </Section>
            )}
            <Roster />
            <Questions />
        </WorkspacePage>
    );
}

function Roster() {
    const t = useStrings();
    const { asked, sizes, list } = usePage<Props>().props;
    const asking = usePagedList({ asked, list, only: LIST });
    const [edited, setEdited] = useState<Entry | null>(null);
    const heading = t('sections.members.title');

    useWindowEvent(MEMBERS_INVITED, asking.refresh);

    const role = ({ isOwner, roleLabel }: Entry) => <ToneBadge tone={isOwner ? 'primary' : 'gray'}>{roleLabel}</ToneBadge>;
    const menu = (entry: Entry) => <EntryMenu entry={entry} onEdit={() => setEdited(entry)} />;

    return (
        <Section isAside isFlush heading={heading} description={t('sections.members.description')}>
            <PagedList
                label={heading}
                asking={asking}
                list={list}
                sizes={sizes}
                searchLabel={t('table.search_placeholder')}
                columns={[
                    { name: 'user', label: t('table.user'), className: 'w-full max-w-0 first:not-[th]:pl-3', draw: (entry) => <Person entry={entry} /> },
                    { name: 'role', label: t('table.role'), draw: role },
                    { name: 'status', label: t('table.status'), draw: ({ invitation }) => invitation && <ToneBadge tone={invitation === 'expired' ? 'danger' : 'info'}>{t(`table.invite_${invitation}`)}</ToneBadge> },
                    { name: 'actions', label: '', className: 'px-1.5', draw: menu },
                ]}
                phoneRow={(entry) => (
                    <li key={entry.id} data-row={entry.id} className="flex min-h-17 items-center gap-2 border-b border-gray-200 pr-1 pl-4 dark:border-white/10">
                        <Person entry={entry} />
                        <span className="shrink-0 last:mr-2">{role(entry)}</span>
                        {menu(entry)}
                    </li>
                )}
                empty={<Message icon={<Search className="size-5" />} heading={t('table.no_results.heading')} text={t('table.no_results.description')} />}
            />
            {edited && <ChangeRole entry={edited} onClose={() => setEdited(null)} />}
        </Section>
    );
}

const Person = ({ entry: { name, image, subtitle } }: { entry: Entry }) => (
    <div className="flex min-w-0 flex-1 items-center gap-3">
        {image ? (
            <img src={image} alt="" className="size-8 shrink-0 rounded-full object-cover" />
        ) : (
            <span className="grid size-8 shrink-0 place-items-center rounded-full bg-gray-100 text-gray-400 dark:bg-white/5 dark:text-gray-500">
                <Mail className="size-4" />
            </span>
        )}
        <div className="min-w-0">
            <p className="truncate text-sm/5 font-medium text-gray-950 max-sm:text-base/6 dark:text-white">{name}</p>
            {subtitle && <p className="truncate text-sm/5 text-gray-500 dark:text-gray-400">{subtitle}</p>}
        </div>
    </div>
);

function EntryMenu({ entry: { id, name, can }, onEdit }: { entry: Entry; onEdit: () => void }) {
    const t = useStrings();
    const { url } = useFrame();
    const [isOpen, setIsOpen] = useState(false);

    // The owner has nothing to choose from.
    if (!Object.values(can).includes(true)) {
        return null;
    }

    const sure = (action: string, method: 'put' | 'delete', path: string, body?: string, errorBag?: string) =>
        ask({ title: t(`actions.${action}`), body, submit: t('ui.confirm'), tone: method === 'delete' ? 'danger' : undefined, run: () => send(method, `${url}/${path}`, {}, errorBag) });

    const items = [
        { can: can.changeRole, Icon: CircleUser, label: t('actions.update_workspace_role'), run: onEdit },
        { can: can.resend, Icon: Send, label: t('actions.resend_workspace_invitation'), run: () => sure('resend_workspace_invitation', 'put', `invitations/${id}`) },
        { can: can.remove, Icon: UserMinus, label: t('actions.remove_workspace_member'), isDanger: true, run: () => sure('remove_workspace_member', 'delete', `workspace/members/${id}`, t('questions.remove', { name }), 'removeWorkspaceMember') },
        { can: can.revoke, Icon: CircleX, label: t('actions.revoke_workspace_invitation'), isDanger: true, run: () => sure('revoke_workspace_invitation', 'delete', `invitations/${id}`) },
        { can: can.leave, Icon: LogOut, label: t('actions.leave_workspace'), isDanger: true, run: () => sure('leave_workspace', 'delete', 'workspace/membership', t('questions.leave')) },
    ];

    return (
        <DropdownMenu open={isOpen} onOpenChange={setIsOpen}>
            <DropdownMenuTrigger render={<Button variant="ghost" size="icon-lg" aria-label={`${t('ui.actions')} ${name}`} title={t('ui.actions')} className="text-muted-foreground max-sm:size-11" />}>
                <EllipsisVertical />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" aria-label={t('ui.actions')} heading={<SheetBar title={name} onClose={() => setIsOpen(false)} />}>
                {items
                    .filter((item) => item.can)
                    .map(({ Icon, label, isDanger, run }) => (
                        <DropdownMenuItem key={label} variant={isDanger ? 'destructive' : 'default'} onClick={run}>
                            <Icon />
                            {label}
                        </DropdownMenuItem>
                    ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function ChangeRole({ entry: { id, name, email, role: current }, onClose }: { entry: Entry; onClose: () => void }) {
    const t = useStrings();
    const labelId = useId();
    const { url } = useFrame();
    const { roles, compare } = usePage<Props>().props;
    const [role, setRole] = useState(current);
    const [error, setError] = useState<string>();
    const [isBusy, setIsBusy] = useState(false);

    const save = async () => {
        setIsBusy(true);

        try {
            await send('put', `${url}/workspace/members/${id}`, { role });
            onClose();
        } catch (failure) {
            setError(fieldErrors(failure, ['role']).role);
        }

        setIsBusy(false);
    };

    return (
        <Dialog heading={t('actions.update_workspace_role')} description={t('who', { name, email })} submit={t('actions.save')} width="lg" busy={isBusy} onSubmit={() => void save()} onClose={onClose}>
            <Field data-invalid={error ? true : undefined}>
                <div className="flex items-center justify-between gap-2">
                    <span id={labelId} className="text-sm font-medium">
                        {t('role')}
                    </span>
                    <CompareRoles compare={compare} />
                </div>
                <RadioGroup aria-labelledby={labelId} value={role} className="gap-4" onValueChange={(next) => setRole(next as string)}>
                    {roles.map(({ value, label, description }) => (
                        <label key={value} className="flex cursor-pointer items-start gap-3">
                            <RadioGroupItem value={value} aria-label={label} className="mt-0.5" />
                            <span className="min-w-0 text-sm/5">
                                <span className="block font-medium max-sm:text-base/6">{label}</span>
                                <span className="block text-muted-foreground">{description}</span>
                            </span>
                        </label>
                    ))}
                </RadioGroup>
                {error && <FieldError>{error}</FieldError>}
            </Field>
        </Dialog>
    );
}
