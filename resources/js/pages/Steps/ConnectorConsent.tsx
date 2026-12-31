import { Head } from '@inertiajs/react';
import { cn } from 'cn';
import { Check, X } from 'lucide-react';
import { Fragment, useState, type FormEvent } from 'react';
import { Logo } from '../../components/standalone/Logo';
import { PostForm } from '../../components/standalone/PostForm';
import { WideButton } from '../../components/standalone/WideButton';
import { useLeaving } from '../../lib/leaving';
import { useStrings } from '../../lib/strings';

type Workspace = { id: string; name: string; note: string | null; isPaused: boolean; abilities: string[] };

type Props = {
    client: string;
    workspaces: Workspace[];
    choosesWorkspace: boolean;
    selected: string | null;
    permissions: { name: string; lines: { label: string; abilities: string[] }[] }[];
    proof: Record<string, string>;
    urls: { approve: string; deny: string };
    email: string;
    redirectHost: string | null;
};

// An app such as Cursor takes over without a new page, and then the window it opened has nothing left to show.
const CLOSES_AFTER = { approval: 5000, denial: 1000 };

// The workspaces stand outside the form they belong to.
const APPROVAL = 'approval';

const headingLook = 'text-sm font-semibold text-gray-900 dark:text-white';
const smallPrint = 'text-xs leading-relaxed text-gray-500 dark:text-gray-400';

export default function ConnectorConsent({ client, workspaces, choosesWorkspace, selected: preselected, permissions, proof, urls, email, redirectHost }: Props) {
    const t = useStrings();
    const [selected, setSelected] = useState(preselected);
    const [isAuthorizing, setIsAuthorizing] = useState(false);
    const { isLeaving, leave } = useLeaving();
    const held = workspaces.find(({ id }) => id === selected)?.abilities ?? [];
    const granted = permissions.map(({ name, lines }) => ({ name, lines: lines.filter(({ abilities }) => abilities.some((ability) => held.includes(ability))) })).filter(({ lines }) => lines.length > 0);

    const send = (event: FormEvent, isApproval: boolean) => {
        if (leave(event)) {
            setIsAuthorizing(isApproval);
            window.setTimeout(() => window.close(), isApproval ? CLOSES_AFTER.approval : CLOSES_AFTER.denial);
        }
    };

    return (
        <>
            <Head title={t('title', { client })} />
            <main className="mx-auto flex w-full max-w-120 flex-1 flex-col justify-center p-4 max-sm:justify-start sm:max-w-124 sm:p-6">
                <div className="rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-gray-800 dark:bg-gray-900">
                    <div className="flex flex-col items-center gap-4 px-6 pt-8 pb-6 text-center">
                        <Logo className="h-8 text-gray-900 dark:text-white" />
                        <div className="w-full space-y-1.5 wrap-break-word">
                            <h1 className="text-xl font-semibold tracking-tight text-gray-900 dark:text-white">{t('title', { client })}</h1>
                            <p className="text-sm text-gray-500 dark:text-gray-400">{choosesWorkspace ? t('intro.choose', { client }) : t('intro.one', { client, workspace: workspaces[0]?.name ?? '' })}</p>
                        </div>
                    </div>
                    <div className="space-y-5 border-t border-gray-200 px-6 py-5 dark:border-gray-800">
                        {choosesWorkspace && (
                            <div>
                                <h2 className={headingLook}>{t('workspace.heading')}</h2>
                                <div role="radiogroup" aria-label={t('workspace.aria_label')} className="mt-2 space-y-1.5">
                                    {workspaces.map((workspace) => (
                                        <WorkspaceRow key={workspace.id} workspace={workspace} isSelected={workspace.id === selected} onSelect={setSelected} />
                                    ))}
                                </div>
                                <p className={cn(smallPrint, 'mt-2')}>{t('workspace.description')}</p>
                                {workspaces.every(({ isPaused }) => isPaused) && (
                                    <p className="mt-3 rounded-lg border border-danger-200 bg-danger-50 px-3 py-2 text-xs leading-relaxed text-danger-700 dark:border-danger-900/50 dark:bg-danger-950/40 dark:text-danger-300">{t('workspace.all_paused')}</p>
                                )}
                            </div>
                        )}
                        {selected && (
                            <div>
                                <h2 id="permissions" className={headingLook}>
                                    {t('permissions.heading', { client })}
                                </h2>
                                <div aria-live="polite" className="mt-2 text-sm text-gray-700 dark:text-gray-300">
                                    {granted.length > 0 ? (
                                        <ul aria-labelledby="permissions" className="space-y-1.5">
                                            {granted.map(({ name, lines }) => (
                                                <Fragment key={name}>
                                                    <li className="pt-2 font-medium text-gray-900 lg:hidden dark:text-white">{name}</li>
                                                    {lines.map(({ label }) => (
                                                        <li key={label} className="flex items-start gap-2.5">
                                                            <Check className="mt-0.5 size-4 shrink-0 text-gray-400 dark:text-gray-500" />
                                                            <span className="min-w-0">{label}</span>
                                                        </li>
                                                    ))}
                                                </Fragment>
                                            ))}
                                        </ul>
                                    ) : (
                                        <p>{t('permissions.none', { client })}</p>
                                    )}
                                </div>
                                <p className={cn(smallPrint, 'mt-3')}>{t('permissions.excluded')}</p>
                            </div>
                        )}
                    </div>
                    <div className="flex items-center gap-3 border-t border-gray-200 px-6 py-4 max-sm:sticky max-sm:bottom-0 max-sm:rounded-b-2xl max-sm:bg-white max-sm:px-4 max-sm:pb-[max(1rem,env(safe-area-inset-bottom))] dark:border-gray-800 max-sm:dark:bg-gray-900">
                        <PostForm url={urls.deny} isDelete fields={proof} className="flex-1" onSubmit={(event) => send(event, false)}>
                            <WideButton type="submit" variant="outline" disabled={isLeaving} focusableWhenDisabled className="h-10">
                                <X className="text-current" />
                                {t('actions.cancel')}
                            </WideButton>
                        </PostForm>
                        <PostForm id={APPROVAL} url={urls.approve} fields={choosesWorkspace || selected === null ? proof : { ...proof, workspace_id: selected }} className="flex-1" onSubmit={(event) => send(event, true)}>
                            <WideButton type="submit" busy={isAuthorizing} disabled={isLeaving || granted.length === 0} className="h-10">
                                {t(isAuthorizing ? 'actions.authorizing' : 'actions.authorize')}
                            </WideButton>
                        </PostForm>
                    </div>
                </div>
                <p className={cn(smallPrint, 'mt-4 text-center')}>
                    <span className="break-all">{t('signed_in_as', { email })}</span> {t('revoke_hint')} {redirectHost && t('redirect', { host: redirectHost })}
                </p>
            </main>
        </>
    );
}

function WorkspaceRow({ workspace: { id, name, note, isPaused }, isSelected, onSelect }: { workspace: Workspace; isSelected: boolean; onSelect: (id: string) => void }) {
    return (
        <label
            className={cn(
                'flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border border-gray-200 px-3 py-2 transition-colors max-sm:min-h-12 tablet:min-h-11 dark:border-gray-800',
                isPaused
                    ? 'cursor-not-allowed bg-gray-50 dark:bg-gray-800/30'
                    : 'cursor-pointer bg-white hover:border-gray-300 hover:bg-gray-50 has-checked:border-primary has-checked:bg-primary-50 dark:bg-gray-900 dark:hover:border-gray-700 dark:hover:bg-gray-800/50 dark:has-checked:border-primary-400 dark:has-checked:bg-primary-950/50',
            )}
        >
            <input type="radio" form={APPROVAL} name="workspace_id" value={id} autoComplete="off" checked={isSelected} disabled={isPaused} className="size-4 shrink-0 accent-primary" onChange={() => onSelect(id)} />
            <span className={cn('min-w-0 flex-1 text-sm font-medium wrap-break-word', isPaused ? 'text-gray-500 dark:text-gray-400' : 'text-gray-900 dark:text-white')}>{name}</span>
            {note && <span className={cn('w-full pl-7 text-xs sm:w-auto sm:pl-0 sm:text-right', isPaused ? 'font-medium text-danger-600 dark:text-danger-400' : 'text-gray-600 dark:text-gray-400')}>{note}</span>}
        </label>
    );
}
