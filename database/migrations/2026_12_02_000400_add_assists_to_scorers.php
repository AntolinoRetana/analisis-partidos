<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Asistencias: se usarán para el ajuste por bajas
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('scorers', function (Blueprint $t) {
            $t->unsignedSmallInteger('assists')->nullable()->after('goals');
        });
    }

    public function down(): void
    {
        Schema::table('scorers', function (Blueprint $t) {
            $t->dropColumn('assists');
        });
    }
};
