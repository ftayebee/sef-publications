<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateAdmin extends Command
{
    protected $signature = 'examcare:create-admin {email : Email address of the administrator} {--name= : Display name}';

    protected $description = 'Create an administrator account (or promote an existing account) with a password entered interactively';

    public function handle(): int
    {
        $email = strtolower($this->argument('email'));
        $user = User::firstOrNew(['email' => $email]);

        if (! $user->exists) {
            $password = $this->secret('Password for the new administrator');

            $validator = Validator::make(
                ['email' => $email, 'password' => $password],
                ['email' => ['required', 'email'], 'password' => ['required', Password::defaults()]],
            );

            if ($validator->fails()) {
                $this->error($validator->errors()->first());

                return self::FAILURE;
            }

            $user->fill(['name' => $this->option('name') ?: 'Administrator', 'password' => $password]);
            $user->email_verified_at = now();
        }

        $user->role = UserRole::Admin;
        $user->is_active = true;
        $user->save();

        $this->info("{$email} is now an active administrator.");

        return self::SUCCESS;
    }
}
