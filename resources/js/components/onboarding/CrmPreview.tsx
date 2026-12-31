import { cn } from 'cn';
import { ChevronDown, LoaderCircle, Mail, Search } from 'lucide-react';
import { useStrings } from '../../lib/strings';
import { PathIcon } from '../PathIcon';

export type Pictures = { workspaceAvatarUrl: string; userAvatarUrl: string; greeting: string };
export type Stage = { name: string; color: string };
export type Region = 'workspace' | 'user';

type Props = {
    pictures: Pictures;
    icons: { name: string; path: string }[];
    workspaceName: string;
    panel?: 'home' | 'people' | 'board';
    hasMembers?: boolean;
    stages?: Stage[];
    progress?: string | null;
    spotlight?: Region | null;
};

const WIDTHS: Record<string, string> = { dashboard: 'w-10', people: 'w-12', companies: 'w-16', opportunities: 'w-20', tasks: 'w-9', notes: 'w-11', emails: 'w-12' };
const ACTIVE = { home: 'dashboard', people: 'people', board: 'opportunities' };

const line = 'border-gray-950/5 dark:border-white/10';
const bar = 'h-1.5 rounded-full';
const faint = 'bg-gray-100 dark:bg-white/10';
const strong = 'bg-gray-200 dark:bg-white/15';
const paper = 'bg-white ring-1 ring-gray-950/10 dark:bg-gray-900 dark:ring-white/10';
const lens = 'relative z-10 scale-110 bg-white shadow-xl shadow-primary-950/10 ring-1 ring-primary-500/40 dark:bg-gray-800 dark:ring-primary-400/40';

// A small drawing of the app that follows the answers. `spotlight` lifts the part that a field changes.
export function CrmPreview({ pictures, icons, workspaceName, panel = 'home', hasMembers = false, stages = [], progress = null, spotlight = null }: Props) {
    const marked = (region: Region) => (spotlight === region ? lens : spotlight && 'opacity-40');
    const rest = spotlight && 'opacity-40';

    return (
        <div aria-hidden="true" className="pointer-events-none relative h-full overflow-hidden select-none">
            <div
                className={cn(
                    'absolute top-16 right-0 bottom-0 flex rounded-tl-2xl bg-white shadow-2xl ring-1 shadow-gray-950/10 ring-gray-950/5 transition-[inset] duration-500 ease-out dark:bg-gray-900 dark:shadow-black/40 dark:ring-white/10',
                    panel === 'board' ? 'left-6' : 'left-14',
                )}
            >
                <div className={cn('flex w-40 shrink-0 flex-col gap-y-3 border-r p-3', line)}>
                    <div className={cn('flex origin-left items-center gap-2 rounded-lg p-1.5 transition duration-300 ease-out', marked('workspace'), spotlight === 'workspace' ? 'w-max min-w-full pr-3' : 'min-w-0')}>
                        <img src={pictures.workspaceAvatarUrl} alt="" className="size-6 shrink-0 rounded-md object-cover" />
                        <span className={cn('text-sm font-semibold text-gray-950 dark:text-white', spotlight === 'workspace' ? 'whitespace-nowrap' : 'truncate')}>{workspaceName}</span>
                        <ChevronDown className="ml-auto size-4 shrink-0 text-gray-400" />
                    </div>
                    <div className={cn('flex flex-col gap-y-3 transition duration-300', rest)}>
                        <div className="flex items-center gap-2 rounded-md px-2 py-1.5 ring-1 ring-gray-950/5 dark:ring-white/10">
                            <Search className="size-3.5 shrink-0 text-gray-400" />
                            <span className={cn(bar, faint, 'w-14')} />
                            <span className={cn('ml-auto h-3.5 w-6 rounded', faint)} />
                        </div>
                        <div className="flex flex-col gap-0.5">
                            {icons.map(({ name, path }) => (
                                <div
                                    key={name}
                                    className={cn(
                                        'flex items-center gap-2.5 rounded-md px-2 py-1.5 transition-colors duration-300',
                                        name === ACTIVE[panel] ? 'bg-gray-100 text-primary-600 dark:bg-white/5 dark:text-primary-400' : 'text-gray-400 dark:text-gray-500',
                                    )}
                                >
                                    <PathIcon d={path} className="size-4 shrink-0" />
                                    <span className={cn(bar, 'bg-current opacity-25', WIDTHS[name])} />
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
                <div className="relative flex min-w-0 flex-1 flex-col overflow-hidden bg-gray-50/60 dark:bg-gray-950/40">
                    <div className={cn('flex h-12 shrink-0 items-center justify-end border-b px-4', line)}>
                        {hasMembers && (
                            <span className="mr-2 flex items-center -space-x-1.5">
                                {['opacity-100', 'opacity-80', 'opacity-60'].map((opacity) => (
                                    <span key={opacity} className={cn('size-6 rounded-full bg-gray-200 ring-2 ring-gray-50 dark:bg-white/15 dark:ring-gray-950', opacity)} />
                                ))}
                            </span>
                        )}
                        <img src={pictures.userAvatarUrl} alt="" className={cn('size-6 rounded-full object-cover transition duration-300 ease-out', marked('user'))} />
                    </div>
                    {panel === 'home' && (
                        <div className="flex flex-1 flex-col px-5 pt-10">
                            <p className={cn('self-center rounded-lg px-2 py-1 text-center text-base font-semibold tracking-tight text-gray-950 transition duration-300 ease-out dark:text-white', marked('user'))}>
                                {pictures.greeting}
                            </p>
                            <div className={cn('mt-4 transition duration-300', rest)}>
                                <div className={cn('rounded-xl p-3', paper)}>
                                    <span className={cn('block w-20', bar, faint)} />
                                    <span className={cn('mt-6 ml-auto block size-5 rounded-full', faint)} />
                                </div>
                                <span className={cn('mt-6 block w-10', bar, strong)} />
                                <div className="mt-3 flex flex-col gap-3">
                                    {['w-3/4', 'w-1/2', 'w-2/3'].map((width) => (
                                        <div key={width} className="flex items-center gap-2">
                                            <span className="size-3 shrink-0 rounded-full ring-1 ring-gray-300 dark:ring-gray-600" />
                                            <span className={cn(bar, faint, width)} />
                                        </div>
                                    ))}
                                </div>
                            </div>
                        </div>
                    )}
                    {panel === 'people' && <PeopleTable progress={progress} />}
                    {panel === 'board' && (
                        <div className="flex flex-1 gap-2 p-3">
                            {stages.map((stage, position) => (
                                <Column key={stage.name} {...stage} position={position} />
                            ))}
                        </div>
                    )}
                </div>
            </div>
            <div className="absolute inset-x-0 bottom-0 z-30 h-28 bg-linear-to-t from-gray-50 to-transparent dark:from-gray-950" />
        </div>
    );
}

const PEOPLE = [
    ['w-18', 'w-14'],
    ['w-14', 'w-12'],
    ['w-16', 'w-15'],
    ['w-12', 'w-10'],
    ['w-18', 'w-12'],
    ['w-14', 'w-14'],
    ['w-16', 'w-11'],
    ['w-13', 'w-12'],
];

function PeopleTable({ progress }: { progress: string | null }) {
    const t = useStrings();

    return (
        <div className="flex flex-1 flex-col px-3 pt-4">
            <div className="flex items-center justify-between px-0.5">
                <span className="text-sm font-semibold text-gray-950 dark:text-white">{t('preview.people')}</span>
                {progress ? (
                    <span className="flex items-center gap-1.5 text-pico font-medium text-primary-600 tabular-nums dark:text-primary-400">
                        <LoaderCircle className="size-3 motion-safe:animate-spin" />
                        {progress}
                    </span>
                ) : (
                    <span className={`flex items-center gap-1.5 rounded-full px-2 py-0.5 text-pico font-medium text-gray-500 dark:text-gray-400 ${paper}`}>
                        <Mail className="size-3" />
                        {t('preview.from_mailbox')}
                    </span>
                )}
            </div>
            <div className={cn('mt-3 overflow-hidden rounded-xl', paper)}>
                <div className="grid grid-cols-[1.3fr_1fr] gap-x-2 border-b border-gray-950/10 px-2.5 py-1.5 text-pico font-medium text-gray-500 dark:border-white/10 dark:text-gray-400">
                    <span>{t('preview.person')}</span>
                    <span>{t('preview.company')}</span>
                </div>
                {PEOPLE.map(([person, company], index) => (
                    <div key={index} className={cn('grid grid-cols-[1.3fr_1fr] items-center gap-x-2 px-2.5 py-2', index > 0 && 'border-t border-gray-950/10 dark:border-white/10')} style={{ opacity: Math.max(0.25, 1 - index * 0.11) }}>
                        <div className="flex items-center gap-1.5">
                            <span className={cn('size-4 shrink-0 rounded-full', strong)} />
                            <span className={cn(bar, strong, person)} />
                        </div>
                        <span className={cn(bar, faint, company)} />
                    </div>
                ))}
            </div>
        </div>
    );
}

// The columns come in one after the other.
const Column = ({ name, color, position }: Stage & { position: number }) => (
    <div
        className="w-29 shrink-0 self-start rounded-xl bg-gray-100/80 p-1.5 transition duration-500 ease-out motion-reduce:transition-none starting:translate-y-3 starting:opacity-0 dark:bg-white/5"
        style={{ transitionDelay: `${Math.min(position, 6) * 70}ms` }}
    >
        <div className="flex items-center gap-1.5 px-1.5 py-1">
            <span className="size-2 shrink-0 rounded-full" style={{ backgroundColor: color }} />
            <span className="truncate text-xs font-medium text-gray-700 dark:text-gray-200">{name}</span>
        </div>
        {Array.from({ length: Math.max(1, 3 - position) }, (_, card) => (
            <div key={card} className="mt-1.5 rounded-lg bg-white p-2.5 shadow-xs ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <span className={cn('block w-3/4', bar, strong)} />
                <span className="mt-2 block h-1.5 w-1/2 rounded-full bg-gray-100 dark:bg-white/5" />
            </div>
        ))}
    </div>
);
