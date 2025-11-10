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
            $table->string('region');
            $table->string('country');
            $table->string('item_type');
            $table->string('sales_channel');
            $table->char('order_priority', 1);
            $table->date('order_date')->nullable();
            $table->unsignedBigInteger('order_id')->unique();
            $table->date('ship_date')->nullable();
            $table->unsignedInteger('units_sold');
            $table->decimal('unit_price', 12, 2);
            $table->decimal('unit_cost', 12, 2);
            $table->decimal('total_revenue', 18, 2);
            $table->decimal('total_cost', 18, 2);
            $table->decimal('total_profit', 18, 2);
            $table->timestamps();

            $table->index('order_date');
            $table->index('country');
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
