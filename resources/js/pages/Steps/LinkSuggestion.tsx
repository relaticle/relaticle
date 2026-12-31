import { IconDisc } from '../../components/auth/IconDisc';
import { StepCard } from '../../components/auth/StepCard';
import { BrandIcon } from '../../components/settings/BrandIcon';
import { PostForm } from '../../components/standalone/PostForm';
import { WideButton } from '../../components/standalone/WideButton';
import { useLeaving } from '../../lib/leaving';
import { useStrings } from '../../lib/strings';

type Props = { icon: string; email: string; action: string };

// After a sign-in, for the Google or Microsoft account the member tried a moment ago.
export default function LinkSuggestion({ icon, email, action }: Props) {
    const t = useStrings();
    const { isLeaving, leave } = useLeaving();

    return (
        <StepCard
            heading={t('heading')}
            icon={
                <IconDisc tone="neutral">
                    <BrandIcon d={icon} />
                </IconDisc>
            }
        >
            <div className="text-center">
                <p className="mt-3 font-medium wrap-break-word text-gray-950 dark:text-white">{email}</p>
                <p className="mt-3 text-sm text-gray-500 dark:text-gray-400">{t('description')}</p>
            </div>
            <div className="mt-8 flex flex-col gap-3">
                <PostForm url={action} onSubmit={leave}>
                    <WideButton type="submit" disabled={isLeaving} focusableWhenDisabled>
                        {t('connect')}
                    </WideButton>
                </PostForm>
                <PostForm url={action} isDelete onSubmit={leave}>
                    <WideButton type="submit" variant="outline" disabled={isLeaving} focusableWhenDisabled>
                        {t('skip')}
                    </WideButton>
                </PostForm>
            </div>
        </StepCard>
    );
}
