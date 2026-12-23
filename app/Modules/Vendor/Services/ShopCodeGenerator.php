<?php

namespace App\Modules\Vendor\Services;

use Illuminate\Support\Facades\DB;

/**
 * Issues unique public shop codes (DC1001, DC1002, ...) from a counter row
 * locked for update, which stays race-free under concurrent registration
 * on both PostgreSQL and MySQL/MariaDB.
 */
class ShopCodeGenerator
{
    private const SEQUENCE = 'vendor_shop_number';

    public function next(): string
    {
        $number = DB::transaction(function (): int {
            $nextValue = (int) DB::table('sequences')
                ->where('name', self::SEQUENCE)
                ->lockForUpdate()
                ->value('next_value');

            DB::table('sequences')->where('name', self::SEQUENCE)->update(['next_value' => $nextValue + 1]);

            return $nextValue;
        });

        return config('smartbiz.shop_code_prefix').$number;
    }
}
