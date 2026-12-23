<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('sequences', function (Blueprint $table) {
            $table->string('name', 50)->primary();
            $table->unsignedBigInteger('next_value');
        });

        DB::table('sequences')->insert(['name' => 'vendor_shop_number', 'next_value' => 1001]);

        Schema::create('vendors', function (Blueprint $table) {
            $table->id();
            $table->string('shop_code', 20)->unique();
            $table->string('business_name');
            $table->foreignId('business_type_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('template_version');
            $table->string('owner_name');
            $table->string('contact_phone', 20);
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('state', 100)->nullable();
            $table->string('pincode', 10)->nullable();
            $table->string('timezone', 50)->default('Asia/Kolkata');
            $table->char('currency', 3)->default('INR');
            $table->string('status', 20)->index();
            $table->boolean('is_accepting_orders')->default(true);
            $table->jsonb('settings');
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vendors');
        Schema::dropIfExists('sequences');
    }
};
