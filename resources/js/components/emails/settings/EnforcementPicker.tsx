import { Select as SelectPrimitive } from '@base-ui/react/select';
import { CircleCheck } from 'lucide-react';
import { useState } from 'react';
import { Select, SelectContent, SelectTrigger } from '@/components/ui/select';
import { SheetBar } from '../../SheetBar';
import type { VisibilityPage } from './types';

type Props = { label: string; address: string; value: string; levels: VisibilityPage['enforcements']; onChange: (value: string) => void };

// How strict an entry hides, each level with a line that explains it.
export function EnforcementPicker({ label, address, value, levels, onChange }: Props) {
    const [isOpen, setIsOpen] = useState(false);

    return (
        <Select open={isOpen} onOpenChange={setIsOpen} value={value} onValueChange={(next: string | null) => next && next !== value && onChange(next)}>
            <SelectTrigger aria-label={`${label}: ${address}`} className="w-full min-w-32 bg-background max-sm:data-[size=default]:h-11 max-sm:text-base">
                {levels.find((level) => level.value === value)?.label}
            </SelectTrigger>
            <SelectContent align="start" alignItemWithTrigger={false} aria-label={label} heading={<SheetBar title={label} onClose={() => setIsOpen(false)} />} className="w-80 max-sm:w-auto">
                {levels.map((level) => (
                    <SelectPrimitive.Item
                        key={level.value}
                        value={level.value}
                        className="relative block cursor-default border-gray-200 px-4 py-3 pr-11 outline-none select-none not-last:border-b focus:bg-accent dark:border-white/10"
                    >
                        <SelectPrimitive.ItemText className="block text-sm font-medium text-gray-950 max-sm:text-base dark:text-white">{level.label}</SelectPrimitive.ItemText>
                        <span className="mt-0.5 block text-sm text-muted-foreground">{level.description}</span>
                        <SelectPrimitive.ItemIndicator className="absolute top-3 right-3 text-primary-600 dark:text-primary-400">
                            <CircleCheck className="size-5" />
                        </SelectPrimitive.ItemIndicator>
                    </SelectPrimitive.Item>
                ))}
            </SelectContent>
        </Select>
    );
}
