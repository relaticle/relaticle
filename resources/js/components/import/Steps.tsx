import { ChevronRight } from 'lucide-react';
import { cn } from 'cn';
import { useStrings } from '../../lib/strings';
import type { Step } from './types';

const STEPS: Step[] = ['upload', 'mapping', 'review', 'preview'];

// Where the import stands. A step that is done leads back to it, until the import runs.
export function Steps({ current, canGoBack, onGo }: { current: Step; canGoBack: boolean; onGo: (step: Step) => void }) {
    const t = useStrings();
    const at = STEPS.indexOf(current);

    return (
        <nav aria-label={t('steps.label')} className="mb-8 max-sm:mb-5">
            <ol className="flex flex-wrap items-center gap-2 max-sm:grid max-sm:grid-cols-4">
                {STEPS.map((step, index) => {
                    const isCurrent = index === at;
                    const face = (
                        <>
                            <span className={cn('inline-flex size-5 items-center justify-center rounded text-xs font-medium max-sm:hidden', isCurrent ? 'bg-primary-600 text-white' : 'bg-gray-200 text-gray-600 dark:bg-gray-700 dark:text-gray-300')}>{index + 1}</span>
                            <span className={cn('max-sm:truncate', isCurrent ? 'text-gray-950 dark:text-white' : 'text-gray-500 dark:text-gray-400')}>{t(`steps.${step}`)}</span>
                        </>
                    );

                    return (
                        <li
                            key={step}
                            aria-current={isCurrent ? 'step' : undefined}
                            className={cn('flex min-w-0 items-center max-sm:border-t-3', index <= at ? 'max-sm:border-primary-600 max-sm:dark:border-primary-500' : 'max-sm:border-gray-200 max-sm:dark:border-gray-700', isCurrent && 'max-sm:font-semibold')}
                        >
                            {index < at && canGoBack ? (
                                <button type="button" className={cn(faceLook, 'touch-target relative cursor-pointer rounded outline-none hover:opacity-80 focus-visible:ring-2 focus-visible:ring-ring')} onClick={() => onGo(step)}>
                                    {face}
                                </button>
                            ) : (
                                <span className={faceLook}>{face}</span>
                            )}
                            {index < STEPS.length - 1 && <ChevronRight className="mx-2 size-4 text-gray-300 max-sm:hidden dark:text-gray-600" />}
                        </li>
                    );
                })}
            </ol>
        </nav>
    );
}

const faceLook = 'flex items-center gap-2 text-sm transition-opacity max-sm:min-h-11 max-sm:w-full max-sm:text-xs';
