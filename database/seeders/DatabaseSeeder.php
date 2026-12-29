<?php

namespace Database\Seeders;

use App\Support\DemoDataset;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(DemoDataset $dataset): void
    {
        $dataset->seed();
    }
}
