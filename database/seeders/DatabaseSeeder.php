<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Existing users are never reset by a seed. Fresh installations require
        // an explicitly chosen administrator instead of published demo accounts.
        if (!User::exists()) {
            $email = env('BOOTSTRAP_ADMIN_EMAIL');
            $password = env('BOOTSTRAP_ADMIN_PASSWORD');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen((string) $password) < 16 || $password === 'password') {
                throw new \RuntimeException('Set BOOTSTRAP_ADMIN_EMAIL and a BOOTSTRAP_ADMIN_PASSWORD of at least 16 characters before seeding a fresh database.');
            }
            User::create([
                'name' => 'Administrator',
                'email' => $email,
                'password' => Hash::make($password),
                'role' => 'superadmin',
            ]);
        }

        // Seed categories, brands, sub-categories, and products
        // $this->call([
        //     CategorySeeder::class,
        //     BrandSeeder::class,
        //     SubCategorySeeder::class,
        //     ProductsSeeder::class,
        //     WarehouseSeeder::class,
        //     PublicProductSeeder::class,
        // ]);

        // Seed CMS content
        $this->call([
            CarouselSlideSeeder::class,
            SolutionSeeder::class,
            ProjectSeeder::class,
            ManagedServicesProjectSeeder::class,
            ContactInfoSeeder::class,
        ]);
    }
}
