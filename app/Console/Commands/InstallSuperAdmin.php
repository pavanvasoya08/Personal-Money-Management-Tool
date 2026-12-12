<?php

namespace App\Console\Commands;

use App\Enums\UserType;
use App\Models\User;
use App\Services\Accounts\AccountProvisioner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * Creates the single Super Admin once, at installation (D-05, U-8, N-4). There is no screen or route for this.
 * No password is set or shown: the Super Admin receives the welcome email and sets their own password.
 * Refuses to run when a Super Admin exists; the database also rejects a second one.
 */
class InstallSuperAdmin extends Command
{
    protected $signature = 'pmm:install-super-admin {--name= : Full name} {--email= : Sign-in email address}';

    protected $description = 'Create the single Super Admin account (installation only; refuses if one exists)';

    public function handle(AccountProvisioner $provisioner): int
    {
        if (User::query()->where('user_type', UserType::SuperAdmin->value)->exists()) {
            $this->error('A Super Admin already exists. Exactly one Super Admin is allowed; this command will not create another.');

            return self::FAILURE;
        }

        $details = [
            'full_name' => (string) ($this->option('name') ?: $this->ask('Full name')),
            'email' => strtolower(trim((string) ($this->option('email') ?: $this->ask('Sign-in email address')))),
        ];

        $validator = Validator::make($details, [
            'full_name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:191', 'unique:users,email'],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        if (! $this->confirm("Create the Super Admin account for {$details['email']}?", true)) {
            return self::FAILURE;
        }

        $user = $provisioner->createSuperAdmin($details);

        $this->info("Super Admin {$user->reference} created.");
        $this->line('A welcome email with a single-use link to set the password has been sent to '.$user->email.'.');
        $this->line('Locally (MAIL_MAILER=log) the email is written to storage/logs/mail-preview.log.');

        return self::SUCCESS;
    }
}
