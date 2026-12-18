<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Log serah-terima: satu klaim yang disetujui hanya punya satu catatan serah-terima.
     * Foto hasil serah-terima (opsional) diunggah petugas sebagai bukti.
     */
    public function up(): void
    {
        Schema::create('serah_terima', function (Blueprint $table) {
            $table->id();
            $table->foreignId('klaim_id')->unique()->constrained('klaim')->cascadeOnDelete();
            $table->foreignId('laporan_id')->constrained('laporan')->cascadeOnDelete();
            $table->foreignId('petugas_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('nama_penerima', 100);
            $table->boolean('identitas_dicek')->default(false);
            $table->string('foto')->nullable();
            $table->text('catatan')->nullable();
            $table->timestamp('diserahkan_pada')->useCurrent();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('serah_terima');
    }
};
