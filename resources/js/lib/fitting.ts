import { useLayoutEffect, useRef, useState } from 'react';

// How many items of a wrapping list stand on its first line.
export function useFitting<Item>(items: Item[], isWhole: boolean) {
    const list = useRef<HTMLUListElement>(null);
    const [fitting, setFitting] = useState(items.length);

    useLayoutEffect(() => {
        if (isWhole) {
            return;
        }

        const measure = () => {
            const tops = Array.from(list.current!.children, (item) => (item as HTMLElement).offsetTop);

            setFitting(tops.filter((top) => top === tops[0]).length);
        };
        const observer = new ResizeObserver(measure);

        measure();
        observer.observe(list.current!);

        return () => observer.disconnect();
    }, [isWhole, items]);

    return { list, fitting };
}
