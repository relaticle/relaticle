@use(Relaticle\Cloud\Marketing\Support\LocalizedUrl)
@php
    $pageUrl = LocalizedUrl::route('help.show', ['category' => $page->category, 'slug' => $page->slug]);
    $breadcrumbTrail = [['name' => __('Help center'), 'url' => LocalizedUrl::route('help.index')]];

    if ($category) {
        $breadcrumbTrail[] = ['name' => $category->title, 'url' => LocalizedUrl::route('help.category', ['category' => $page->category])];
    }

    $breadcrumbTrail[] = ['name' => $page->title, 'url' => $pageUrl];
@endphp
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
        :breadcrumbs="$breadcrumbTrail"
        :headings="$headings"
        :related="$related" />

    {!! (new \Relaticle\Cloud\Docs\Support\DocsJsonLd)->article($page, $pageUrl, $breadcrumbTrail)->toScript() !!}
</x-cloud::docs.shell>
