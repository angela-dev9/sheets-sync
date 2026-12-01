<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class MakeAdminCommand extends Command
{
    protected $signature = 'sheets:admin {email} {--password= : Leave empty to generate one} {--name=Admin}';

    protected $description = 'Create or reset a UI user';

    public function handle(): int
    {
        $password = $this->option('password') ?: Str::password(16, symbols: false);

        User::updateOrCreate(['email' => $this->argument('email')], [
            'name' => $this->option('name'),
            'password' => Hash::make($password),
        ]);

        $this->components->info('User saved.');
        $this->components->twoColumnDetail('E-mail', $this->argument('email'));
        $this->components->twoColumnDetail('Password', $this->option('password') ? '(as provided)' : $password);

        return self::SUCCESS;
    }
}
