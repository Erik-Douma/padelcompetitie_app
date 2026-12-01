<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('competitions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('season', 32);
            // Teamnaam hoort bij de competitie, zodat historische namen blijven.
            $table->string('team_name');
            // Externe verwijzingen voor een latere officiële MijnKNLTB-koppeling.
            $table->string('knltb_league_id', 64)->nullable();
            $table->string('knltb_team_id', 32)->nullable();
            $table->string('knltb_url', 500)->nullable();
            $table->string('status', 16)->default('active');          // active | archived
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        // Maximaal één actieve competitie.
        DB::statement("CREATE UNIQUE INDEX competitions_one_active ON competitions (status) WHERE status = 'active'");

        Schema::create('fixtures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competition_id')->constrained()->restrictOnDelete();
            $table->string('opponent');
            $table->dateTime('starts_at');                              // lokale tijd Europe/Amsterdam
            $table->boolean('is_home');
            $table->string('venue_club')->nullable();
            $table->string('venue_location')->nullable();
            $table->string('venue_address')->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 16)->default('scheduled');       // scheduled | cancelled
            $table->string('cancel_reason')->nullable();
            // Uitwedstrijd: vertrektijd + verzamelplek. Thuis: optioneel 'aanwezig om'.
            $table->string('gather_time', 5)->nullable();             // HH:MM
            $table->string('gather_place')->nullable();
            $table->string('knltb_url', 500)->nullable();
            $table->string('external_id', 64)->nullable();
            // Wordt verhoogd bij een datum/tijdwijziging. Beschikbaarheid,
            // selectie en taken met een lagere versie moeten opnieuw bevestigd.
            $table->unsignedInteger('schedule_version')->default(1);
            $table->unsignedInteger('selection_confirmed_version')->default(1);
            $table->timestamps();
            $table->index(['competition_id', 'starts_at']);
        });

        Schema::create('availabilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('status', 16);                               // available | unavailable | maybe
            $table->unsignedInteger('confirmed_version');
            $table->timestamps();
            $table->unique(['fixture_id', 'user_id']);
        });

        Schema::create('selections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('selected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['fixture_id', 'user_id']);
        });

        Schema::create('fixture_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16);                                 // driver | snacks
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('note', 200)->nullable();
            $table->unsignedInteger('confirmed_version');
            $table->timestamps();
            // Eén chauffeur / één hapjesverantwoordelijke per wedstrijd.
            $table->unique(['fixture_id', 'type']);
        });

        Schema::create('withdrawal_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('reason', 500)->nullable();
            $table->string('status', 16)->default('pending');          // pending | processed | rejected | cancelled
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
        });

        DB::statement("CREATE UNIQUE INDEX withdrawal_one_pending ON withdrawal_requests (fixture_id, user_id) WHERE status = 'pending'");

        $this->createTriggers();
    }

    /**
     * Laatste verdedigingslinie: ook bij een fout in de code of gelijktijdige
     * verzoeken blijven de kernregels in de database gelden.
     */
    private function createTriggers(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER selections_max_four
            BEFORE INSERT ON selections
            WHEN (SELECT COUNT(*) FROM selections WHERE fixture_id = NEW.fixture_id) >= 4
            BEGIN
                SELECT RAISE(ABORT, 'selection_full');
            END;
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER selections_active_member
            BEFORE INSERT ON selections
            WHEN (SELECT is_active FROM users WHERE id = NEW.user_id) IS NOT 1
            BEGIN
                SELECT RAISE(ABORT, 'selection_inactive_member');
            END;
        SQL);

        foreach (['INSERT', 'UPDATE'] as $event) {
            $name = strtolower($event);
            DB::unprepared(<<<SQL
                CREATE TRIGGER fixture_tasks_selected_only_{$name}
                BEFORE {$event} ON fixture_tasks
                WHEN NOT EXISTS (
                    SELECT 1 FROM selections
                    WHERE fixture_id = NEW.fixture_id AND user_id = NEW.user_id
                )
                BEGIN
                    SELECT RAISE(ABORT, 'task_requires_selection');
                END;
            SQL);

            DB::unprepared(<<<SQL
                CREATE TRIGGER fixture_tasks_type_matches_{$name}
                BEFORE {$event} ON fixture_tasks
                WHEN NOT EXISTS (
                    SELECT 1 FROM fixtures
                    WHERE id = NEW.fixture_id
                      AND ((is_home = 1 AND NEW.type = 'snacks') OR (is_home = 0 AND NEW.type = 'driver'))
                )
                BEGIN
                    SELECT RAISE(ABORT, 'task_type_mismatch');
                END;
            SQL);
        }

        // Verdwijnt iemand uit de selectie, dan vervalt diens taak.
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER selections_release_task
            AFTER DELETE ON selections
            BEGIN
                DELETE FROM fixture_tasks
                WHERE fixture_id = OLD.fixture_id AND user_id = OLD.user_id;
            END;
        SQL);

        // Thuis <-> uit gewisseld: de taak van het oude type vervalt.
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER fixtures_home_away_switch
            AFTER UPDATE OF is_home ON fixtures
            WHEN OLD.is_home IS NOT NEW.is_home
            BEGIN
                DELETE FROM fixture_tasks
                WHERE fixture_id = NEW.id
                  AND type <> CASE WHEN NEW.is_home = 1 THEN 'snacks' ELSE 'driver' END;
            END;
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('withdrawal_requests');
        Schema::dropIfExists('fixture_tasks');
        Schema::dropIfExists('selections');
        Schema::dropIfExists('availabilities');
        Schema::dropIfExists('fixtures');
        Schema::dropIfExists('competitions');
    }
};
