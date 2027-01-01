import { cn } from 'cn';
import { ButtonLink } from '../ButtonLink';

export type MailProvider = { provider: string; label: string; icon: string; url: string };

export const ConnectButtons = ({ providers, className }: { providers: MailProvider[]; className?: string }) => (
    <div className="flex flex-wrap justify-center gap-3">
        {providers.map(({ provider, label, icon, url }) => (
            <ButtonLink key={provider} variant="outline" className={cn('max-sm:h-11 max-sm:text-base', className)} href={url}>
                <span aria-hidden="true" className="size-4 [&>svg]:size-full" dangerouslySetInnerHTML={{ __html: icon }} />
                {label}
            </ButtonLink>
        ))}
    </div>
);
