<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up()
{
    Schema::table('payments', function (Blueprint $table) {
        $table->string('customer_name')->nullable()->after('amount');
        $table->string('customer_email')->nullable()->after('customer_name');
        $table->json('meta')->nullable()->after('customer_email');
    });
}

public function down()
{
    Schema::table('payments', function (Blueprint $table) {
        $table->dropColumn(['customer_name', 'customer_email', 'meta']);
    });
}

};
