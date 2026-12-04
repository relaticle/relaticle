@use(Relaticle\Cloud\Marketing\Support\LocalizedUrl)
@use(Relaticle\Documentation\Support\DocUrl)
@php
    $pageUrl = DocUrl::page($page);

    $hubUrl = LocalizedUrl::route('documentation.index');
    $isOverview = $page->slug === DocUrl::OVERVIEW;
    $breadcrumbTrail = [['name' => __('Developers'), 'url' => $hubUrl]];

    if ($category && ! $isOverview) {
        $breadcrumbTrail[] = ['name' => $category->title, 'url' => DocUrl::category($category)];
    }

    $breadcrumbTrail[] = ['name' => $page->title, 'url' => $pageUrl];

    $eyebrowUrl = match (true) {
        ! $category => null,
        $isOverview => $hubUrl,
        default => DocUrl::category($category),
    };
@endphp
<x-cloud::docs.shell
    :title="$page->title . ' - ' . config('app.name')"
    :description="$page->description"
    og-type="article"
    :nav="$nav"
    :current-path="$currentPath"
    :robots="$robots"
    :alternates="$alternates"
    :markdown-url="DocUrl::markdown($page)">
    <x-cloud::docs.article
        :page="$page"
        :body="$body"
        :headings="$headings"
        :previous="$previous"
        :next="$next"
        :eyebrow="$category?->title"
        :eyebrow-url="$eyebrowUrl">
        <x-slot:breadcrumbs>
            <ol class="flex flex-wrap items-center gap-2">
                @foreach($breadcrumbTrail as $crumb)
                    @if($loop->last)
                        <li aria-current="page" class="text-gray-900 dark:text-white">{{ $crumb['name'] }}</li>
                    @else
                        <li><a href="{{ $crumb['url'] }}" class="transition-colors hover:text-gray-900 dark:hover:text-white">{{ $crumb['name'] }}</a></li>
                        <li aria-hidden="true" class="text-gray-300 dark:text-gray-600">/</li>
                    @endif
                @endforeach
            </ol>
        </x-slot:breadcrumbs>
    </x-cloud::docs.article>

    {!! (new \Relaticle\Cloud\Docs\Support\DocsJsonLd)->article($page, $pageUrl, $breadcrumbTrail)->toScript() !!}
</x-cloud::docs.shell>
