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
        Schema::table('product_variants', function (Blueprint $table) {
            $table->unique(['id', 'vendor_id']);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedBigInteger('product_variant_id')->nullable()->after('product_id');

            $table->foreign(['product_variant_id', 'vendor_id'])
                ->references(['id', 'vendor_id'])
                ->on('product_variants')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropForeign(['product_variant_id', 'vendor_id']);
            $table->dropColumn('product_variant_id');
        });

        Schema::table('product_variants', function (Blueprint $table) {
            $table->dropUnique(['id', 'vendor_id']);
        });
    }
};
