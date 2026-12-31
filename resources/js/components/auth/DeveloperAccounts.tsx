import { cn } from 'cn';
import { csrfToken } from '../../lib/http';
import { ToneBadge, type Tone } from '../ToneBadge';

export type Developers = { text: string; url: string; redirect: string; rows: { email: string; title: string; label: string; tone: Tone; isTeammate: boolean }[] };

export const DeveloperAccounts = ({ developers: { text, url, redirect, rows } }: { developers: Developers }) => (
    <div className="mt-6">
        <p className="mb-2 text-center text-xs text-gray-500 dark:text-gray-400">{text}</p>
        <div className="divide-y divide-gray-200 rounded-lg border border-gray-200 dark:divide-white/10 dark:border-white/10">
            {rows.map(({ email, title, label, tone, isTeammate }) => (
                <div key={email} title={title} className={cn('relative flex items-center justify-between gap-3 px-3 py-2', isTeammate && 'ps-6')}>
                    <form method="POST" action={url}>
                        <input type="hidden" name="_token" value={csrfToken()} />
                        <input type="hidden" name="email" value={email} />
                        <input type="hidden" name="redirect_url" value={redirect} />
                        <button type="submit" className="cursor-pointer font-mono text-xs text-gray-600 after:absolute after:inset-0 hover:underline dark:text-gray-300">
                            {email}
                        </button>
                    </form>
                    <ToneBadge tone={tone}>{label}</ToneBadge>
                </div>
            ))}
        </div>
    </div>
);
