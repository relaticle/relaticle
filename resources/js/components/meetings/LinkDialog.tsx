import { request } from '../../lib/http';
import { tellRelatedChanged } from '../../lib/related';
import { useStrings } from '../../lib/strings';
import { showToast, type Toast } from '../../lib/toast';
import { AttachDialog } from '../record/AttachDialog';
import type { CompanyPage } from '../record/types';

export function LinkDialog({ company, url, onClose }: { company: CompanyPage['company']; url: string; onClose: () => void }) {
    const t = useStrings();
    const label = t('meeting.actions.link_records.label');

    // A picker of several kinds of records names the kind in the id.
    const link = async (record: string) => {
        const [entity, id] = record.split(':');

        showToast(await request<Toast>(`${url}/links`, { method: 'POST', body: { entity, id } }));
        tellRelatedChanged();
    };

    return <AttachDialog company={company} types={['people', 'company', 'opportunity']} title={label} submit={label} isAnyRecord onAttach={link} onClose={onClose} />;
}
