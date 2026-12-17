<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('businesses', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('name', 150);
            $table->string('acronym', 30)->unique();
            $table->string('domain', 255)->unique();
            $table->string('database', 63)->nullable()->unique(); // PostgreSQL names max 63 chars
            $table->string('status', 20)->default('provisioning');
            $table->string('owner_email', 255);
            $table->text('provisioning_error')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();
        });

        DB::statement("ALTER TABLE businesses ADD CONSTRAINT businesses_status_check
            CHECK (status IN ('provisioning', 'active', 'suspended', 'failed'))");

        DB::statement("ALTER TABLE businesses ADD CONSTRAINT businesses_acronym_check
            CHECK (acronym ~ '^[a-z0-9]+$')");

        DB::statement("ALTER TABLE businesses ADD CONSTRAINT businesses_active_has_database_check
            CHECK (status <> 'active' OR database IS NOT NULL)");
    }

    public function down(): void
    {
        Schema::dropIfExists('businesses');
    }
};
