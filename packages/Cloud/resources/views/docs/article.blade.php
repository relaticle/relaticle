@use(Relaticle\Cloud\Marketing\Support\LocalizedUrl)
<x-cloud::docs.shell
    :title="$page->title . ' - ' . config('app.name')"
    :description="$page->description"
    og-type="article"
    :nav="$nav"
    :current-path="$currentPath"
    :robots="$robots"
    :alternates="$alternates"
    :markdown-url="\Relaticle\Documentation\Support\DocUrl::markdown($page)">
    <x-cloud::docs.article
        :page="$page"
        :body="$body"
        :headings="$headings"
        :previous="$previous"
        :next="$next"
        :eyebrow="__('Developer guides')"
        :eyebrow-url="LocalizedUrl::route('documentation.index')">
        <x-slot:breadcrumbs>
            <ol class="flex flex-wrap items-center gap-2">
                <li><a href="{{ LocalizedUrl::route('documentation.index') }}" class="transition-colors hover:text-gray-900 dark:hover:text-white">{{ __('Developers') }}</a></li>
                <li aria-hidden="true" class="text-gray-300 dark:text-gray-600">/</li>
                <li aria-current="page" class="text-gray-900 dark:text-white">{{ $page->title }}</li>
            </ol>
        </x-slot:breadcrumbs>
    </x-cloud::docs.article>

    @php
        $jsonLd = (new \Relaticle\Cloud\Docs\Support\DocsJsonLd)->article(
            $page,
            LocalizedUrl::route('documentation.show', ['type' => $page->slug]),
            [
                ['name' => __('Developers'), 'url' => LocalizedUrl::route('documentation.index')],
                ['name' => $page->title, 'url' => LocalizedUrl::route('documentation.show', ['type' => $page->slug])],
            ],
        );
    @endphp

    {!! $jsonLd->toScript() !!}
</x-cloud::docs.shell>
