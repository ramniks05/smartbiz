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
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->string('phone_number', 20);
            $table->string('name')->nullable();
            $table->text('last_delivery_address')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamp('order_link_sent_at')->nullable();
            $table->timestamps();

            $table->unique(['vendor_id', 'phone_number']);
            $table->unique(['id', 'vendor_id']);
            $table->index(['phone_number', 'last_message_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
