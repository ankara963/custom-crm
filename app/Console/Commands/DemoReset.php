<?php

namespace App\Console\Commands;

use App\Support\DemoDataset;
use Illuminate\Console\Command;

class DemoReset extends Command
{
    protected $signature = 'demo:reset {--target= : Enter leviosa-demo to restore the local samples}';

    protected $description = 'Restore the isolated Leviosa demo records and clear private demo views';

    public function handle(DemoDataset $dataset): int
    {
        if ($this->option('target') !== DemoDataset::TARGET) {
            $this->error('Refusing to reset without --target=leviosa-demo.');

            return self::FAILURE;
        }
        $dataset->reset();
        $this->info('Demo records restored. Staff credentials were preserved.');

        return self::SUCCESS;
    }
}
