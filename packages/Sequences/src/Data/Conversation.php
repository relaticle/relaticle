<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Data;

/** With one conversation on, every email after the first one with a subject is sent under that subject. */
final readonly class Conversation
{
    /**
     * @param  array<array-key, mixed>  $steps
     * @return int|null the position of the email whose subject every later email continues: the first one that has a subject
     */
    public static function opener(array $steps): ?int
    {
        return array_find_key(array_values($steps), static fn (mixed $step): bool => is_array($step) && ($step['kind'] ?? null) === 'email'
            && is_string($step['subject'] ?? null) && trim($step['subject']) !== '');
    }

    public static function reply(string $subject): string
    {
        return preg_match('/^re:/i', $subject) === 1 ? $subject : "Re: $subject";
    }

    public static function opening(string $subject): string
    {
        $bare = (string) preg_replace('/^(?:re:\s*)+/i', '', $subject);

        return $bare === '' ? $subject : $bare;
    }

    /** @param  list<Step>  $steps */
    public static function continues(Definition $definition, array $steps, string $stepId): bool
    {
        $opener = self::openerOf($definition, $steps);

        return $opener !== null && array_any(array_slice($steps, $opener + 1), static fn (Step $step): bool => $step->id === $stepId && self::hasText($step));
    }

    /**
     * @param  list<Step>  $steps
     * @return list<Step> the steps with the subject each email is sent under. A subject a later email still holds is not one of them.
     */
    public static function steps(Definition $definition, array $steps): array
    {
        $opener = self::openerOf($definition, $steps);
        if ($opener === null) {
            return $steps;
        }
        $subject = self::reply($steps[$opener]->subject);
        $used = array_column(Variable::tokens($subject), 'path');
        $pins = array_filter($steps[$opener]->variables, static fn (array $pin): bool => in_array($pin['path'], $used, true));

        return array_map(static fn (Step $step, int $index): Step => $index > $opener && self::hasText($step)
            ? Step::from([...$step->toArray(), 'subject' => $subject, 'variables' => array_values(array_column([...$pins, ...$step->variables], null, 'path'))])
            : $step, $steps, array_keys($steps));
    }

    /** @param  list<Step>  $steps */
    private static function openerOf(Definition $definition, array $steps): ?int
    {
        return $definition->oneConversation ? self::opener(array_map(static fn (Step $step): array => ['kind' => $step->kind, 'subject' => $step->subject], $steps)) : null;
    }

    // A reminder without any text leaves the wording to the person, also the subject.
    private static function hasText(Step $step): bool
    {
        return $step->kind === 'email' && ($step->subject !== '' || $step->body !== '');
    }
}
