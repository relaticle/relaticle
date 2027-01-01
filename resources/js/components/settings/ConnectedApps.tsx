import { usePage } from '@inertiajs/react';
import { Ban } from 'lucide-react';
import { ask } from '../../lib/ask';
import { useFrame } from '../../lib/frame';
import { useStrings } from '../../lib/strings';
import { send } from '../../lib/send';
import { ToneBadge } from '../ToneBadge';
import { Moment, type MomentText } from './Moment';
import { RowButton } from './RowButton';
import { SettingsTable } from './SettingsTable';

type App = { id: string; name: string; workspace: string | null; tokens: number; created: MomentText | null };

const words = 'connectors';

export function ConnectedApps() {
    const t = useStrings();
    const { url } = useFrame();
    const { apps } = usePage<{ apps: App[] }>().props;
    const home = ({ workspace }: App) => workspace ?? t('table.placeholders.no_workspace');

    const revoke = ({ id }: App) =>
        ask({
            title: t(`${words}.modals.revoke.title`),
            body: t(`${words}.modals.revoke.description`),
            submit: t(`${words}.actions.revoke`),
            tone: 'danger',
            run: () => send('delete', `${url}/account/apps/${id}`),
        });

    return (
        <SettingsTable
            heading={t(`${words}.title`)}
            description={t(`${words}.description`)}
            columns={[
                { label: t(`${words}.columns.name`), draw: ({ name }) => name },
                { label: t(`${words}.columns.workspace`), draw: home },
                { label: t(`${words}.columns.active_tokens`), draw: ({ tokens }) => <ToneBadge tone="primary">{tokens}</ToneBadge> },
                { label: t('table.columns.created_at'), draw: ({ created }) => created && <Moment {...created} /> },
            ]}
            rows={apps}
            empty={{ heading: t(`${words}.empty_state.heading`), text: t(`${words}.empty_state.description`) }}
            lines={(app) => [`${home(app)} · ${t(`${words}.columns.active_tokens`)} ${app.tokens}`]}
            actions={(app) => (
                <RowButton label={t(`${words}.actions.revoke`)} row={app.name} onClick={() => revoke(app)}>
                    <Ban className="text-danger-600 dark:text-danger-400" />
                </RowButton>
            )}
        />
    );
}
