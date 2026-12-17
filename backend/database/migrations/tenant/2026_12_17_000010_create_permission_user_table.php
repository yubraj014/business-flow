<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permission_user', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('permission_id')->index()->constrained()->cascadeOnDelete();
            $table->string('type', 10); // grant or revoke
            $table->foreignId('granted_by_user_id')->nullable()->index()->constrained('users')->nullOnDelete();
            $table->string('reason')->nullable(); // ACC-17
            $table->timestampTz('created_at')->useCurrent();
            // ACC-15: one row per user + permission, so never both granted and revoked
            $table->primary(['user_id', 'permission_id']);
        });

        DB::statement("ALTER TABLE permission_user ADD CONSTRAINT permission_user_type_check CHECK (type IN ('grant', 'revoke'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('permission_user');
    }
};
