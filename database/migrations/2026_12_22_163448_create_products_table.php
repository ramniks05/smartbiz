<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('catalog_category_id')->nullable();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedInteger('price_paise');
            $table->string('status', 20);
            $table->jsonb('properties')->default('{}');
            $table->string('image_path')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['vendor_id', 'status']);
            $table->unique(['id', 'vendor_id']);

            $table->foreign(['catalog_category_id', 'vendor_id'])
                ->references(['id', 'vendor_id'])
                ->on('catalog_categories');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
