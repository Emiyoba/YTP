<?php

namespace App\Modules\Identity\Console;

use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Identity\Models\Role;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Creates the first super administrator interactively, so no administrator
 * credentials ever live in code, seeders or Git.
 *
 *   docker compose exec api php artisan ytp:create-super-admin
 */
class CreateSuperAdmin extends Command
{
    protected $signature = 'ytp:create-super-admin';

    protected $description = 'Create a super administrator account (interactive; password is never echoed)';

    public function handle(AuditLogger $audit): int
    {
        if (! Role::where('slug', 'super_admin')->exists()) {
            $this->error('Roles are not seeded. Run: php artisan db:seed --class=RbacSeeder');

            return self::FAILURE;
        }

        $input = [
            'first_name' => $this->ask('First name'),
            'last_name' => $this->ask('Last name'),
            'email' => mb_strtolower(trim((string) $this->ask('Email address'))),
            'password' => $this->secret('Password (min. 12 characters)'),
        ];
        $input['password_confirmation'] = $this->secret('Confirm password');

        $validator = Validator::make($input, [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(12)],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $user = DB::transaction(function () use ($input, $audit) {
            $user = new User([
                'first_name' => $input['first_name'],
                'last_name' => $input['last_name'],
                'email' => $input['email'],
                'password' => $input['password'],
            ]);
            // Created by the machine owner on the command line: email is trusted.
            $user->email_verified_at = now();
            $user->save();
            $user->roles()->attach(Role::where('slug', 'super_admin')->value('id'));

            $audit->record('admin.super_admin_created', null, $user, null, ['roles' => ['super_admin']], ['via' => 'console']);

            return $user;
        });

        $this->info("Super administrator created: {$user->email}");

        return self::SUCCESS;
    }
}
