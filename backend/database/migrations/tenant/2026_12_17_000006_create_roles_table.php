<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            $table->string('description')->nullable();
            $table->boolean('is_system')->default(false); // seeded roles like Admin can't be deleted (ACC-12)
            $table->timestampsTz();
        });

        // "Admin" and "admin" must count as the same role name
        DB::statement('ALTER TABLE roles ALTER COLUMN name TYPE citext');
    }

    public function down(): void
    {
        Schema::dropIfExists('roles');
    }
};
