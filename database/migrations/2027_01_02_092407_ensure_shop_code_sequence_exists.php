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
        if (! Schema::hasTable('sequences')) {
            Schema::create('sequences', function (Blueprint $table) {
                $table->string('name', 50)->primary();
                $table->unsignedBigInteger('next_value');
            });
        }

        if (DB::table('sequences')->where('name', 'vendor_shop_number')->exists()) {
            return;
        }

        $highestShopNumber = 1000;

        if (Schema::hasTable('vendors')) {
            $prefix = (string) config('smartbiz.shop_code_prefix', 'DC');

            foreach (DB::table('vendors')->pluck('shop_code') as $shopCode) {
                if (preg_match('/^'.preg_quote($prefix, '/').'(\d+)$/', (string) $shopCode, $matches) === 1) {
                    $highestShopNumber = max($highestShopNumber, (int) $matches[1]);
                }
            }
        }

        DB::table('sequences')->insert([
            'name' => 'vendor_shop_number',
            'next_value' => $highestShopNumber + 1,
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // The original vendors migration already owns this table.
    }
};
