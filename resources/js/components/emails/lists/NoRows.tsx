import { Search } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { useStrings } from '../../../lib/strings';
import { Message } from '../../record/Message';
import type { EmailLists } from './useEmailLists';

type Props = { lists: EmailLists; icon: ReactNode; heading: string; text: string; children?: ReactNode };

// An empty list, or a search that found nothing in it.
export function NoRows({ lists: { shown, clearSearch }, icon, heading, text, children }: Props) {
    const t = useStrings();

    return shown.search ? (
        <Message className="border-b" icon={<Search className="size-5" />} heading={t('emails.list_empty.no_results', { search: shown.search })}>
            <Button variant="outline" className="max-sm:h-11" onClick={() => clearSearch()}>
                {t('emails.search.clear')}
            </Button>
        </Message>
    ) : (
        <Message className="border-b" icon={icon} heading={heading} text={text}>
            {children}
        </Message>
    );
}
