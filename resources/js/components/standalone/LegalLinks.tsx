type Props = { copyright: string; links: { label: string; url: string }[] };

export const LegalLinks = ({ copyright, links }: Props) => (
    <p className="flex flex-wrap items-center justify-center gap-x-1 text-xs text-gray-500 dark:text-gray-400">
        <span>{copyright}</span>
        {links.map(({ label, url }) => (
            <span key={url}>
                &middot;{' '}
                <a href={url} className="transition hover:text-gray-700 dark:hover:text-gray-300">
                    {label}
                </a>
            </span>
        ))}
    </p>
);
