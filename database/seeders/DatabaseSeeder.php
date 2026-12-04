<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            CategoriaSeeder::class,
            ProductoSeeder::class,
            OfertaSeeder::class,
            CuponSeeder::class,
            ZonaSeeder::class,  //  agregamos el seeder de zonas para que se ejecute al correr php artisan db:seed
            RolSeeder::class,
            UsuarioSeeder::class,
        ]);
    }
}