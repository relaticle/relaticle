import { RotateCw, TriangleAlert } from 'lucide-react';
import { Component, useEffect, useEffectEvent, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { useStrings } from '../lib/strings';
import { showToast } from '../lib/toast';
import { Message } from './record/Message';

type Props = { children: ReactNode; isWindow?: boolean; retryWith?: unknown };

const reload = () => window.location.reload();

// Keeps an error inside the part that made it, where React would take the whole page away. It tries again
// when `retryWith` changes, such as the open page.
export class Boundary extends Component<Props, { hasFailed: boolean }> {
    state = { hasFailed: false };

    static getDerivedStateFromError() {
        return { hasFailed: true };
    }

    // React only writes a caught error to the console.
    componentDidCatch(error: Error) {
        window.reportError(error);
    }

    componentDidUpdate({ retryWith }: Props) {
        if (this.state.hasFailed && retryWith !== this.props.retryWith) {
            this.setState({ hasFailed: false });
        }
    }

    render() {
        const { children, isWindow } = this.props;

        if (!this.state.hasFailed) {
            return children;
        }

        return isWindow ? <WindowFailed /> : <Failed />;
    }
}

function Failed() {
    const t = useStrings();

    return (
        <Message role="alert" className="min-h-[50dvh] justify-center" icon={<TriangleAlert className="size-5" />} heading={t('failed.heading')} text={t('failed.description')}>
            <Button variant="outline" className="max-sm:h-11" onClick={reload}>
                <RotateCw />
                {t('failed.reload')}
            </Button>
        </Message>
    );
}

// A window over the page has no place of its own to say it.
function WindowFailed() {
    const t = useStrings();

    const onFailed = useEffectEvent(() => showToast({ status: 'danger', title: t('failed.heading'), body: t('failed.description'), action: { label: t('failed.reload'), run: reload } }));

    useEffect(() => onFailed(), []);

    return null;
}
