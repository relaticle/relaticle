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
@endphp
<x-cloud::docs.shell
    :area="DocUrl::DOCS"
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
        :breadcrumbs="$breadcrumbTrail"
        :headings="$headings"
        :previous="$previous"
        :next="$next" />

    {!! (new \Relaticle\Cloud\Docs\Support\DocsJsonLd)->article($page, $pageUrl, $breadcrumbTrail)->toScript() !!}
</x-cloud::docs.shell>
