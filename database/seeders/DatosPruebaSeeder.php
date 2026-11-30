<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class DatosPruebaSeeder extends Seeder
{
    public function run(): void
    {
        // Evita duplicar datos si ya hay usuarios
        if (DB::table('users')->exists()) {
            $this->command->warn('Ya hay usuarios, no se carga el dataset.');
            return;
        }

        DB::unprepared(File::get(database_path('seeds/staging_dataset.sql')));
    }
}
