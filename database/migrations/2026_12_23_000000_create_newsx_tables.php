<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('newsx_notes', function (Blueprint $table): void {
            $table->id();
            $table->boolean('published')->default(false)->index();
            $table->string('kind', 10);
            $table->string('place', 12);
            $table->json('targets');
            $table->json('texts');
            $table->string('main', 8);
            $table->string('link', 500)->nullable();
            $table->boolean('signin')->default(false);
            $table->boolean('status')->default(false);
            $table->boolean('closable')->default(true);
            $table->boolean('pinned')->default(false);
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->unsignedSmallInteger('ahead')->default(0);
            $table->string('repeat', 8)->default('none');
            $table->dateTime('repeat_until')->nullable();
            $table->string('zone', 64)->default('UTC');
            $table->dateTime('solved_at')->nullable();
            $table->dateTime('changed_at')->nullable();
            $table->boolean('auto')->default(false);
            $table->boolean('mail')->default(false);
            $table->dateTime('mailed_at')->nullable();
            $table->unsignedInteger('author_id')->nullable();
            $table->timestamps();
        });
        Schema::create('newsx_updates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('note_id')->constrained('newsx_notes')->cascadeOnDelete();
            $table->string('state', 10);
            $table->json('texts');
            $table->dateTime('created_at');
        });
        // What a person has seen and closed. "turn" is the start of the repeated work it was closed for.
        Schema::create('newsx_seen', function (Blueprint $table): void {
            $table->unsignedInteger('user_id');
            $table->foreignId('note_id')->constrained('newsx_notes')->cascadeOnDelete();
            $table->unsignedInteger('turn')->default(0);
            $table->dateTime('seen_at');
            $table->dateTime('closed_at')->nullable();
            $table->primary(['user_id', 'note_id']);
        });
        Schema::create('newsx_letters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('note_id')->constrained('newsx_notes')->cascadeOnDelete();
            $table->unsignedInteger('user_id');
            $table->dateTime('sent_at')->nullable()->index();
            $table->unique(['note_id', 'user_id']);
        });
        Schema::create('newsx_people', function (Blueprint $table): void {
            $table->unsignedInteger('user_id')->primary();
            $table->boolean('writer')->default(false);
            $table->boolean('no_mail')->default(false);
        });
        Schema::create('newsx_nodes', function (Blueprint $table): void {
            $table->unsignedInteger('node_id')->primary();
            $table->string('name', 60)->default('');
            $table->boolean('shown')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('answers')->nullable();
            $table->unsignedSmallInteger('row')->default(0);
            $table->dateTime('since')->nullable();
            $table->unsignedInteger('minute')->default(0);
        });
        // One small row for each node and day instead of one for each minute.
        Schema::create('newsx_days', function (Blueprint $table): void {
            $table->unsignedInteger('node_id');
            $table->date('day');
            $table->unsignedSmallInteger('good')->default(0);
            $table->unsignedSmallInteger('bad')->default(0);
            $table->unsignedSmallInteger('work')->default(0);
            $table->primary(['node_id', 'day']);
        });
    }

    public function down(): void
    {
        foreach (['days', 'nodes', 'people', 'letters', 'seen', 'updates', 'notes'] as $table) {
            Schema::dropIfExists("newsx_$table");
        }
    }
};
