import { Check, ChevronDown, ChevronRight, LayoutGrid, X } from 'lucide-react';
import { useState, type KeyboardEvent } from 'react';
import { cn } from 'cn';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Popover, PopoverTrigger } from '@/components/ui/popover';
import { useIsPhone } from '../../lib/screen';
import { useStrings } from '../../lib/strings';
import { Panel, PanelItem, PanelNote, PanelSearch, whenChanged } from '../Panel';
import { PathIcon } from '../PathIcon';
import { nameOf } from './names';
import type { ColumnMapping, Matcher, Target } from './types';

type Taken = { mapped: ColumnMapping | undefined; used: Set<string>; onPick: (target: string, entityLink: string | null) => void };
type Props = { column: string; mapped: ColumnMapping | undefined; targets: Target[]; used: Set<string>; onMap: (target: string | null, entityLink?: string | null) => void };

export function TargetPicker({ column, mapped, targets, used, onMap }: Props) {
    const t = useStrings();
    const isPhone = useIsPhone();
    const [isOpen, setIsOpen] = useState(false);
    const [link, setLink] = useState<string | null>(null);
    const chosen = mapped && targets.find((target) => target.key === (mapped.entityLink ?? mapped.target) && (target.matchers === null) === (mapped.entityLink === null));
    const matcher = chosen?.matchers?.find(({ key }) => key === mapped?.target);
    const opened = targets.find((target) => target.key === link && target.matchers);
    const isInside = isPhone && opened !== undefined;

    const close = () => {
        setIsOpen(false);
        setLink(null);
    };

    const pick: Taken['onPick'] = (target, entityLink) => {
        onMap(target, entityLink);
        close();
    };

    const back = isInside ? () => setLink(null) : undefined;

    return (
        <div className="relative w-52 max-md:w-full">
            <Popover open={isOpen} onOpenChange={whenChanged({ onOpen: () => setIsOpen(true), onClose: close, onBack: back })}>
                <PopoverTrigger
                    aria-haspopup="dialog"
                    aria-label={[t('mapping.select_for', { column }), chosen?.label, matcher?.label].filter(Boolean).join(', ')}
                    render={<Button variant="outline" className="h-8.5 w-full justify-start gap-1.5 bg-white pr-8 pl-2.5 font-normal max-sm:h-12 max-sm:pr-12 max-sm:text-base dark:border-gray-700 dark:bg-gray-900" />}
                >
                    {chosen ? <PathIcon d={chosen.icon} className="size-3.5 text-gray-500 dark:text-gray-400" /> : <LayoutGrid className="size-3.5 text-gray-400" />}
                    {chosen ? (
                        <span className="truncate text-gray-900 dark:text-white">
                            {chosen.label}
                            {matcher && (
                                <>
                                    <ChevronRight className="mx-1 inline size-3 text-gray-400 dark:text-gray-500" />
                                    <span className="text-gray-500 dark:text-gray-400">{matcher.label}</span>
                                </>
                            )}
                        </span>
                    ) : (
                        <span className="truncate text-gray-500 dark:text-gray-400">{t('mapping.select')}</span>
                    )}
                    {!chosen && <ChevronDown className={cn('absolute right-2.5 size-3.5 transition-transform duration-150', isOpen && 'rotate-180')} />}
                </PopoverTrigger>
                {isInside ? (
                    <Panel key="matchers" step={link ?? undefined} title={opened.label} label={t('mapping.match_options', { label: opened.label })} role="dialog" onClose={close} onBack={back}>
                        <Matchers link={opened} mapped={mapped} used={used} onPick={pick} />
                    </Panel>
                ) : (
                    <Panel key="targets" title={column} label={t('mapping.targets')} role="dialog" sideOffset={4} className="w-64 overflow-hidden max-sm:w-auto" onClose={close}>
                        <Targets targets={targets} mapped={mapped} used={used} link={link} isPhone={isPhone} onLink={setLink} onPick={pick} />
                    </Panel>
                )}
            </Popover>
            {mapped && (
                <Button variant="ghost" size="icon-xs" aria-label={t('mapping.clear')} title={t('mapping.clear')} className="absolute inset-y-0 right-2 my-auto size-5 text-gray-400 max-sm:right-0.5 max-sm:size-11" onClick={() => onMap(null)}>
                    <X className="size-3.5" />
                </Button>
            )}
        </div>
    );
}

type ListProps = Taken & { targets: Target[]; link: string | null; isPhone: boolean; onLink: (link: string | null) => void };

function Targets({ targets, mapped, used, link, isPhone, onLink, onPick }: ListProps) {
    const t = useStrings();
    const [find, setFind] = useState('');
    const matching = targets.filter((target) => target.label.toLowerCase().includes(find.trim().toLowerCase()));

    return (
        <>
            <PanelSearch label={t('mapping.search')} aria-label={t('mapping.search_targets')} value={find} onSearch={setFind} />
            <div role="listbox" aria-label={t('mapping.targets')} className="min-h-0 overflow-y-auto overscroll-contain">
                {matching.map((target) => {
                    const isMine = target.matchers ? mapped?.entityLink === target.key : mapped?.entityLink === null && mapped.target === target.key;
                    const isTaken = !isMine && (target.matchers ? target.matchers.every((matcher) => used.has(nameOf({ target: matcher.key, entityLink: target.key }))) : used.has(nameOf({ target: target.key, entityLink: null })));

                    const face = (
                        <>
                            <PathIcon d={target.icon} />
                            <span className="min-w-0 flex-1 truncate text-left">
                                {target.label}
                                {target.isRequired && ' *'}
                            </span>
                            {isTaken && <InUse />}
                            {isMine && <Check className="text-primary-600 dark:text-primary-400" />}
                            {target.matchers && !isTaken && <ChevronRight />}
                        </>
                    );

                    if (!target.matchers || isTaken) {
                        return (
                            <PanelItem key={target.key} role="option" aria-selected={isMine} disabled={isTaken} onMouseEnter={() => onLink(null)} onClick={() => onPick(target.key, null)}>
                                {face}
                            </PanelItem>
                        );
                    }

                    if (isPhone) {
                        return (
                            <PanelItem key={target.key} role="option" aria-selected={isMine} onClick={() => onLink(target.key)}>
                                {face}
                            </PanelItem>
                        );
                    }

                    return (
                        <Popover
                            key={target.key}
                            open={link === target.key}
                            onOpenChange={(isOpen, { reason }) => {
                                if (isOpen) {
                                    onLink(target.key);
                                } else if (reason !== 'trigger-press') {
                                    onLink(null);
                                }
                            }}
                        >
                            <PopoverTrigger
                                openOnHover
                                delay={0}
                                closeDelay={150}
                                aria-haspopup="menu"
                                render={<PanelItem role="option" aria-selected={isMine} className="aria-expanded:bg-muted" />}
                                onKeyDown={(event: KeyboardEvent) => {
                                    if (event.key === 'ArrowRight') {
                                        event.preventDefault();
                                        onLink(target.key);
                                    }
                                }}
                            >
                                {face}
                            </PopoverTrigger>
                            <Panel title={target.label} label={t('mapping.match_options', { label: target.label })} role="dialog" side="right" sideOffset={8} className="w-64" onClose={() => onLink(null)}>
                                <Matchers link={target} mapped={mapped} used={used} onPick={onPick} onLeave={() => onLink(null)} />
                            </Panel>
                        </Popover>
                    );
                })}
                {matching.length === 0 && <PanelNote>{t('mapping.none')}</PanelNote>}
            </div>
        </>
    );
}

function Matchers({ link, mapped, used, onPick, onLeave }: Taken & { link: Target; onLeave?: () => void }) {
    const t = useStrings();

    return (
        <div
            role="group"
            aria-label={t('mapping.match_options', { label: link.label })}
            onKeyDown={(event) => {
                if (event.key === 'ArrowLeft' && onLeave) {
                    event.preventDefault();
                    onLeave();
                }
            }}
        >
            <PanelNote className="py-1 text-xs font-medium tracking-wide uppercase">{t('mapping.match_by')}</PanelNote>
            {link.matchers?.map((matcher) => <MatcherItem key={matcher.key} matcher={matcher} isMine={mapped?.entityLink === link.key && mapped.target === matcher.key} isUsed={used.has(nameOf({ target: matcher.key, entityLink: link.key }))} onPick={() => onPick(matcher.key, link.key)} />)}
        </div>
    );
}

function MatcherItem({ matcher, isMine, isUsed, onPick }: { matcher: Matcher; isMine: boolean; isUsed: boolean; onPick: () => void }) {
    const t = useStrings();

    return (
        <PanelItem disabled={isUsed && !isMine} aria-pressed={isMine} className="h-auto! flex-col items-stretch gap-0.5 py-1.5 whitespace-normal max-sm:min-h-14 max-sm:gap-0.5" onClick={onPick}>
            <span className="flex items-center gap-1.5">
                {isMine && <Check className="size-3.5 text-primary-600 dark:text-primary-400" />}
                <span className="font-medium">{matcher.label}</span>
                {isUsed && !isMine && <InUse />}
                {matcher.isCreate && <Badge className="ml-auto h-4.5 rounded bg-amber-100 px-1.5 text-[0.625rem] text-amber-700 dark:bg-amber-900/50 dark:text-amber-400">{t('mapping.creates')}</Badge>}
            </span>
            <span className="text-left text-xs text-muted-foreground max-sm:text-sm">{matcher.description}</span>
        </PanelItem>
    );
}

function InUse() {
    const t = useStrings();

    return <span className="ml-auto text-xs text-muted-foreground italic">{t('mapping.in_use')}</span>;
}
