<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddMpesaFieldsToPaymentsTable extends Migration
{
    public function up()
    {
        // Only add columns if they don't already exist
        if (!Schema::hasColumn('payments', 'checkout_request_id') ||
            !Schema::hasColumn('payments', 'merchant_request_id')) {
            Schema::table('payments', function (Blueprint $table) {
                if (!Schema::hasColumn('payments', 'checkout_request_id')) {
                    $table->string('checkout_request_id')->nullable();
                }
                if (!Schema::hasColumn('payments', 'merchant_request_id')) {
                    $table->string('merchant_request_id')->nullable();
                }
            });
        }
    }

    public function down()
    {
        // Drop only if they exist
        Schema::table('payments', function (Blueprint $table) {
            if (Schema::hasColumn('payments', 'merchant_request_id')) {
                $table->dropColumn('merchant_request_id');
            }
            if (Schema::hasColumn('payments', 'checkout_request_id')) {
                $table->dropColumn('checkout_request_id');
            }
        });
    }
}
