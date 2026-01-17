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
    Schema::create('google_tokens', function (Blueprint $table) {
        $table->id();
        $table->string('access_token', 2048);
        $table->string('refresh_token', 2048)->nullable();
        $table->integer('expires_in')->nullable();
        $table->timestamp('created_at_token')->nullable();
        $table->timestamps();
    });
}


    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('google_tokens');
    }
};
