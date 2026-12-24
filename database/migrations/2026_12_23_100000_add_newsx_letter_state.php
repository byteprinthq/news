<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('newsx_letters', function (Blueprint $table): void {
            // Not handed over again before this time, how often it went wrong, and when we gave up.
            $table->dateTime('next_at')->nullable();
            $table->unsignedTinyInteger('tries')->default(0);
            $table->dateTime('failed_at')->nullable();
        });
        // Written because nearly no node answered: then the panel itself may be cut off.
        Schema::table('newsx_notes', fn (Blueprint $table) => $table->boolean('blind')->default(false));
    }

    public function down(): void
    {
        Schema::table('newsx_letters', fn (Blueprint $table) => $table->dropColumn(['next_at', 'tries', 'failed_at']));
        Schema::table('newsx_notes', fn (Blueprint $table) => $table->dropColumn('blind'));
    }
};
