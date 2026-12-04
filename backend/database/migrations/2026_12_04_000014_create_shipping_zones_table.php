<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipping_zones', function (Blueprint $table): void {
            $table->id();
            $table->string('governorate', 120);
            $table->string('area', 160);
            $table->unsignedBigInteger('fee_piastres');
            $table->unsignedBigInteger('free_shipping_threshold_piastres')->nullable();
            $table->unsignedTinyInteger('estimated_days')->default(3);
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['governorate', 'area']);
            $table->index(['governorate', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipping_zones');
    }
};
