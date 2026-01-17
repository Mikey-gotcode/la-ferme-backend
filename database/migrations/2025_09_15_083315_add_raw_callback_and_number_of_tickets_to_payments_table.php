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
        Schema::table('payments', function (Blueprint $table) {
            // Store the full raw JSON callback from Mpesa
            $table->json('raw_callback')->nullable()->after('status');

            // Store how many tickets were generated from this payment
            $table->unsignedInteger('number_of_tickets')->default(1)->after('raw_callback');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn(['raw_callback', 'number_of_tickets']);
        });
    }
};
