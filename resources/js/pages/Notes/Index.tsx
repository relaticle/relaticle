import { NoteCards } from '../../components/notes/NoteCards';
import { NoteTools } from '../../components/notes/NoteTools';
import { useNotes } from '../../components/notes/useNotes';
import { usePanels } from '../../components/table/open-panel';
import { RecordsFrame } from '../../components/table/RecordsFrame';
import { openForm } from '../../lib/record-form';

export default function Index() {
    const notes = useNotes();
    const panels = usePanels();

    return (
        <RecordsFrame table={notes.table} panels={panels} onCreate={() => openForm({ entity: 'note' })}>
            <div className="relative flex min-h-0 flex-1 flex-col" aria-busy={notes.table.busy || undefined}>
                <NoteTools notes={notes} />
                <NoteCards notes={notes} />
            </div>
        </RecordsFrame>
    );
}
