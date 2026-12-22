<?php

namespace Database\Seeders;

use App\Demo\DemoCases;
use App\Webhooks\Destinations\SimulatedStore;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Fills the panel with one notice of each kind. */
    public function run(DemoCases $cases): void
    {
        SimulatedStore::turn(false);
        $cases->send('ok');
        SimulatedStore::turn(true);

        foreach (DemoCases::NAMES as $case) {
            $cases->send($case);
        }
    }
}
