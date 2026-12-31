import { router, usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { useId } from 'react';
import { Checkbox } from '@/components/ui/checkbox';
import { Switch } from '@/components/ui/switch';
import { PathIcon } from '../../components/PathIcon';
import { Section } from '../../components/settings/Section';
import { accountLayout, AccountPage } from '../../components/settings/SettingsPage';
import { useFrame } from '../../lib/frame';
import { request } from '../../lib/http';
import { useStrings } from '../../lib/strings';
import { tellProblem } from '../../lib/toast';

type Digest = { type: string; channel: string; isOn: boolean };
type Channel = { name: string; label: string; icon: string };
type Type = { name: string; label: string; description: string; isOn: Record<string, boolean> };
type Props = { digest: Digest; channels: Channel[]; types: Type[] };

export default function Notifications() {
    const t = useStrings();
    const id = useId();
    const { url } = useFrame();
    const { digest, channels, types } = usePage<Props>().props;

    // The box changes at once and goes back when the server refuses. The page keeps the choice for the way back to it.
    const save = async (type: string, channel: string, isOn: boolean) => {
        const show = (shown: boolean) =>
            router.replace<Props>({
                preserveScroll: true,
                preserveState: true,
                // The member can be on another page by the time the server refuses.
                props: (page) =>
                    'digest' in page
                        ? {
                              ...page,
                              digest: type === page.digest.type ? { ...page.digest, isOn: shown } : page.digest,
                              types: page.types.map((other) => (other.name === type ? { ...other, isOn: { ...other.isOn, [channel]: shown } } : other)),
                          }
                        : page,
            });

        show(isOn);

        try {
            await request(`${url}/account/notifications`, { method: 'PUT', body: { type, channel, isOn } });
        } catch (failure) {
            show(!isOn);
            tellProblem(failure);
        }
    };

    return (
        <AccountPage title={t('title')}>
            <Section isRoomy heading={t('digest.heading')}>
                <div className="flex items-center justify-between gap-4">
                    <Named id={id} label={t('digest.title')} description={t('digest.description')} />
                    <Switch aria-labelledby={id} aria-describedby={`${id}-text`} checked={digest.isOn} onCheckedChange={(isOn) => void save(digest.type, digest.channel, isOn)} />
                </div>
            </Section>
            <Section isRoomy heading={t('collaboration.heading')}>
                <div className="divide-y divide-gray-200 sm:-mx-6 sm:-my-4 dark:divide-white/10">
                    <div className="flex items-center gap-4 px-6 py-3 text-sm font-medium max-sm:hidden">
                        <span className="flex flex-1 items-center gap-2 text-gray-500 dark:text-gray-400">
                            <Bell className="size-4" />
                            {t('collaboration.notify_me_about')}
                        </span>
                        {channels.map(({ name, label, icon }) => (
                            <span key={name} aria-hidden="true" className="flex w-16 items-center justify-center gap-1.5 whitespace-nowrap text-gray-950 dark:text-white">
                                <PathIcon d={icon} className="size-4" />
                                {label}
                            </span>
                        ))}
                    </div>
                    {types.map((type) => (
                        <div key={type.name} role="group" aria-labelledby={`${id}-${type.name}`} className="flex items-center gap-4 px-6 py-4 max-sm:flex-wrap max-sm:gap-0 max-sm:px-0 max-sm:pb-2">
                            <Named id={`${id}-${type.name}`} label={type.label} description={type.description} className="flex-1 max-sm:basis-full max-sm:pb-1" />
                            {channels.map(({ name, label, icon }) =>
                                name in type.isOn ? (
                                    <label key={name} className="flex justify-center max-sm:min-h-11 max-sm:basis-full max-sm:items-center max-sm:justify-between sm:w-16">
                                        <span className="flex items-center gap-2 text-sm text-gray-950 sm:sr-only dark:text-white">
                                            <PathIcon d={icon} className="size-4 text-gray-500 dark:text-gray-400" />
                                            {label}
                                        </span>
                                        <Checkbox checked={type.isOn[name]} className="max-sm:size-5" onCheckedChange={(isOn) => void save(type.name, name, isOn)} />
                                    </label>
                                ) : (
                                    <span key={name} className="w-16 max-sm:hidden" />
                                ),
                            )}
                        </div>
                    ))}
                </div>
            </Section>
        </AccountPage>
    );
}

Notifications.layout = accountLayout;

const Named = ({ id, label, description, className }: { id: string; label: string; description: string; className?: string }) => (
    <div className={className}>
        <p id={id} className="text-sm font-medium text-gray-950 dark:text-white">
            {label}
        </p>
        <p id={`${id}-text`} className="mt-1 text-sm text-gray-500 dark:text-gray-400">
            {description}
        </p>
    </div>
);
