import { Plus } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { DropdownMenuItem } from '@/components/ui/dropdown-menu';
import { useStrings } from '../../lib/strings';
import { IconMenu } from '../IconMenu';
import { barButton } from '../PageHeading';
import { PathIcon } from '../PathIcon';

export type Creatable = { label: string; icon: string; url: string };

export function CreateMenu({ items }: { items: Creatable[] }) {
    const t = useStrings();

    if (items.length === 0) {
        return null;
    }

    return (
        <IconMenu
            label={t('phone.create')}
            align="end"
            trigger={
                <Button variant="ghost" className={barButton}>
                    <Plus />
                </Button>
            }
        >
            {items.map(({ label: entity, icon, url }) => (
                <DropdownMenuItem key={url} render={<a href={url} />}>
                    <PathIcon d={icon} />
                    {entity}
                </DropdownMenuItem>
            ))}
        </IconMenu>
    );
}
