<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Filament\Commands\MakeUserCommand;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Model;
use Relaticle\SystemAdmin\Enums\SystemAdministratorRole;
use Relaticle\SystemAdmin\Models\SystemAdministrator;

use function Laravel\Prompts\select;

/**
 * Creates the first user of a self-hosted install, as the guide says. The app is no Filament panel,
 * so only a system administrator goes through Filament's own command.
 */
final class MakeFilamentUserCommand extends MakeUserCommand
{
    private const string APP = 'app';

    private const array PANELS = [self::APP, 'sysadmin'];

    #[\Override]
    public function handle(): int
    {
        // Filament falls back to the only panel it has, which would make a mistyped name a system administrator.
        if (! in_array($this->option('panel'), self::PANELS, true)) {
            $this->input->setOption('panel', $this->input->isInteractive()
                ? select('Which panel would you like to create this user in?', self::PANELS, default: self::APP)
                : self::APP);
        }

        if (! $this->isForApp()) {
            return parent::handle();
        }

        $this->options = $this->options();

        $user = $this->createUser();

        $this->components->info("Success! {$user->getAttribute('email')} may now log in at ".route('app.login'));

        return self::SUCCESS;
    }

    #[\Override]
    protected function getUserModel(): string
    {
        return $this->isForApp() ? User::class : parent::getUserModel();
    }

    #[\Override]
    protected function getUserData(): array
    {
        $data = parent::getUserData();

        if (is_a($this->getUserModel(), SystemAdministrator::class, allow_string: true)) {
            $data['role'] = SystemAdministratorRole::SuperAdministrator;
        }

        return $data;
    }

    #[\Override]
    protected function createUser(): Model&Authenticatable
    {
        $user = parent::createUser();

        if ($user instanceof MustVerifyEmail && ! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
        }

        return $user;
    }

    private function isForApp(): bool
    {
        return $this->option('panel') === self::APP;
    }
}
