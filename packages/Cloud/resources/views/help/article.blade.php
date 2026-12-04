@use(Relaticle\Cloud\Marketing\Support\LocalizedUrl)
<x-cloud::docs.shell
    :area="\Relaticle\Documentation\Support\DocUrl::HELP"
    :title="__(':title - :brand', ['title' => $page->title, 'brand' => config('app.name')])"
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
        :related="$related"
        :eyebrow="$category?->title"
        :eyebrow-url="$category ? LocalizedUrl::route('help.category', ['category' => $page->category]) : null">
        <x-slot:breadcrumbs>
            <ol class="flex flex-wrap items-center gap-2">
                <li><a href="{{ LocalizedUrl::route('help.index') }}" class="transition-colors hover:text-gray-900 dark:hover:text-white">{{ __('Help center') }}</a></li>
                @if($category)
                    <li aria-hidden="true" class="text-gray-300 dark:text-gray-600">/</li>
                    <li><a href="{{ LocalizedUrl::route('help.category', ['category' => $page->category]) }}" class="transition-colors hover:text-gray-900 dark:hover:text-white">{{ $category->title }}</a></li>
                @endif
                <li aria-hidden="true" class="text-gray-300 dark:text-gray-600">/</li>
                <li aria-current="page" class="text-gray-900 dark:text-white">{{ $page->title }}</li>
            </ol>
        </x-slot:breadcrumbs>
    </x-cloud::docs.article>

    @php
        $breadcrumbTrail = [
            ['name' => __('Help center'), 'url' => LocalizedUrl::route('help.index')],
        ];

        if ($category) {
            $breadcrumbTrail[] = ['name' => $category->title, 'url' => LocalizedUrl::route('help.category', ['category' => $page->category])];
        }

        $breadcrumbTrail[] = ['name' => $page->title, 'url' => LocalizedUrl::route('help.show', ['category' => $page->category, 'slug' => $page->slug])];

        $jsonLd = (new \Relaticle\Cloud\Docs\Support\DocsJsonLd)->article(
            $page,
            LocalizedUrl::route('help.show', ['category' => $page->category, 'slug' => $page->slug]),
            $breadcrumbTrail,
        );
    @endphp

    {!! $jsonLd->toScript() !!}
</x-cloud::docs.shell>
