import { request } from '../../lib/http';
import { tellRelatedChanged } from '../../lib/related';
import { useStrings } from '../../lib/strings';
import { showToast, type Toast } from '../../lib/toast';
import { AttachDialog } from '../record/AttachDialog';
import type { RecordPage } from '../record/types';

export function LinkDialog({ record, url, onClose }: { record: RecordPage['record']; url: string; onClose: () => void }) {
    const t = useStrings();
    const label = t('meeting.actions.link_records.label');

    // A picker of several kinds of records names the kind in the id.
    const link = async (chosen: string) => {
        const [entity, id] = chosen.split(':');

        showToast(await request<Toast>(`${url}/links`, { method: 'POST', body: { entity, id } }));
        tellRelatedChanged();
    };

    return <AttachDialog record={record} types={['people', 'company', 'opportunity']} title={label} submit={label} isAnyRecord onAttach={link} onClose={onClose} />;
}
