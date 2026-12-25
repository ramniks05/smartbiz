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
        Schema::table('whatsapp_outbound_messages', function (Blueprint $table) {
            $table->foreignId('order_id')->nullable()->after('inbound_event_id')->constrained()->nullOnDelete();
        });

        Schema::table('whatsapp_inbound_events', function (Blueprint $table) {
            $table->foreignId('order_id')->nullable()->after('vendor_id')->constrained()->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('whatsapp_inbound_events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('order_id');
        });

        Schema::table('whatsapp_outbound_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('order_id');
        });
    }
};
