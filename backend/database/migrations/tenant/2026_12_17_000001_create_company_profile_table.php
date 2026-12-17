<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_profile', function (Blueprint $table) {
            $table->id();
            $table->string('legal_name', 150);
            $table->string('trading_name', 150)->nullable();
            $table->string('gst_number', 20)->nullable();
            $table->string('nzbn', 13)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('address_line1')->nullable();
            $table->string('address_line2')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('postcode', 10)->nullable();
            $table->char('country', 2)->default('NZ');
            $table->string('logo_path')->nullable();
            $table->boolean('prices_include_gst')->default(true);
            $table->decimal('default_gst_rate', 5, 2)->default(15.00);
            $table->smallInteger('invoice_due_days')->default(0);
            $table->smallInteger('return_window_days')->default(30);
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_profile');
    }
};
