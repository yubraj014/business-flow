<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            // ACC-04: a user is always one staff member, and a staff member has at most one user
            $table->foreignId('staff_id')->unique()->constrained('staff')->restrictOnDelete();
            // ACC-05: exactly one role
            $table->foreignId('role_id')->index()->constrained()->restrictOnDelete();
            $table->string('email')->unique();
            $table->string('password')->nullable(); // null until the invitation is accepted (ACC-06)
            $table->timestampTz('email_verified_at')->nullable();
            $table->rememberToken();
            $table->boolean('is_active')->default(true);
            $table->timestampTz('last_login_at')->nullable();
            $table->timestampsTz();
        });

        DB::statement('ALTER TABLE users ALTER COLUMN email TYPE citext');
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
