<?php

declare(strict_types=1);

namespace App\Web\Settings\Presenters;

use App\Attributes\ActiveWorkspace;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Frame\Presenters\MenuLink;
use App\Web\Settings\Enums\SettingsPage;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;

/**
 * @phpstan-import-type Link from MenuLink
 */
final readonly class SettingsMenu
{
    public function __construct(#[CurrentUser] private User $user, #[ActiveWorkspace] private Workspace $workspace, private Request $request) {}

    /**
     * The pages beside the one that is open.
     *
     * @return list<Link>
     */
    public function siblings(): array
    {
        return $this->links($this->request->routeIs('app.settings.*') ? SettingsPage::ofMember() : SettingsPage::ofWorkspace());
    }

    /**
     * Every settings page the member can open.
     *
     * @return list<array{label: string, links: list<Link>}>
     */
    public function groups(): array
    {
        return [
            ['label' => __('filament/panel.phone.your_settings'), 'links' => $this->links(SettingsPage::ofMember())],
            ['label' => $this->workspace->name, 'links' => $this->links(SettingsPage::ofWorkspace())],
        ];
    }

    /**
     * @param  list<SettingsPage>  $pages
     * @return list<Link>
     */
    private function links(array $pages): array
    {
        $links = [];

        foreach ($pages as $page) {
            $url = $page->urlFor($this->user, $this->workspace);

            if ($url !== null) {
                // A mailbox and the lists beside it have pages of their own below the email page.
                $links[] = MenuLink::to($page->label(), $page->icon(), $url, $this->request->routeIs($page->value, ...($page === SettingsPage::Email ? ["{$page->value}.*"] : [])));
            }
        }

        return $links;
    }
}
