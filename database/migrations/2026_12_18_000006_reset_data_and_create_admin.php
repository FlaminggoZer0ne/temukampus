<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Migrasi sekali jalan: kosongkan semua data aplikasi lalu buat satu akun admin.
return new class extends Migration
{
    public function up(): void
    {
        Schema::disableForeignKeyConstraints();
        foreach (DB::select('SHOW TABLES') as $row) {
            $table = array_values((array) $row)[0];
            if ($table !== 'migrations') {
                DB::table($table)->truncate();
            }
        }
        Schema::enableForeignKeyConstraints();

        DB::table('users')->insert([
            'nama'       => 'Fidi Ferdiyanto',
            'email'      => 'fidiferdiyanto@student.telkomuniversity.ac.id',
            'password'   => '$2y$10$gE/n2CeW8HsImGaKq7ALieV8Vsgv5ZE.SuJlpzZ8qcQMNnXZDf.5e',
            'role'       => 'admin',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
    }
};
