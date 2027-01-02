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
        if (! Schema::hasColumn('order_items', 'product_variant_id')) {
            Schema::table('order_items', function (Blueprint $table) {
                $table->unsignedBigInteger('product_variant_id')->nullable()->after('product_id');
            });
        }

        if ($this->orderItemsHaveVariantForeignKey()) {
            return;
        }

        Schema::table('order_items', function (Blueprint $table) {
            $table->foreign('product_variant_id')
                ->references('id')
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
            foreach (Schema::getForeignKeys('order_items') as $foreignKey) {
                if (in_array('product_variant_id', $foreignKey['columns'], true)) {
                    $table->dropForeign($foreignKey['name']);
                }
            }

            if (Schema::hasColumn('order_items', 'product_variant_id')) {
                $table->dropColumn('product_variant_id');
            }
        });

        if (Schema::hasIndex('product_variants', 'product_variants_id_vendor_id_unique')) {
            Schema::table('product_variants', function (Blueprint $table) {
                $table->dropUnique(['id', 'vendor_id']);
            });
        }
    }

    private function orderItemsHaveVariantForeignKey(): bool
    {
        foreach (Schema::getForeignKeys('order_items') as $foreignKey) {
            if (in_array('product_variant_id', $foreignKey['columns'], true)) {
                return true;
            }
        }

        return false;
    }
};
