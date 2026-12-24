<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // When Zrzur Bot was told of the note, and of its good end.
        Schema::table('newsx_notes', function (Blueprint $table): void {
            $table->dateTime('rung_at')->nullable();
            $table->dateTime('rung_back_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('newsx_notes', fn (Blueprint $table) => $table->dropColumn(['rung_at', 'rung_back_at']));
    }
};
