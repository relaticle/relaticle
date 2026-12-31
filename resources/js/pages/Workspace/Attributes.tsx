import { router, usePage } from '@inertiajs/react';
import { cn } from 'cn';
import { Archive, ArchiveRestore, ArrowDown, ArrowUp, Check, ChevronDown, ChevronUp, Copy, EllipsisVertical, Layers, Lock, Plus, Search, Settings, SlidersHorizontal, SquarePen, SquarePlus, Tag, Trash, type LucideIcon } from 'lucide-react';
import { Suspense, useEffect, useEffectEvent, useState, type KeyboardEvent, type MouseEvent, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { InputGroup, InputGroupAddon, InputGroupInput } from '@/components/ui/input-group';
import type { AttributeFormData } from '../../components/attributes/types';
import { PathIcon } from '../../components/PathIcon';
import { Questions } from '../../components/Questions';
import { Message } from '../../components/record/Message';
import { card, flush } from '../../components/settings/Section';
import { WorkspacePage } from '../../components/settings/SettingsPage';
import { SheetBar } from '../../components/SheetBar';
import { writeAddress } from '../../lib/address';
import { ask } from '../../lib/ask';
import { copyText } from '../../lib/copy';
import { useDragOrder } from '../../lib/drag-order';
import { useFrame } from '../../lib/frame';
import { request } from '../../lib/http';
import { part } from '../../lib/part';
import { send } from '../../lib/send';
import { useStrings } from '../../lib/strings';
import { tellFailure, tellProblem } from '../../lib/toast';

const AttributeForm = part(() => import('../../components/attributes/AttributeForm'));

type RecordType = { value: string; label: string; icon: string; count: number };

type Attribute = {
    id: string;
    code: string;
    name: string;
    type: string | null;
    icon: string | null;
    isActive: boolean;
    isUnique: boolean;
    // Made by the app, so it cannot go.
    isSystem: boolean;
    // Not to be changed either.
    isLocked: boolean;
    badges: string[];
};

type Props = { current: string; recordTypes: RecordType[]; attributes: Attribute[]; opened: string | null };

type Opened = { form: AttributeFormData; url: string };

const rule = 'border-gray-200 dark:border-white/10';
const columns = 'grid grid-cols-[2rem_minmax(0,1fr)_minmax(0,8rem)_2.5rem] xl:grid-cols-[2.5rem_minmax(10rem,1fr)_minmax(7.5rem,10rem)_minmax(6rem,9rem)_minmax(7.5rem,12rem)_3rem]';

export default function Attributes() {
    const t = useStrings();
    const { url } = useFrame();
    const { current, opened: asked } = usePage<Props>().props;
    const [search, setSearch] = useState('');
    const [opened, setOpened] = useState<Opened | null>(null);
    const [isOpening, setIsOpening] = useState(false);
    const base = `${url}/workspace/attributes`;

    const open = async (from: string, to: string) => {
        setIsOpening(true);

        try {
            setOpened({ form: await request<AttributeFormData>(`${base}/${from}`), url: `${base}/${to}` });
        } catch {
            tellFailure();
        }

        setIsOpening(false);
    };

    const edit = (id: string) => open(`${id}/edit`, id);
    const add = (
        <Button disabled={isOpening} focusableWhenDisabled className="max-sm:h-11 max-sm:text-base" onClick={() => void open(`${current}/new`, current)}>
            <Plus />
            {t('add')}
        </Button>
    );

    // A reload shows the list again.
    const editAsked = useEffectEvent((id: string) => edit(id).then(() => writeAddress({ action: null, actionComponent: null, 'actionArguments[fieldId]': null })));

    // The menu of a table column leads here with the attribute to edit.
    useEffect(() => {
        if (asked) {
            void editAsked(asked);
        }
    }, [asked]);

    return (
        <WorkspacePage title={t('title')}>
            <div className="flex flex-col gap-6 md:flex-row">
                <RecordTypes isSearching={search !== ''} onOpen={() => setSearch('')} />
                <div className="flex min-w-0 flex-1 flex-col gap-4">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <InputGroup className="h-9 bg-background max-sm:h-11 sm:max-w-sm">
                            <InputGroupAddon>
                                <Search />
                            </InputGroupAddon>
                            <InputGroupInput type="search" autoComplete="off" value={search} placeholder={t('search.placeholder')} aria-label={t('search.label')} className="max-sm:text-base" onChange={(event) => setSearch(event.target.value)} />
                        </InputGroup>
                        {add}
                    </div>
                    <AttributeList key={current} base={base} search={search} add={add} onEdit={(id) => void edit(id)} />
                </div>
            </div>
            {opened && (
                <Suspense>
                    <AttributeForm {...opened} onClose={() => setOpened(null)} />
                </Suspense>
            )}
            <Questions />
        </WorkspacePage>
    );
}

// The record types beside the list, and on a narrow screen in a menu above it.
function RecordTypes({ isSearching, onOpen }: { isSearching: boolean; onOpen: () => void }) {
    const t = useStrings();
    const { current, recordTypes } = usePage<Props>().props;
    const [isOpen, setIsOpen] = useState(false);
    const label = t('common.record_types');
    const urlOf = (type: string) => `?currentEntityType=${type}`;

    const show = (type: string) => (event: MouseEvent) => {
        if (event.metaKey || event.ctrlKey || event.shiftKey) {
            return;
        }

        event.preventDefault();
        onOpen();
        router.get(window.location.pathname, { currentEntityType: type }, { only: ['current', 'attributes', 'opened'], preserveState: true, preserveScroll: true });
    };

    return (
        <>
            <DropdownMenu open={isOpen} onOpenChange={setIsOpen}>
                <DropdownMenuTrigger render={<Button variant="outline" />} className="h-9 w-full justify-between px-3 max-sm:h-11 max-sm:text-base md:hidden pointer-coarse:h-11">
                    {recordTypes.find(({ value }) => value === current)?.label}
                    <ChevronDown />
                </DropdownMenuTrigger>
                <DropdownMenuContent className="w-xs" aria-label={label} heading={<SheetBar title={label} onClose={() => setIsOpen(false)} />}>
                    {recordTypes.map(({ value, label: type, icon }) => (
                        <DropdownMenuItem key={value} render={<a href={urlOf(value)} aria-current={value === current ? 'true' : undefined} />} onClick={show(value)}>
                            <PathIcon d={icon} />
                            {type}
                            {value === current && <Check className="ml-auto text-primary-600! dark:text-primary-400!" />}
                        </DropdownMenuItem>
                    ))}
                </DropdownMenuContent>
            </DropdownMenu>
            <nav aria-label={label} className="hidden min-w-48 shrink-0 flex-col gap-1 self-start rounded-xl bg-white p-2 shadow-sm ring-1 ring-gray-950/5 md:flex dark:bg-gray-900 dark:ring-white/10">
                {recordTypes.map(({ value, label: type, icon, count }) => (
                    <a
                        key={value}
                        href={urlOf(value)}
                        aria-current={value === current ? 'true' : undefined}
                        className="group/type flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-medium whitespace-nowrap text-gray-500 outline-none transition duration-75 hover:bg-gray-50 hover:text-gray-700 focus-visible:bg-gray-50 focus-visible:text-gray-700 aria-[current]:bg-gray-50 aria-[current]:text-primary-700 max-lg:pointer-coarse:min-h-11 dark:text-gray-400 dark:hover:bg-white/5 dark:hover:text-gray-200 dark:focus-visible:bg-white/5 dark:aria-[current]:bg-white/5 dark:aria-[current]:text-primary-400"
                        onClick={show(value)}
                    >
                        <PathIcon d={icon} className="size-5 shrink-0 text-gray-400 group-aria-[current]/type:text-primary-700 dark:text-gray-500 dark:group-aria-[current]/type:text-primary-400" />
                        {type}
                        {!isSearching && (
                            <span className="-my-1 ml-auto min-w-6 rounded-md bg-primary-50 px-1.5 py-1 text-center text-xs leading-4 text-primary-600 ring-1 ring-primary-600/10 ring-inset dark:bg-primary-400/10 dark:text-primary-400 dark:ring-primary-400/30">
                                {count}
                            </span>
                        )}
                    </a>
                ))}
            </nav>
        </>
    );
}

type ListProps = { base: string; search: string; add: ReactNode; onEdit: (id: string) => void };

function AttributeList({ base, search, add, onEdit }: ListProps) {
    const t = useStrings();
    const { current, attributes } = usePage<Props>().props;
    // The order a member just made, until the server answers with it.
    const [moved, setMoved] = useState<string[] | null>(null);
    const [isOpen, setIsOpen] = useState(false);
    const isSearching = search.trim() !== '';
    const found = attributes.filter(({ name }) => name.toLocaleLowerCase().includes(search.trim().toLocaleLowerCase()));
    const active = found.filter(({ isActive }) => isActive);
    const inactive = found.filter(({ isActive }) => !isActive);
    const byId = new Map(active.map((attribute) => [attribute.id, attribute]));

    useEffect(() => setIsOpen(isSearching), [isSearching]);

    const reorder = (ids: string[]) => {
        setMoved(ids);
        send('put', `${base}/${current}/order`, { ids })
            .catch(tellProblem)
            .finally(() => setMoved((current) => (current === ids ? null : current)));
    };

    const { order, start } = useDragOrder(moved ?? active.map(({ id }) => id), reorder);

    const move = (id: string, step: number) => {
        const from = order.indexOf(id);
        const next = order.filter((other) => other !== id);

        if (order[from + step] !== undefined) {
            next.splice(from + step, 0, id);
            reorder(next);
        }
    };

    if (found.length === 0) {
        return (
            <section className={cn(flush, card)}>
                {isSearching ? (
                    <Message icon={<Search className="size-5" />} heading={t('empty.found.heading')} text={t('empty.found.description')} />
                ) : (
                    <Message icon={<SquarePlus className="size-5" />} heading={t('empty.none.heading')} text={t('empty.none.description')}>
                        {add}
                    </Message>
                )}
            </section>
        );
    }

    return (
        <section className={cn(flush, card)}>
            <h2 className="sr-only">{t('title')}</h2>
            <div aria-hidden="true" className={cn('border-b max-sm:hidden', columns, rule)}>
                <Heading className="col-start-2" Icon={Tag} label={t('name')} />
                <Heading Icon={Layers} label={t('type')} />
                <Heading className="max-xl:hidden" Icon={Lock} label={t('common.constraints')} />
                <Heading className="max-xl:hidden" Icon={SlidersHorizontal} label={t('common.properties')} />
            </div>
            <ul aria-label={t('title')}>
                {order.flatMap((id, at) => {
                    const attribute = byId.get(id);
                    const canMove = (step: number) => !isSearching && order[at + step] !== undefined;

                    return attribute
                        ? [
                              <AttributeRow
                                  key={id}
                                  attribute={attribute}
                                  handle={<Handle name={attribute.name} onPointerDown={start(id)} onMove={(step) => move(id, step)} />}
                                  menu={<RowMenu attribute={attribute} base={base} onEdit={onEdit} onMoveUp={canMove(-1) ? () => move(id, -1) : undefined} onMoveDown={canMove(1) ? () => move(id, 1) : undefined} />}
                              />,
                          ]
                        : [];
                })}
            </ul>
            {inactive.length > 0 && (
                <Collapsible open={isOpen} onOpenChange={setIsOpen} className={cn(active.length > 0 && 'border-t max-sm:border-t-0', rule)}>
                    <CollapsibleTrigger className="group/inactive grid w-full grid-cols-[2rem_1fr] items-center text-left text-sm font-medium text-gray-500 outline-none transition duration-75 hover:bg-gray-50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset max-sm:grid-cols-[2.75rem_1fr] max-sm:px-1.5 xl:grid-cols-[2.5rem_1fr] dark:text-gray-400 dark:hover:bg-white/5">
                        <ChevronUp aria-hidden="true" className="mx-auto size-4 rotate-180 text-gray-400 transition-transform duration-200 group-data-panel-open/inactive:rotate-0" />
                        <span className="px-3 py-3 max-sm:px-0">
                            {t('common.inactive')} <span className="text-gray-400 dark:text-gray-500">({inactive.length})</span>
                        </span>
                    </CollapsibleTrigger>
                    <CollapsibleContent className="h-(--collapsible-panel-height) overflow-hidden transition-[height] duration-200 data-ending-style:h-0 data-starting-style:h-0">
                        <ul aria-label={t('common.inactive')}>
                            {inactive.map((attribute) => (
                                <AttributeRow key={attribute.id} attribute={attribute} menu={<RowMenu attribute={attribute} base={base} onEdit={onEdit} />} />
                            ))}
                        </ul>
                    </CollapsibleContent>
                </Collapsible>
            )}
        </section>
    );
}

const Heading = ({ Icon, label, className }: { Icon: LucideIcon; label: string; className?: string }) => (
    <span className={cn('flex min-w-0 items-center gap-2 px-3 py-2 text-sm font-medium text-gray-700 dark:text-gray-200', className)}>
        <Icon className="size-4 shrink-0 text-gray-400" />
        <span className="truncate">{label}</span>
    </span>
);

function Handle({ name, onPointerDown, onMove }: { name: string; onPointerDown: ReturnType<ReturnType<typeof useDragOrder>['start']>; onMove: (step: number) => void }) {
    const t = useStrings();

    const moveByKey = (event: KeyboardEvent) => {
        if (event.key === 'ArrowUp' || event.key === 'ArrowDown') {
            event.preventDefault();
            onMove(event.key === 'ArrowUp' ? -1 : 1);
        }
    };

    return (
        <button
            type="button"
            aria-label={t('actions.reorder', { name })}
            aria-keyshortcuts="ArrowUp ArrowDown"
            className="mx-auto flex size-8 cursor-grab touch-none items-center justify-center rounded-md text-gray-400 outline-none transition-colors hover:text-gray-600 focus-visible:ring-2 focus-visible:ring-ring active:cursor-grabbing max-lg:pointer-coarse:size-11 max-sm:size-11 dark:hover:text-gray-300"
            onPointerDown={onPointerDown}
            onKeyDown={moveByKey}
        >
            <svg className="size-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                {[5, 10, 15].flatMap((y) => [7, 13].map((x) => <circle key={`${x}-${y}`} cx={x} cy={y} r="1.5" />))}
            </svg>
        </button>
    );
}

const tag = 'inline-flex shrink-0 items-center gap-1 rounded-md px-2 py-1 text-xs font-medium whitespace-nowrap';

function AttributeRow({ attribute: { id, name, type, icon, isActive, isUnique, isSystem, badges }, handle, menu }: { attribute: Attribute; handle?: ReactNode; menu: ReactNode }) {
    const t = useStrings();
    const faded = !isActive && 'opacity-60';

    const tags = (
        <>
            {isSystem && (
                <span className={cn(tag, 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-400')}>
                    <Settings aria-hidden="true" className="size-3 max-xl:hidden" />
                    {t('common.system')}
                </span>
            )}
            {badges.map((badge) => (
                <span key={badge} data-attribute-badge className={cn(tag, 'bg-(--enriched) text-primary-700 dark:text-primary-300')}>
                    {badge}
                </span>
            ))}
        </>
    );

    return (
        <li
            data-row={id}
            data-drag-key={handle ? id : undefined}
            className={cn(
                'min-h-12.5 items-center bg-white transition-colors duration-75 not-last:border-b hover:bg-gray-50 max-sm:min-h-16 max-sm:grid-cols-[2.75rem_minmax(0,1fr)_2.75rem] max-sm:px-1.5 max-sm:py-2 dark:bg-gray-900 dark:hover:bg-gray-800/60',
                columns,
                rule,
            )}
        >
            <div className="max-sm:row-span-2">{handle}</div>
            <div className={cn('flex min-w-0 items-center gap-x-2 gap-y-1 px-3 text-sm max-xl:flex-wrap max-sm:px-0 max-sm:text-base/6 sm:py-3', faded)}>
                <span className="flex min-w-0 items-center gap-2">
                    {icon && <PathIcon d={icon} className="size-4 shrink-0 text-gray-400" />}
                    <span className="truncate">{name}</span>
                </span>
                <span className="contents xl:hidden">{tags}</span>
            </div>
            <div className={cn('truncate px-3 text-sm text-gray-600 max-xl:whitespace-normal max-sm:col-start-2 max-sm:px-0 sm:py-3 dark:text-gray-400', faded)}>
                {type}
                {isUnique && <span className="xl:hidden"> · {t('common.unique')}</span>}
            </div>
            <div className={cn('truncate px-3 text-sm text-gray-600 max-xl:hidden dark:text-gray-400', faded)}>{isUnique && t('common.unique')}</div>
            <div className={cn('flex flex-wrap items-center gap-1.5 px-3 max-xl:hidden', faded)}>{tags}</div>
            <div className="flex justify-center max-sm:col-start-3 max-sm:row-span-2 max-sm:row-start-1">{menu}</div>
        </li>
    );
}

type MenuProps = { attribute: Attribute; base: string; onEdit: (id: string) => void; onMoveUp?: () => void; onMoveDown?: () => void };

function RowMenu({ attribute: { id, code, name, isActive, isSystem, isLocked }, base, onEdit, onMoveUp, onMoveDown }: MenuProps) {
    const t = useStrings();
    const [isOpen, setIsOpen] = useState(false);
    const activation = (method: 'post' | 'delete') => () => void send(method, `${base}/${id}/activation`).catch(tellProblem);

    const remove = async () => {
        try {
            const { warning } = await request<{ warning: string }>(`${base}/${id}/holders`);

            ask({ title: t('actions.delete_modal_heading', { name }), body: warning, submit: t('actions.delete_submit'), tone: 'danger', run: () => send('delete', `${base}/${id}`) });
        } catch {
            tellFailure();
        }
    };

    const items = [
        { can: !isLocked, Icon: SquarePen, label: t('ui.edit'), run: () => onEdit(id) },
        { can: isLocked, Icon: Copy, label: t('actions.copy_id'), run: () => copyText(id, t('copied')) },
        { can: isLocked, Icon: Copy, label: t('actions.copy_code'), run: () => copyText(code, t('copied')) },
        { can: isActive && !isSystem && !isLocked, Icon: Archive, label: t('actions.deactivate'), run: activation('delete') },
        { can: onMoveUp !== undefined, Icon: ArrowUp, label: t('actions.move_up'), className: 'lg:hidden', run: onMoveUp },
        { can: onMoveDown !== undefined, Icon: ArrowDown, label: t('actions.move_down'), className: 'lg:hidden', run: onMoveDown },
        { can: !isActive, Icon: ArchiveRestore, label: t('actions.activate'), run: activation('post') },
        { can: !isActive && !isSystem && !isLocked, Icon: Trash, label: t('ui.delete'), isDanger: true, run: () => void remove() },
    ];

    return (
        <DropdownMenu open={isOpen} onOpenChange={setIsOpen}>
            <DropdownMenuTrigger render={<Button variant="ghost" size="icon-lg" aria-label={`${t('ui.actions')} ${name}`} title={t('ui.actions')} className="text-muted-foreground max-lg:pointer-coarse:size-11 max-sm:size-11" />}>
                <EllipsisVertical />
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" aria-label={t('ui.actions')} heading={<SheetBar title={name} onClose={() => setIsOpen(false)} />}>
                {items
                    .filter(({ can }) => can)
                    .map(({ Icon, label, isDanger, className, run }) => (
                        <DropdownMenuItem key={label} variant={isDanger ? 'destructive' : 'default'} className={className} onClick={run}>
                            <Icon />
                            {label}
                        </DropdownMenuItem>
                    ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
