<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            if (!Schema::hasColumn('tickets', 'sold_at')) {
                $table->timestamp('sold_at')->nullable()->after('reserved_until');
            }
            if (!Schema::hasColumn('tickets', 'qr_path')) {
                $table->string('qr_path')->nullable()->after('sold_at');
            }
            if (!Schema::hasColumn('tickets', 'payload')) {
                $table->json('payload')->nullable()->after('qr_path');
            }
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            if (Schema::hasColumn('tickets', 'sold_at')) {
                $table->dropColumn('sold_at');
            }
            if (Schema::hasColumn('tickets', 'qr_path')) {
                $table->dropColumn('qr_path');
            }
            if (Schema::hasColumn('tickets', 'payload')) {
                $table->dropColumn('payload');
            }
        });
    }
};
