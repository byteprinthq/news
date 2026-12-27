<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // News 1.0, installed again by a way back and then removed, leaves these behind: it does not know them.
        $this->drop();
        // Everything the status page watches besides nodes. "target" is what the kind needs: an address, a port, a server.
        Schema::create('newsx_checks', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 10);
            $table->string('name', 60);
            $table->string('part', 60)->default('');
            $table->boolean('shown')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->json('target');
            $table->unsignedInteger('server_id')->nullable()->index();
            $table->boolean('answers')->nullable();
            $table->unsignedSmallInteger('row')->default(0);
            $table->dateTime('since')->nullable();
            $table->unsignedInteger('minute')->default(0);
            // Why it did not answer, in one of our own words, and when its certificate ends. For administrators only.
            $table->string('reason', 20)->nullable();
            $table->dateTime('cert_ends')->nullable();
            // The end that was already told, and the note that told it.
            $table->dateTime('cert_told')->nullable();
            $table->unsignedBigInteger('cert_note')->nullable();
        });
        Schema::create('newsx_check_days', function (Blueprint $table): void {
            $table->foreignId('check_id')->constrained('newsx_checks')->cascadeOnDelete();
            $table->date('day');
            $table->unsignedSmallInteger('good')->default(0);
            $table->unsignedSmallInteger('bad')->default(0);
            $table->unsignedSmallInteger('work')->default(0);
            $table->primary(['check_id', 'day']);
        });
        Schema::table('newsx_nodes', fn (Blueprint $table) => $table->string('part', 60)->default(''));

        Schema::table('newsx_notes', function (Blueprint $table): void {
            $table->string('loud', 8)->default('no');
            $table->json('tags')->nullable();
            // What of the status page the note is about.
            $table->json('checks')->nullable();
            // A note to chosen people says so here instead of in "mail" and "rung_at": News 1.0, which knows no such notes, would write to everybody.
            $table->boolean('mail_people')->default(false);
            $table->dateTime('people_rung_at')->nullable();
            $table->dateTime('people_rung_back_at')->nullable();
            // When the letters to the guests of the status page were listed.
            $table->dateTime('guests_at')->nullable();
            // What only the chosen people and the writer may read, see Note. The columns News 1.0 shows to every administrator hold a "…" instead.
            $table->json('own')->nullable();
        });
        Schema::table('newsx_updates', fn (Blueprint $table) => $table->json('own')->nullable());
        Schema::table('newsx_seen', fn (Blueprint $table) => $table->dateTime('heard_at')->nullable());
        // Who a note to chosen people is for. No key on the notes, here and below: News 1.0 could not remove its table of notes then.
        Schema::create('newsx_to', function (Blueprint $table): void {
            $table->unsignedInteger('user_id');
            $table->unsignedBigInteger('note_id')->index();
            $table->primary(['user_id', 'note_id']);
        });

        Schema::create('newsx_texts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('user_id')->nullable()->index();
            $table->string('name', 80);
            $table->boolean('shared')->default(true);
            $table->json('body');
            $table->timestamps();
        });

        // Guests who want the status page by email. The address is encrypted; "mark" finds it again without reading it.
        Schema::create('newsx_guests', function (Blueprint $table): void {
            $table->id();
            $table->char('mark', 64)->unique();
            $table->text('email');
            $table->string('language', 8);
            $table->dateTime('asked_at');
            $table->unsignedTinyInteger('letters')->default(0);
            $table->dateTime('confirmed_at')->nullable()->index();
        });
        Schema::create('newsx_guest_letters', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('note_id');
            $table->foreignId('guest_id')->constrained('newsx_guests')->cascadeOnDelete();
            $table->dateTime('sent_at')->nullable()->index();
            $table->dateTime('next_at')->nullable();
            $table->unsignedTinyInteger('tries')->default(0);
            $table->dateTime('failed_at')->nullable();
            $table->unique(['note_id', 'guest_id']);
        });
    }

    public function down(): void
    {
        $this->drop();
        Schema::table('newsx_updates', fn (Blueprint $table) => $table->dropColumn('own'));
        Schema::table('newsx_nodes', fn (Blueprint $table) => $table->dropColumn('part'));
        Schema::table('newsx_seen', fn (Blueprint $table) => $table->dropColumn('heard_at'));
        Schema::table('newsx_notes', fn (Blueprint $table) => $table->dropColumn(['loud', 'tags', 'checks', 'mail_people', 'people_rung_at', 'people_rung_back_at', 'guests_at', 'own']));
    }

    private function drop(): void
    {
        foreach (['guest_letters', 'guests', 'texts', 'to', 'check_days', 'checks'] as $table) {
            Schema::dropIfExists("newsx_$table");
        }
    }
};
