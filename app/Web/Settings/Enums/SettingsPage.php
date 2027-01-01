<?php

declare(strict_types=1);

namespace App\Web\Settings\Enums;

use App\Contracts\Billing;
use App\Enums\WorkspaceCapability;
use App\Features\EmailIntegration;
use App\Models\User;
use App\Models\Workspace;
use Laravel\Jetstream\Features;
use Laravel\Pennant\Feature;

/**
 * Every settings page, in the order the menus list them.
 */
enum SettingsPage: string
{
    case Profile = 'app.settings.profile';
    case Security = 'app.settings.security';
    case Notifications = 'app.settings.notifications';
    case Assistant = 'app.settings.assistant';
    case AccessTokens = 'app.settings.access-tokens';
    case Appearance = 'app.settings.appearance';
    case General = 'app.workspace';
    case Members = 'app.workspace.members';
    case CustomAttributes = 'app.workspace.custom-attributes';
    case Email = 'app.workspace.email';
    case ImportHistory = 'app.import-history';
    case Activity = 'app.workspace.activity';
    case Billing = 'app.billing';

    /**
     * The pages about the member, whatever workspace is open.
     *
     * @return list<self>
     */
    public static function ofMember(): array
    {
        return [self::Profile, self::Security, self::Notifications, self::Assistant, self::AccessTokens, self::Appearance];
    }

    /**
     * @return list<self>
     */
    public static function ofWorkspace(): array
    {
        return [self::General, self::Members, self::CustomAttributes, self::Email, self::ImportHistory, self::Activity, self::Billing];
    }

    public function label(): string
    {
        return match ($this) {
            self::Profile => __('filament/panel.user_menu.profile'),
            self::Security => __('profile.security'),
            self::Notifications => __('notifications.title'),
            self::Assistant => config()->string('chat.assistant_name'),
            self::AccessTokens => __('access-tokens.title'),
            self::Appearance => __('appearance.title'),
            self::General => __('workspaces.tabs.general'),
            self::Members => __('workspaces.tabs.members'),
            self::CustomAttributes => __('workspaces.tabs.custom_attributes'),
            self::Email => __('workspaces.tabs.email'),
            self::ImportHistory => __('workspaces.tabs.import_history'),
            self::Activity => __('workspaces.tabs.activity'),
            self::Billing => __('workspaces.tabs.billing'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Profile => 'lucide-circle-user',
            self::Security => 'lucide-shield',
            self::Notifications => 'lucide-bell',
            self::Assistant => 'lucide-sparkles',
            self::AccessTokens => 'lucide-key',
            self::Appearance => 'lucide-swatch-book',
            self::General => 'lucide-settings',
            self::Members => 'lucide-users',
            self::CustomAttributes => 'lucide-box',
            self::Email => 'lucide-mail',
            self::ImportHistory => 'lucide-upload',
            self::Activity => 'lucide-clock',
            self::Billing => 'lucide-credit-card',
        };
    }

    /**
     * The address of the page, or null for a member who may not open it.
     */
    public function urlFor(User $user, Workspace $workspace): ?string
    {
        if ($this === self::Billing) {
            return $user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::BillingManage) ? resolve(Billing::class)->url($workspace) : null;
        }

        return $this->isOpenTo($user, $workspace) ? route($this->value, $workspace) : null;
    }

    private function isOpenTo(User $user, Workspace $workspace): bool
    {
        return match ($this) {
            self::Profile, self::Security, self::Notifications, self::Assistant, self::Appearance, self::Billing => true,
            self::AccessTokens => Features::hasApiFeatures(),
            self::General => $user->can('view', $workspace),
            self::Members => $user->can('manageMembers', $workspace),
            self::CustomAttributes => $user->can('manageAttributes', $workspace),
            self::Email => Feature::active(EmailIntegration::class),
            self::ImportHistory => $user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::DataImport),
            self::Activity => $user->can('viewActivity', $workspace),
        };
    }
}
