import { cn } from 'cn';
import { PathIcon } from '../PathIcon';

// Lucide draws no brands, so these are filled shapes.
export const BrandIcon = ({ d, className }: { d: string; className?: string }) => <PathIcon d={d} fill="currentColor" stroke="none" className={cn('size-4 shrink-0', className)} />;
