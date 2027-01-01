<?php

declare(strict_types=1);

use App\Enums\SupportFormType;
use App\Features\SupportMenu;
use App\Models\User;
use App\Support\SupportForms;
use App\Web\Frame\Presenters\AccountMenus;

mutates(SupportForms::class, SupportFormType::class, SupportMenu::class, AccountMenus::class);

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create(['email' => 'jordan@example.com']);
    $this->actingAs($this->user);
    $this->workspace = $this->user->personalWorkspace();
});

function supportMenuGroups(): array
{
    return test()->get(route('app.home', test()->workspace))->assertOk()->inertiaProps('frame.userMenu');
}

function supportMenuRows(): array
{
    return array_column(array_merge(...supportMenuGroups()), 'url', 'label');
}

it('lists the help menu items for the configured support forms', function (): void {
    config([
        'relaticle.features.support_menu' => true,
        'support.forms.contact' => 'https://form.maxforms.com/relcontact',
        'support.forms.bug' => 'https://form.maxforms.com/relbug',
        'support.forms.feature' => 'https://form.maxforms.com/relfeature',
    ]);

    $rows = supportMenuRows();

    expect($rows)->toHaveKeys(['Contact / Help', 'Report a bug', 'Suggest a feature'])
        ->and($rows['Contact / Help'])->toStartWith('https://form.maxforms.com/relcontact?')
        ->and($rows['Report a bug'])->toStartWith('https://form.maxforms.com/relbug?')
        ->and($rows['Suggest a feature'])->toStartWith('https://form.maxforms.com/relfeature?');
});

it('separates account, support, and logout actions into distinct menu groups', function (): void {
    config([
        'relaticle.features.support_menu' => true,
        'support.forms.contact' => 'https://form.maxforms.com/relcontact',
        'support.forms.bug' => null,
        'support.forms.feature' => null,
    ]);

    $groups = array_map(fn (array $group): array => array_column($group, 'name'), supportMenuGroups());

    expect($groups)->toHaveCount(3)
        ->and($groups[0])->toContain('settings')
        ->and($groups[1])->toBe(['support_contact'])
        ->and($groups[2])->toBe(['logout']);
});

it('hides the entire help menu when the support menu feature is disabled', function (): void {
    config([
        'relaticle.features.support_menu' => false,
        'support.forms.contact' => 'https://form.maxforms.com/relcontact',
        'support.forms.bug' => 'https://form.maxforms.com/relbug',
        'support.forms.feature' => 'https://form.maxforms.com/relfeature',
    ]);

    expect(supportMenuRows())->not->toHaveKeys(['Contact / Help', 'Report a bug', 'Suggest a feature']);
});

it('hides a help menu item whose form url is not configured', function (): void {
    config([
        'relaticle.features.support_menu' => true,
        'support.forms.contact' => 'https://form.maxforms.com/relcontact',
        'support.forms.bug' => null,
        'support.forms.feature' => null,
    ]);

    expect(supportMenuRows())->toHaveKey('Contact / Help')
        ->not->toHaveKeys(['Report a bug', 'Suggest a feature']);
});

it('prefills the signed-in user and workspace context into the form url', function (): void {
    config([
        'relaticle.features.support_menu' => true,
        'support.forms.contact' => 'https://form.maxforms.com/relcontact',
    ]);

    expect(supportMenuRows()['Contact / Help'])
        ->toContain('user_email='.urlencode('jordan@example.com'))
        ->toContain('workspace_id='.$this->workspace->getKey());
});

it('returns null for an unconfigured support form so the item is hidden', function (): void {
    config(['support.forms.feature' => null]);

    expect(resolve(SupportForms::class)->publicUrl(SupportFormType::Feature))->toBeNull();
});
