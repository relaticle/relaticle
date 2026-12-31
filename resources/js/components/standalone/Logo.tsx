import { cn } from 'cn';

// The document brings the drawing, see standalone.blade.php.
export const Logo = ({ className }: { className: string }) => (
    <svg viewBox="0 0 240 64" fill="none" aria-hidden="true" className={cn('w-auto', className)} dangerouslySetInnerHTML={{ __html: document.getElementById('logo')?.innerHTML ?? '' }} />
);
