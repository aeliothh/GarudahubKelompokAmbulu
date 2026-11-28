<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Membuat tabel ratings.
     */
    public function up(): void
    {
        Schema::create('ratings', function (Blueprint $table) {
            $table->id();

            // Proyek yang mendapatkan rating
            $table->foreignId('project_id')
                ->constrained('projects')
                ->cascadeOnDelete();

            // Klien yang memberikan rating
            $table->foreignId('client_id')
                ->constrained('users')
                ->cascadeOnDelete();

            // Developer yang menerima rating
            $table->foreignId('developer_id')
                ->constrained('users')
                ->cascadeOnDelete();

            // Nilai rating dari 1 sampai 5
            $table->unsignedTinyInteger('rating');

            // Ulasan dari klien (opsional)
            $table->text('review')->nullable();

            $table->timestamps();

            // Satu proyek hanya boleh memiliki satu rating
            $table->unique('project_id', 'ratings_project_id_unique');
        });
    }

    /**
     * Menghapus tabel ratings saat rollback.
     */
    public function down(): void
    {
        Schema::dropIfExists('ratings');
    }
};
