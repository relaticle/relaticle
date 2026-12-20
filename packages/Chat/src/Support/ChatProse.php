<?php

declare(strict_types=1);

namespace Relaticle\Chat\Support;

/**
 * The prose class list every rendered assistant message uses. The transcript and
 * the dashboard both render the same Markdown through MarkdownRenderer, so the
 * styling has exactly one home.
 */
final readonly class ChatProse
{
    public const string MESSAGE = 'prose prose-sm dark:prose-invert w-full max-w-none [overflow-wrap:anywhere] text-gray-900 dark:text-gray-100 [&>*:first-child]:mt-0 [&>*:last-child]:mb-0 prose-headings:text-gray-900 dark:prose-headings:text-white prose-blockquote:not-italic prose-blockquote:font-normal prose-blockquote:border-s-2 prose-blockquote:border-[var(--border-strong)] prose-blockquote:text-gray-600 dark:prose-blockquote:text-gray-300 [&_blockquote_p]:before:content-none [&_blockquote_p]:after:content-none prose-table:my-2 prose-table:border-collapse prose-thead:border-b prose-thead:border-[var(--border-default)] prose-th:px-2 prose-th:py-2 prose-th:first:ps-0 prose-th:last:pe-0 prose-th:text-left prose-td:border-t prose-td:border-[var(--border-subtle)] prose-td:px-2 prose-td:py-2 prose-td:first:ps-0 prose-td:last:pe-0 prose-td:tabular-nums prose-code:rounded prose-code:bg-gray-100 prose-code:px-1.5 prose-code:py-0.5 prose-code:text-[0.8125rem] prose-code:font-normal prose-code:ring-1 prose-code:ring-inset prose-code:ring-gray-950/[0.06] prose-code:before:content-none prose-code:after:content-none dark:prose-code:bg-white/[0.08] dark:prose-code:ring-white/10 prose-pre:overflow-hidden prose-pre:rounded-xl prose-pre:border prose-pre:border-[var(--border-default)] prose-pre:bg-[var(--surface-subtle-bg)] prose-pre:p-0 prose-pre:text-gray-800 dark:prose-pre:bg-gray-950/60 dark:prose-pre:text-gray-100 [&_pre_code]:block [&_pre_code]:overflow-x-auto [&_pre_code]:bg-transparent [&_pre_code]:px-4 [&_pre_code]:py-3 [&_pre_code]:ring-0 first:prose-headings:mt-0';
}
