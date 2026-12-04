<?php

namespace App\\Console\\Commands;

use App\\Models\\User;
use Illuminate\\Console\\Command;
use Illuminate\\Support\\Facades\\Hash;
use Illuminate\\Validation\\ValidationException;

class MakeAdminCommand extends Command
{
    protected $signature = 'matrahak:make-admin
        {email : Admin email address}
        {--name= : Admin display name}
        {--role=super_admin : super_admin, product_manager, order_manager, or customer_support}';

    protected $description = 'Create or promote a MATRAHAK administrator account';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Please provide a valid email address.');
            return self::FAILURE;
        }

        $role = (string) $this->option('role');
        if (! in_array($role, ['super_admin', 'product_manager', 'order_manager', 'customer_support'], true)) {
            $this->error('Invalid admin role.');
            return self::FAILURE;
        }

        $existing = User::query()->where('email', $email)->first();
        $name = (string) ($this->option('name') ?: $existing?->name ?: $this->ask('Admin name'));
        if ($name === '') {
            $this->error('Admin name is required.');
            return self::FAILURE;
        }

        $password = $this->secret('New password (minimum 12 characters)');
        if (! is_string($password) || strlen($password) < 12) {
            $this->error('Password must be at least 12 characters.');
            return self::FAILURE;
        }

        $confirmation = $this->secret('Confirm password');
        if (! is_string($confirmation) || ! hash_equals($password, $confirmation)) {
            $this->error('Passwords do not match.');
            return self::FAILURE;
        }

        $user = $existing ?? new User();
        $user->fill([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'role' => $role,
            'is_active' => true,
        ]);
        $user->save();

        $this->info("Administrator account ready: {$email} ({$role})");
        return self::SUCCESS;
    }
}
