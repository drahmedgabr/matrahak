<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('order_number', 32)->unique();
            $table->string('customer_name', 160);
            $table->string('phone', 30);
            $table->string('email')->nullable();
            $table->string('city', 120);
            $table->string('address', 500);
            $table->string('address_details', 500)->nullable();
            $table->text('customer_notes')->nullable();
            $table->unsignedBigInteger('subtotal_piastres');
            $table->unsignedBigInteger('shipping_piastres')->default(0);
            $table->unsignedBigInteger('total_piastres');
            $table->string('status', 40)->default('pending_confirmation')->index();
            $table->string('payment_method', 40)->default('cash_on_delivery');
            $table->timestamps();
            $table->index(['phone', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
