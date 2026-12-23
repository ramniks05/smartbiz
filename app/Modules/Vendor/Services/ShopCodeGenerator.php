<?php

namespace App\Modules\Vendor\Services;

use Illuminate\Support\Facades\DB;

/**
 * Issues unique public shop codes (DC1001, DC1002, ...) from a PostgreSQL
 * sequence, which stays race-free under concurrent vendor registration.
 */
class ShopCodeGenerator
{
    public function next(): string
    {
        $number = DB::selectOne("select nextval('vendor_shop_number_seq') as number")->number;

        return config('smartbiz.shop_code_prefix').$number;
    }
}
