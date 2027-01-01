<?php

declare(strict_types=1);

use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Support\Locales;
use App\Web\Records\Presenters\RecordCells;
use App\Web\Records\Presenters\RecordPageDetails;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Support\Facades\Date;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\SystemAdmin\Filament\Resources\UserResource\Pages\ListUsers;
use Relaticle\SystemAdmin\Models\SystemAdministrator;

mutates(RecordCells::class, RecordPageDetails::class);

function knownInstant(): CarbonImmutable
{
    return Date::parse('2026-08-18 23:30:00', 'UTC');
}

function actAsTokyoUser(string $locale = 'en'): User
{
    $user = User::factory()->withWorkspace()->create(['timezone' => 'Asia/Tokyo', 'locale' => $locale]);

    test()->actingAs($user);

    return $user;
}

function timezoneListCell(User $user, string $records, string $column, string $id): array
{
    $rows = test()->get(route("app.{$records}.index", $user->currentWorkspace).'?page=1')->assertOk()->inertiaProps('rows.data');

    return collect($rows)->firstWhere('id', $id)['cells'][$column];
}

it('resolves the timezone to the signed-in user', function (): void {
    actAsTokyoUser();

    expect(FilamentTimezone::get())->toBe('Asia/Tokyo');
});

it('falls back to the app timezone for a user who has not set one', function (): void {
    $user = User::factory()->withWorkspace()->create(['timezone' => null]);
    $this->actingAs($user);

    expect(FilamentTimezone::get())->toBe(config('app.timezone'))
        ->and(FilamentTimezone::get())->toBe('UTC');
});

it('resolves each panel through its own guard, so a customer zone never leaks into sysadmin', function (): void {
    $user = User::factory()->withWorkspace()->create(['timezone' => 'Asia/Tokyo']);
    $this->actingAs($user);

    $this->actingAs(SystemAdministrator::factory()->create(), 'sysadmin');
    Filament::setCurrentPanel(Filament::getPanel('sysadmin'));

    expect(FilamentTimezone::get())->toBe('UTC');
});

it('renders a datetime day first for a german reader', function (): void {
    $user = actAsTokyoUser('de');
    $task = Task::factory()->for($user->currentWorkspace)->create(['custom_attributes' => ['due_date' => knownInstant()->toDateTimeString()]]);

    expect(timezoneListCell($user, 'tasks', 'custom_attributes.due_date', $task->id)['text'])->toBe('19.08.2026 08:30');
});

it('follows the reader language for custom attribute datetimes', function (): void {
    Locales::apply('de');
    expect(CustomAttributes::dateTimeDisplayFormat())->toBe('d.m.Y H:i');

    Locales::apply('en');
    expect(CustomAttributes::dateTimeDisplayFormat())->toBe('M j, Y H:i');
});

it('labels sysadmin datetimes as utc so an admin never has to assume', function (): void {
    User::factory()->create([
        'name' => 'Timezone Fixture',
        'created_at' => knownInstant(),
        'updated_at' => knownInstant(),
    ]);

    $this->actingAs(SystemAdministrator::factory()->create(), 'sysadmin');
    Filament::setCurrentPanel(Filament::getPanel('sysadmin'));

    livewire(ListUsers::class)
        ->assertSuccessful()
        ->assertSee('Aug 18, 2026 23:30:00 UTC');
});

it('does not ship the timezone detection script to signed-out visitors', function (): void {
    $this->get(route('app.login'))
        ->assertSuccessful()
        ->assertDontSee('resolvedOptions().timeZone', escape: false);
});

it('renders a custom attribute datetime on a record page in the time zone and format of the member', function (): void {
    $user = actAsTokyoUser();
    $workspace = $user->currentWorkspace;
    $field = CustomAttribute::forceCreate([
        'name' => 'Tz Meeting At',
        'code' => 'tz_meeting_at',
        'type' => 'date-time',
        'entity_type' => 'people',
        'tenant_id' => $workspace->getKey(),
        'sort_order' => 97,
        'active' => true,
        'system_defined' => false,
        'settings' => new CustomAttributeSettingsData,
    ]);
    $person = People::factory()->for($workspace)->create(['creator_id' => $user->getKey()]);
    $person->saveCustomAttributeValue($field, knownInstant()->toDateTimeString());

    $fields = $this->get(route('app.people.view', ['workspace' => $workspace, 'record' => $person]))->assertOk()->inertiaProps('details.fields');

    expect(collect($fields)->firstWhere('name', 'custom_attributes.tz_meeting_at')['cell']['text'])->toBe('Aug 19, 2026 08:30');
});

it('formats date-only values in the order of the reader language', function (string $locale, string $format, string $shown): void {
    $user = actAsTokyoUser($locale);
    $opportunity = Opportunity::factory()->for($user->currentWorkspace)->create();
    $opportunity->saveCustomAttributes(['close_date' => '2026-08-19']);

    expect(timezoneListCell($user, 'opportunities', 'custom_attributes.close_date', $opportunity->id)['text'])->toBe($shown);

    Locales::apply($locale);

    expect(CustomAttributes::dateDisplayFormat())->toBe($format);
})->with([
    'en' => ['en', 'M j, Y', 'Aug 19, 2026'],
    'de' => ['de', 'd.m.Y', '19.08.2026'],
    'es' => ['es', 'd/m/Y', '19/08/2026'],
    'fr' => ['fr', 'd/m/Y', '19/08/2026'],
]);
