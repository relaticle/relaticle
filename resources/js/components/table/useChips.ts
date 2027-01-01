import { useEffect, useEffectEvent, useMemo, useRef, useState } from 'react';
import { chipContext, chipFrom, isComplete, newChip, sameRules, toRule, type Chip } from './chips';
import type { Condition } from './types';
import type { RecordTable } from './useRecordTable';

const TYPING_DELAY = 300;

export function useChips(table: RecordTable) {
    const { fields, periodUnits, viewerId, table: saved, views } = table.page;
    const context = useMemo(() => chipContext(fields, periodUnits, viewerId), [fields, periodUnits, viewerId]);
    const [chips, setChips] = useState<Chip[]>(() => saved.rules.map(chipFrom));
    const latest = useRef(chips);
    const timer = useRef<ReturnType<typeof setTimeout> | null>(null);
    const view = useRef(views.active);

    const rulesOf = (list: Chip[]) => list.filter((chip) => isComplete(chip, context)).map((chip) => toRule(chip, context));

    const push = () => {
        if (timer.current) {
            clearTimeout(timer.current);
            timer.current = null;
        }

        const rules = rulesOf(latest.current);

        if (!sameRules(rules, table.state.rules)) {
            table.change({ rules });
        }
    };

    const save = useRef(push);

    save.current = push;

    const set = (next: Chip[], now: boolean) => {
        latest.current = next;
        setChips(next);

        if (timer.current) {
            clearTimeout(timer.current);
        }

        timer.current = setTimeout(() => save.current(), now ? 0 : TYPING_DELAY);
    };

    const followServer = useEffectEvent(() => {
        if (timer.current || table.isSaving) {
            return;
        }

        const isNewView = view.current !== views.active;
        const current = isNewView ? latest.current.filter((chip) => isComplete(chip, context)) : latest.current;
        let next: Chip[];

        view.current = views.active;

        if (sameRules(rulesOf(current), saved.rules)) {
            let at = 0;

            next = current.map((chip) => {
                if (!isComplete(chip, context)) {
                    return chip;
                }

                const { display, labels } = chipFrom(saved.rules[at++]!);

                return { ...chip, display, labels: { ...chip.labels, ...labels } };
            });
        } else {
            next = [...saved.rules.map(chipFrom), ...current.filter((chip) => !isComplete(chip, context))];
        }

        latest.current = next;
        setChips(next);
    });

    useEffect(() => followServer(), [saved.rules, table.isSaving]);

    const replace = (id: number, patch: Partial<Chip>, now: boolean) =>
        set(
            latest.current.map((chip) => (chip.id === id ? { ...chip, ...patch } : chip)),
            now,
        );

    return {
        chips,
        context,
        flush: () => timer.current && save.current(),
        add: (field: string) => {
            const chip = newChip(field);

            set([...latest.current, chip], true);

            return chip.id;
        },
        remove: (id: number) =>
            set(
                latest.current.filter((chip) => chip.id !== id),
                true,
            ),
        edit: replace,
        setField: (id: number, field: string) => replace(id, { field, condition: null, value: null, display: '', labels: {} }, true),
        setCondition: (chip: Chip, condition: Condition) => {
            const keepsValue = context.conditionOf(chip)?.shape === condition.shape;

            replace(chip.id, { condition: condition.value, ...(keepsValue ? {} : { value: null, display: '', labels: {} }) }, true);
        },
    };
}
