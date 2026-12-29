<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\DemoDataset;
use Illuminate\Console\Command;

class DemoPassword extends Command
{
    protected $signature = 'demo:password {account : alex or sam} {--stdin : Read one line from a private pipe}';

    protected $description = 'Set a local sign-in password for a seeded Leviosa demo user';

    public function handle(DemoDataset $dataset): int
    {
        $dataset->assertStorage();
        $account = $this->argument('account');
        $user = User::where('demo_account', $account)->first();
        if (! in_array($account, ['alex', 'sam'], true) || ! $user) {
            $this->error('Select a seeded account, alex or sam. Run php artisan db:seed first.');

            return self::FAILURE;
        }

        if ($this->option('stdin')) {
            if (stream_isatty(STDIN)) {
                $this->error('Use a private pipe with --stdin or omit that flag to enter your password privately.');

                return self::FAILURE;
            }
            $password = rtrim((string) fgets(STDIN), "\r\n");
        } else {
            $password = $this->secret('New local demo password (10 to 72 bytes)', false);
            if (! is_string($password) || $this->secret('Repeat password', false) !== $password) {
                $this->error('Passwords must match.');

                return self::FAILURE;
            }
        }

        if (strlen($password) < 10 || strlen($password) > 72 || trim($password) === '') {
            $this->error('Use a password between 10 and 72 bytes.');

            return self::FAILURE;
        }

        $user->update(['password' => $password]);
        $this->info('Local password set for '.$user->email.'.');

        return self::SUCCESS;
    }
}
