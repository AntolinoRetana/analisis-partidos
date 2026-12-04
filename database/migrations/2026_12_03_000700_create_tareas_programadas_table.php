<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Cuándo terminó bien cada tarea programada, para ponerse al día sin repetirlas (ponerse-al-dia)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tareas_programadas', function (Blueprint $table) {
            $table->id();
            $table->string('tarea')->unique();
            $table->timestamp('terminada_at')->nullable();
            $table->timestamp('intentada_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tareas_programadas');
    }
};
