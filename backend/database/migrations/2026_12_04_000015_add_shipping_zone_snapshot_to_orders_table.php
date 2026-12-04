<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->foreignId('shipping_zone_id')->nullable()->after('city')->constrained('shipping_zones')->nullOnDelete();
            $table->string('shipping_governorate', 120)->nullable()->after('shipping_zone_id');
            $table->string('shipping_area', 160)->nullable()->after('shipping_governorate');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('shipping_zone_id');
            $table->dropColumn(['shipping_governorate', 'shipping_area']);
        });
    }
};
