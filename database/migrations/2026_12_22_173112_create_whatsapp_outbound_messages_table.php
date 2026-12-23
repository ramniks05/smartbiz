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
        Schema::create('whatsapp_outbound_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('inbound_event_id')->nullable()->constrained('whatsapp_inbound_events')->nullOnDelete();
            $table->string('recipient_phone_number', 20);
            $table->text('body');
            $table->string('whatsapp_message_id')->nullable()->unique();
            $table->string('delivery_status', 20);
            $table->string('failed_reason')->nullable();
            $table->timestamps();

            $table->index(['recipient_phone_number', 'created_at'], 'wa_outbound_recipient_created_at_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('whatsapp_outbound_messages');
    }
};
