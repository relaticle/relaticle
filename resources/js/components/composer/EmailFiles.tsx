import { X } from 'lucide-react';
import { fileSize, type EmailState, type OpenEmail } from '../../lib/composer';
import { useStrings } from '../../lib/strings';
import { FileCard, FileLink } from '../emails/Files';

// Files that are stored already come first. Only those can be downloaded.
export function EmailFiles({ state: { removeFile, removeSavedFile }, email: { draft, client, files } }: { state: EmailState; email: OpenEmail }) {
    const t = useStrings();

    if (draft.savedAttachments.length === 0 && files.length === 0) {
        return null;
    }

    const remove = (run: () => void) => (
        <button
            type="button"
            aria-label={t('composer.actions.remove_attachment')}
            className="ei-composer-tool touch-target relative shrink-0 rounded-md p-1 text-gray-400 transition hover:bg-gray-100 hover:text-danger-600 dark:hover:bg-white/10 dark:hover:text-danger-400"
            onClick={run}
        >
            <X className="size-4" />
        </button>
    );

    return (
        <div className="flex shrink-0 flex-wrap gap-2 border-t border-gray-100 px-4 py-2 dark:border-white/5">
            {draft.savedAttachments.map(({ id, filename, size }) => (
                <FileCard key={id} name={filename} size={fileSize(size)}>
                    <FileLink url={client.files.downloadUrl.replace(':id', id)} label={t('composer.actions.download_attachment')} />
                    {remove(() => void removeSavedFile(id))}
                </FileCard>
            ))}
            {files.map((file, index) => (
                <FileCard key={index} name={file.name} size={fileSize(file.size)}>
                    {remove(() => removeFile(file))}
                </FileCard>
            ))}
        </div>
    );
}
