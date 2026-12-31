import { LoaderCircle } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useStrings } from '../../lib/strings';
import type { Email } from './types';

const SMALLEST = 160;
const LONGEST_WAIT = 5000;
const space = 'px-10 py-6 max-lg:px-8 max-sm:px-4 max-sm:py-4';

export function EmailBody({ html, text }: Pick<Email, 'html' | 'text'>) {
    const t = useStrings();

    if (html !== null) {
        return <Frame html={html} />;
    }

    return (
        <div className={`shrink-0 ${space}`}>
            {text ? (
                <pre className="max-w-prose font-sans text-sm leading-relaxed whitespace-pre-wrap text-gray-700 dark:text-gray-300">{text}</pre>
            ) : (
                <p className="text-sm text-muted-foreground italic">{t('emails.reader.no_body')}</p>
            )}
        </div>
    );
}

function Frame({ html }: { html: string }) {
    const t = useStrings();
    const frame = useRef<HTMLIFrameElement>(null);
    const growing = useRef<ResizeObserver>(null);
    const [isReady, setIsReady] = useState(false);

    useEffect(() => {
        const timer = setTimeout(() => setIsReady(true), LONGEST_WAIT);

        return () => {
            clearTimeout(timer);
            growing.current?.disconnect();
        };
    }, []);

    // The frame is as tall as its message, so only the box around it scrolls.
    const fit = () => {
        const page = frame.current?.contentDocument?.documentElement;

        if (frame.current && page) {
            frame.current.style.height = '1px';
            frame.current.style.height = `${Math.max(page.scrollHeight, SMALLEST)}px`;
        }
    };

    // Images and fonts come later and change the height again.
    const show = () => {
        const body = frame.current?.contentDocument?.body;

        fit();
        setIsReady(true);

        if (body) {
            growing.current?.disconnect();
            growing.current = new ResizeObserver(fit);
            growing.current.observe(body);
        }
    };

    return (
        <div className={`relative overflow-hidden ${space} ${isReady ? 'shrink-0' : 'min-h-0 flex-1'}`}>
            {!isReady && (
                <div className="absolute inset-0 z-10 flex items-center justify-center">
                    <LoaderCircle className="size-8 animate-spin text-primary" />
                </div>
            )}
            {/* Never add allow-scripts here: beside allow-same-origin it lets an email run code on this page. */}
            <iframe
                ref={frame}
                title={t('emails.reader.heading')}
                srcDoc={html}
                sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox"
                referrerPolicy="no-referrer"
                scrolling="no"
                className={`block h-96 w-full border-0 bg-white scheme-light transition-opacity duration-150 dark:bg-gray-900 dark:scheme-dark ${isReady ? '' : 'opacity-0'}`}
                onLoad={show}
            />
        </div>
    );
}
