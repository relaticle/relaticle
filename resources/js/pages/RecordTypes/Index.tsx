import { Head, usePage } from '@inertiajs/react';
import { CreateMenu, type Creatable } from '../../components/frame/CreateMenu';
import { Favorites } from '../../components/frame/Favorites';
import { TopbarSlot } from '../../components/PageHeading';
import { LastOpened, PageColumn, PageList, PageRow, type RecordRow } from '../../components/PageRows';
import { PathIcon } from '../../components/PathIcon';
import { useFrame } from '../../lib/frame';
import { OwnStrings, useStrings } from '../../lib/strings';

type RecordTypesPage = {
    types: { label: string; icon: string; url: string; count: string | null }[];
    creatable: Creatable[];
    lastOpened: RecordRow[];
};

export default function Index() {
    const t = useStrings();
    const { types, creatable, lastOpened } = usePage<RecordTypesPage>().props;
    const frame = useFrame();
    const title = t('phone.records');

    return (
        <PageColumn>
            <Head title={title} />
            <TopbarSlot>
                <h1 className="min-w-0 truncate">{title}</h1>
                <div className="-mr-3 ml-auto flex shrink-0 items-center sm:hidden">
                    <CreateMenu items={creatable} />
                </div>
            </TopbarSlot>
            <PageList>
                {types.map(({ label, icon, url, count }) => (
                    <li key={url}>
                        <PageRow href={url} icon={<PathIcon d={icon} />} end={count} hasMore>
                            {label}
                        </PageRow>
                    </li>
                ))}
            </PageList>
            <div data-inline="">
                <OwnStrings value={frame.strings}>
                    <Favorites isRail={false} />
                </OwnStrings>
            </div>
            <LastOpened rows={lastOpened} />
        </PageColumn>
    );
}
