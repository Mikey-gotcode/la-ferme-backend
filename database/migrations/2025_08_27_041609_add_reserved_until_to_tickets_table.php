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
        // only add if not present
        if (!Schema::hasColumn('tickets', 'reserved_until')) {
            Schema::table('tickets', function (Blueprint $table) {
                // If 'status' exists, place reserved_until after it.
                // Else if 'price' exists, place after price.
                // Otherwise add without 'after' to avoid SQL errors.
                if (Schema::hasColumn('tickets', 'status')) {
                    $table->timestamp('reserved_until')->nullable()->after('status');
                } elseif (Schema::hasColumn('tickets', 'price')) {
                    $table->timestamp('reserved_until')->nullable()->after('price');
                } else {
                    $table->timestamp('reserved_until')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tickets', 'reserved_until')) {
            Schema::table('tickets', function (Blueprint $table) {
                $table->dropColumn('reserved_until');
            });
        }
    }
};
