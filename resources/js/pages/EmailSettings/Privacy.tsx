import { usePage } from '@inertiajs/react';
import { RecordCreation } from '../../components/emails/settings/RecordCreation';
import { Sections } from '../../components/emails/settings/Sections';
import type { RecordCreationPage, VisibilityPage } from '../../components/emails/settings/types';
import { Visibility } from '../../components/emails/settings/Visibility';
import { Questions } from '../../components/Questions';
import { WorkspacePage } from '../../components/settings/SettingsPage';

export default function Privacy() {
    const page: VisibilityPage | RecordCreationPage = usePage<VisibilityPage | RecordCreationPage>().props;

    return (
        <WorkspacePage title={page.title} trail={page.accounts}>
            <Sections>{'visibility' in page ? <Visibility visibility={page.visibility} levels={page.enforcements} /> : <RecordCreation creation={page.creation} modes={page.modes} companyIcon={page.companyIcon} />}</Sections>
            <Questions />
        </WorkspacePage>
    );
}
