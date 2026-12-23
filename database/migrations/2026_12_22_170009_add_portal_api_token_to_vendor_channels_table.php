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
        Schema::table('vendor_channels', function (Blueprint $table) {
            $table->text('portal_api_token')->nullable()->after('portal_vendor_reference');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('vendor_channels', function (Blueprint $table) {
            $table->dropColumn('portal_api_token');
        });
    }
};
