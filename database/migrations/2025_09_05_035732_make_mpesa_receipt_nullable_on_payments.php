<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class MakeMpesaReceiptNullableOnPayments extends Migration
{
    public function up()
    {
        Schema::table('payments', function (Blueprint $table) {
            // adjust type to whatever you originally had; the important part is ->nullable()
            $table->string('mpesa_receipt_number')->nullable()->change();
        });
    }

    public function down()
    {
        Schema::table('payments', function (Blueprint $table) {
            // make it non-nullable again if you rollback — set default empty string for safety
            $table->string('mpesa_receipt_number')->default('')->change();
        });
    }
}
