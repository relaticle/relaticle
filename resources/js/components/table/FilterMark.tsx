import { useState } from 'react';
import { PathIcon } from '../PathIcon';
import type { Option } from './types';

export function FilterMark({ option }: { option: Option }) {
    const [broken, setBroken] = useState(false);

    if (!option.image && !option.icon) {
        return null;
    }

    return (
        <span className={`fi-filter-mark${option.circular === false ? ' fi-square' : ''}`} data-filter-mark>
            {option.image && !broken ? <img src={option.image} alt="" loading="lazy" onError={() => setBroken(true)} /> : option.icon && <PathIcon d={option.icon} />}
        </span>
    );
}
