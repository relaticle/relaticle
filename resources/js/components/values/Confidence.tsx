import { PopoverTitle } from '@/components/ui/popover';
import { useStrings } from '../../lib/strings';
import type { Marks } from '../../lib/values';

const dots: Record<string, string> = { high: 'bg-success-500', medium: 'bg-warning-400', low: 'bg-danger-500' };

const host = (url: string) => (URL.canParse(url) ? new URL(url).host : url);

function citationsOf(marks: Marks): string[] {
    try {
        return (JSON.parse(marks['data-confidence-citations'] ?? '[]') as string[]).filter((url) => /^https?:\/\//i.test(url));
    } catch {
        return [];
    }
}

export const marksOf = (value: Element | null): Marks => Object.fromEntries([...(value?.attributes ?? [])].map(({ name, value }) => [name, value]));

export const ConfidenceDot = ({ marks }: { marks: Marks }) => <span className={`size-2 shrink-0 rounded-full ${dots[marks['data-confidence'] ?? ''] ?? ''}`} />;

export function Confidence({ marks, isTitled = false }: { marks: Marks; isTitled?: boolean }) {
    const t = useStrings();
    const level = marks['data-confidence'] ?? '';
    const reasoning = marks['data-confidence-reasoning'];
    const citations = citationsOf(marks);
    const title = t('confidence.title');

    return (
        <div data-slot="confidence">
            <div className="flex items-center gap-2 font-medium">
                <ConfidenceDot marks={marks} />
                {isTitled ? <PopoverTitle>{title}</PopoverTitle> : title}
                <span className="font-normal text-muted-foreground">{t(`confidence.${level}`)}</span>
            </div>
            {reasoning && <p className="mt-1.5 text-muted-foreground">{reasoning}</p>}
            {citations.length > 0 && (
                <ul className="mt-2 flex flex-col gap-1 border-t pt-2">
                    {citations.map((url) => (
                        <li key={url} className="min-w-0">
                            <a href={url} target="_blank" rel="noreferrer noopener" className="block truncate text-primary-600 hover:underline dark:text-primary-400">
                                {host(url)}
                            </a>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
