import type { ComponentProps } from 'react';
import { csrfToken } from '../../lib/page-request';

type Props = Omit<ComponentProps<'form'>, 'method' | 'action'> & { url: string; isDelete?: boolean; fields?: Record<string, string> };

// Leaves the page the way a browser does, so the answer may also lead to another site. Without `off` a browser that goes
// Back puts the old tokens into the new page.
export const PostForm = ({ url, isDelete = false, fields = {}, children, ...form }: Props) => (
    <form autoComplete="off" {...form} method="POST" action={url}>
        <input type="hidden" name="_token" value={csrfToken()} />
        {isDelete && <input type="hidden" name="_method" value="DELETE" />}
        {Object.entries(fields).map(([name, value]) => (
            <input key={name} type="hidden" name={name} value={value} />
        ))}
        {children}
    </form>
);
