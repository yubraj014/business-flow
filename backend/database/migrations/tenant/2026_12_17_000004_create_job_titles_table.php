<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_titles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('description')->nullable();
            $table->boolean('is_driver')->default(false); // ACC-02: staff with this title can be assigned deliveries
            $table->timestampsTz();
        });

        DB::statement('ALTER TABLE job_titles ALTER COLUMN name TYPE citext');
    }

    public function down(): void
    {
        Schema::dropIfExists('job_titles');
    }
};
