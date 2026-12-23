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
        Schema::create('whatsapp_inbound_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_type', 20);
            $table->string('whatsapp_message_id')->nullable();
            $table->string('receiving_phone_number_id', 64)->nullable();
            $table->string('sender_phone_number', 20)->nullable();
            $table->string('sender_name')->nullable();
            $table->string('portal_contact_uid', 64)->nullable();
            $table->string('replied_to_message_id')->nullable();
            $table->text('body')->nullable();
            $table->string('interactive_reply_id')->nullable();
            $table->jsonb('media')->nullable();
            $table->string('delivery_status', 20)->nullable();
            $table->jsonb('payload');
            $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete();
            $table->string('channel_type', 20)->nullable();
            $table->string('sender_role', 20)->nullable();
            $table->string('routing_outcome', 40)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['sender_phone_number', 'created_at']);
            $table->index(['vendor_id', 'created_at']);
        });

        DB::statement("CREATE UNIQUE INDEX whatsapp_inbound_events_message_id_unique ON whatsapp_inbound_events (whatsapp_message_id) WHERE event_type = 'message'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('whatsapp_inbound_events');
    }
};
