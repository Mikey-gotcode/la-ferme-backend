<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->onDelete('cascade');
            $table->string('ticket_number')->unique();
            $table->string('ticket_code')->unique();     // new unique short code e.g. TKTABC1234
            $table->longText('qr_code')->nullable();      // stores raw base64 (no data: prefix)
            $table->decimal('price', 10, 2)->default(0);
            $table->string('status')->default('unused');  // e.g. unused, used, pending, cancelled
            $table->string('phone_number')->nullable();
            $table->boolean('is_paid')->default(false);
            $table->timestamp('purchased_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tickets');
    }
};
