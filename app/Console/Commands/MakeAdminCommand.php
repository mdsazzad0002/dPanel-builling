<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class MakeAdminCommand extends Command
{
    protected $signature = 'billing:admin {email : Address of a new or existing user}';

    protected $description = 'Create an administrator, or make an existing user one';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $data = ['email' => $email, 'name' => text('Name', required: true), 'password' => password('Password', required: true)];
            $validator = Validator::make($data, [
                'email' => ['required', 'email', 'max:255'],
                'name' => ['required', 'string', 'max:255'],
                'password' => ['required', Password::defaults()],
            ]);
            if ($validator->fails()) {
                foreach ($validator->errors()->all() as $error) {
                    $this->error($error);
                }

                return self::FAILURE;
            }
            $user = new User($data);
            // Whoever runs this has the server, so the address needs no proof.
            $user->email_verified_at = now();
        }

        $user->role = UserRole::Admin;
        $user->save();
        $this->info("{$email} is an administrator.");

        return self::SUCCESS;
    }
}
