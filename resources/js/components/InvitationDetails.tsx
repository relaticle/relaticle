import { ShieldCheck, Users, type LucideIcon } from 'lucide-react';
import { useStrings } from '../lib/strings';

type Props = { email: string; members: string; role: string | null };

// Who joins, who is there already and what the role allows.
export function InvitationDetails({ email, members, role }: Props) {
    const t = useStrings();

    return (
        <div className="space-y-5 border-t px-6 py-6">
            <p className="flex flex-col gap-0.5 rounded-xl border bg-gray-50 px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between sm:gap-3 dark:bg-gray-800/40">
                <span className="shrink-0 text-muted-foreground">{t('invitation.joining_as')}</span>
                <span className="font-medium break-all">{email}</span>
            </p>
            <ul className="space-y-3">
                <Fact icon={Users} text={members} />
                {role && <Fact icon={ShieldCheck} text={role} />}
            </ul>
        </div>
    );
}

const Fact = ({ icon: Icon, text }: { icon: LucideIcon; text: string }) => (
    <li className="flex items-start gap-3">
        <span className="mt-px flex size-6 shrink-0 items-center justify-center rounded-lg bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300">
            <Icon className="size-3.5" />
        </span>
        <span className="min-w-0 text-sm text-gray-600 dark:text-gray-300">{text}</span>
    </li>
);
