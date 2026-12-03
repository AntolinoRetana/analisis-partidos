<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Campo neutral marcado a mano (null = se decide con las reglas de config/modelo.php)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fixtures', fn (Blueprint $t) => $t->boolean('neutral')->nullable()->after('round'));
    }

    public function down(): void
    {
        Schema::table('fixtures', fn (Blueprint $t) => $t->dropColumn('neutral'));
    }
};
