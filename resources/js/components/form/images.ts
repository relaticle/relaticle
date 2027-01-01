import type { Editor } from '@tiptap/core';
import { useRef, useState } from 'react';
import { request } from '../../lib/http';
import { tellProblem } from '../../lib/toast';

export const IMAGES = 'image/png,image/jpeg,image/gif,image/webp';

// Stores the images someone picks, pastes or drops, and puts each one in the text.
export function useImages(url: string) {
    const [uploads, setUploads] = useState(0);
    const editor = useRef<Editor | null>(null);

    const upload = async (file: File, position?: number) => {
        const body = new FormData();

        body.append('image', file);
        setUploads((count) => count + 1);

        try {
            const { id, url: src } = await request<{ id: string; url: string }>(url, { method: 'POST', body });

            if (editor.current && !editor.current.isDestroyed) {
                editor.current
                    .chain()
                    .focus()
                    .insertContentAt(position ?? editor.current.state.selection, { type: 'image', attrs: { id, src, alt: file.name } })
                    .run();
            }
        } catch (failure) {
            tellProblem(failure);
        } finally {
            setUploads((count) => count - 1);
        }
    };

    // Answers whether there was an image among the files.
    const take = (files: Iterable<File> | null | undefined, position?: number) => {
        const images = [...(files ?? [])].filter((file) => IMAGES.split(',').includes(file.type));

        images.forEach((file) => void upload(file, position));

        return images.length > 0;
    };

    return { editor, take, isUploading: uploads > 0 };
}
