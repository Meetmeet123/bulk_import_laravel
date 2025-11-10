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
        Schema::table('order_imports', function (Blueprint $table) {
            $table->string('strategy')
                ->default('load_data_infile')
                ->after('status');

            $table->json('duplicate_samples')
                ->nullable()
                ->after('failed_rows');

            $table->json('failed_samples')
                ->nullable()
                ->after('duplicate_samples');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('order_imports', function (Blueprint $table) {
            $table->dropColumn(['strategy', 'duplicate_samples', 'failed_samples']);
        });
    }
};
