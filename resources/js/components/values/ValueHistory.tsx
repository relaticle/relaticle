import { CircleUser, Sparkles, Zap } from 'lucide-react';
import { Popover, PopoverContent, PopoverTitle } from '@/components/ui/popover';
import { useRelated } from '../../lib/related';
import { useStrings } from '../../lib/strings';
import { LoadFailed } from '../record/Message';

type Change = { source: string; actor: string; avatar: string | null; at: string; value: string | null };
type Props = { url: string; anchor: HTMLElement; onClose: (returnsFocus: boolean) => void };

const icons: Record<string, typeof Zap> = { enrichment: Zap, ai_inferred: Sparkles };

export function ValueHistory({ url, anchor, onClose }: Props) {
    const t = useStrings();
    const { answer: changes, status, read } = useRelated<Change[]>(url);

    return (
        <Popover open onOpenChange={(_isOpen, { reason }) => onClose(reason === 'escape-key')}>
            <PopoverContent anchor={anchor} side="inline-end" align="start" sideOffset={8} data-value-menu-root="" className="max-h-96 w-80 gap-0 rounded-menu p-0">
                <PopoverTitle className="px-3 pt-3 pb-2">{t('history.title')}</PopoverTitle>
                <div className="min-h-0 overflow-y-auto px-3 pb-3">
                    {!changes && status === 'loading' && <p className="text-muted-foreground">{t('history.loading')}</p>}
                    {!changes && status === 'failed' && <LoadFailed className="px-0 py-3" onRetry={read} />}
                    {changes?.length === 0 && <p className="text-muted-foreground">{t('history.empty')}</p>}
                    <ol>
                        {changes?.map((change, index) => (
                            <li key={index} className="group/change relative ps-5 pb-3 last:pb-0">
                                <span className="absolute start-[5px] top-3 bottom-0 w-px bg-border group-last/change:hidden" aria-hidden="true" />
                                <span className="absolute start-0.5 top-1.5 size-2 rounded-full border border-gray-300 bg-popover dark:border-white/20" aria-hidden="true" />
                                <p className="flex min-w-0 items-center gap-1.5 text-xs text-muted-foreground">
                                    <Actor change={change} />
                                    <span className="truncate font-medium text-foreground">{change.actor}</span>
                                    <span aria-hidden="true">·</span>
                                    <span className="shrink-0 tabular-nums">{change.at}</span>
                                </p>
                                <p className="mt-0.5 line-clamp-3 wrap-anywhere">
                                    <span className="text-muted-foreground">{t(change.value === null ? 'history.cleared' : 'history.updated')}</span> {change.value}
                                </p>
                            </li>
                        ))}
                    </ol>
                </div>
            </PopoverContent>
        </Popover>
    );
}

function Actor({ change: { source, avatar } }: { change: Change }) {
    if (!icons[source] && avatar) {
        return <img src={avatar} alt="" className="size-4 shrink-0 rounded-full object-cover" />;
    }

    const Icon = icons[source] ?? CircleUser;

    return <Icon className="size-4 shrink-0" />;
}
