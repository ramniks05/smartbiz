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
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedInteger('order_number');
            $table->string('status', 20);
            $table->string('fulfilment', 20);
            $table->string('payment_method', 20);
            $table->string('customer_name');
            $table->string('customer_phone_number', 20);
            $table->text('delivery_address')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedInteger('subtotal_paise');
            $table->unsignedInteger('delivery_fee_paise');
            $table->unsignedInteger('total_paise');
            $table->timestamp('placed_at');
            $table->timestamp('status_changed_at')->nullable();
            $table->timestamps();

            $table->unique(['vendor_id', 'order_number']);
            $table->unique(['id', 'vendor_id']);
            $table->index(['vendor_id', 'status']);

            $table->foreign(['customer_id', 'vendor_id'])
                ->references(['id', 'vendor_id'])
                ->on('customers');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
