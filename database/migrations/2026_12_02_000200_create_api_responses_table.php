<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Respuestas ya descargadas, para no volver a pedirlas
        Schema::create('api_responses', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('payload');
            $table->dateTime('fetched_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_responses');
    }
};
