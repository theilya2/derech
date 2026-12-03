<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\PhoneNumber;
use Illuminate\Console\Command;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class CreateAdmin extends Command
{
    protected $signature = 'admin:create {--phone=} {--email=} {--name=} {--password=}';

    protected $description = 'Create or promote an admin who can log in to /admin';

    public function handle(): int
    {
        $phone = PhoneNumber::normalize($this->option('phone') ?? text('טלפון נייד', required: true));
        if (! $phone) {
            $this->error('Invalid Israeli mobile number.');

            return self::FAILURE;
        }

        $email = $this->option('email') ?? text('Email for admin login', required: true);
        $name = $this->option('name') ?? text('Name', default: 'מנהל');
        $pass = $this->option('password') ?? password('Password (min 10 chars)', required: true, validate: fn ($v) => strlen($v) < 10 ? 'At least 10 characters' : null);

        $user = User::updateOrCreate(['phone' => $phone], [
            'name' => $name,
            'email' => $email,
            'password' => $pass,
            'role' => UserRole::Admin,
        ]);

        $this->info("Admin ready: {$user->email} (log in at /admin)");

        return self::SUCCESS;
    }
}
