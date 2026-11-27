<?php

namespace App\Console\Commands;

use App\Actions\Accounts\DeleteMember;
use App\Auth\AuthenticateLogin;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Staff deleting an account on a member's request. Until the admin tools
 * have a screen for it, run: php artisan fa:delete-member <id|name|email>
 */
class DeleteMemberCommand extends Command
{
    protected $signature = 'fa:delete-member
        {login : The login id, account name or email}
        {--force : Skip the confirmation question}';

    protected $description = 'Turn an account into a "Deleted member": remove its personal data, keep its characters and posts';

    public function handle(DeleteMember $delete): int
    {
        $identifier = (string) $this->argument('login');
        $user = ctype_digit($identifier) ? User::find((int) $identifier) : AuthenticateLogin::findLogin($identifier);

        if (! $user) {
            $this->components->error('No login matches that id, name or email.');

            return self::FAILURE;
        }

        if ($user->isDeletedMember()) {
            $this->components->info("Login #{$user->id} is already a deleted member.");

            return self::SUCCESS;
        }

        $characters = $user->characters()->count();
        $this->components->twoColumnDetail('Login', "#{$user->id} {$user->name}");
        $this->components->twoColumnDetail('Characters kept', (string) $characters);

        if (! $this->option('force') && ! $this->confirm('Remove all personal data from this login? This cannot be undone.')) {
            $this->components->warn('Nothing changed.');

            return self::FAILURE;
        }

        $delete->handle($user);

        $this->components->info("Login #{$user->id} is now \"".DeleteMember::DISPLAY_NAME."\"; its {$characters} character(s) stay.");

        return self::SUCCESS;
    }
}
