<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The character profile is the application: the structured fields, the
 * staff-managed Loyalty and Talents lists, reborn gods and other lives, and
 * the history of every submission, decision and change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('characters', function (Blueprint $table) {
            $table->string('age', 60)->nullable()->after('last_name');
            $table->string('origin', 120)->nullable()->after('age');
            $table->string('occupation', 120)->nullable()->after('origin');
            // Alive or deceased; separate from the approval status.
            $table->boolean('is_deceased')->default(false)->after('occupation');
            $table->text('physical_description')->nullable()->after('is_deceased');
            $table->text('psychological_description')->nullable()->after('physical_description');
            $table->text('powers')->nullable()->after('psychological_description');
            // One-off talents that aren't on the staff list, comma-separated.
            $table->string('talents_other', 500)->nullable()->after('powers');
            $table->boolean('is_reborn')->default(false)->after('talents_other');
            $table->boolean('is_channeler')->default(false)->after('is_reborn');
            $table->unsignedSmallInteger('current_strength')->nullable()->after('is_channeler');
            $table->unsignedSmallInteger('potential_strength')->nullable()->after('current_strength');
            // learner, new, adept, expert or master
            $table->string('channeler_level', 10)->nullable()->after('potential_strength');
            // The old Biographies & Backstory thread, until bio pages arrive.
            $table->unsignedBigInteger('bio_thread_id')->nullable()->after('channeler_level');
            // The wiki phase fills these: the bio page and the old wiki page.
            $table->unsignedBigInteger('bio_page_id')->nullable()->after('bio_thread_id');
            $table->string('legacy_wiki_slug')->nullable()->after('bio_page_id');
            $table->timestamp('submitted_at')->nullable()->after('approved_at');
            // When the owner or staff last changed the profile on this site;
            // the profile import leaves such characters alone.
            $table->timestamp('profile_edited_at')->nullable()->after('submitted_at');
            $table->timestamp('profile_imported_at')->nullable()->after('profile_edited_at');
        });

        // Staff-managed lists. "kind" is loyalty or talent.
        Schema::create('profile_options', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10);
            $table->string('name', 80);
            $table->string('name_key', 80);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['kind', 'name_key']);
        });

        Schema::create('character_profile_option', function (Blueprint $table) {
            $table->foreignId('character_id')->constrained()->cascadeOnDelete();
            $table->foreignId('profile_option_id')->constrained()->cascadeOnDelete();
            // A loyalty's detail, such as "police" or "Dominion".
            $table->string('detail', 80)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->primary(['character_id', 'profile_option_id']);
        });

        Schema::create('character_gods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('character_id')->constrained()->cascadeOnDelete();
            $table->string('god', 80);
            $table->string('pantheon', 80)->nullable();
            // Lower-cased god + pantheon, for the claimed-gods check.
            $table->string('god_key', 170)->index();
            $table->unsignedSmallInteger('position')->default(0);
        });

        Schema::create('character_other_lives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('character_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            // Which Age, e.g. "2nd Age".
            $table->string('age_label', 40)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
        });

        // Every submission, decision, note and change, kept on the character.
        Schema::create('character_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('character_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // submitted, approved, rejected, retired, reactivated, edited, imported
            $table->string('action', 20);
            // Notes the player can see.
            $table->text('note')->nullable();
            // For edits: field => [before, after].
            $table->json('changes')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });

        $now = now();
        $lists = [
            'loyalty' => ['CCD', 'Atharim', 'Neutral', 'America', 'Brotherhood', 'Paragon', 'Mafia', 'Di Inferi', 'Civilian', 'Government', 'Military'],
            'talent' => ['Dreamwalker', 'Prophet', 'Wolfkin', 'Singer', 'Healer', 'Sentient', 'Vidient', 'Illusion', 'Furia', 'Whitherer', 'Siren', 'Naga'],
        ];

        foreach ($lists as $kind => $names) {
            DB::table('profile_options')->insert(array_map(fn (string $name, int $i) => [
                'kind' => $kind, 'name' => $name, 'name_key' => mb_strtolower($name),
                'position' => $i, 'created_at' => $now, 'updated_at' => $now,
            ], $names, array_keys($names)));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('character_events');
        Schema::dropIfExists('character_other_lives');
        Schema::dropIfExists('character_gods');
        Schema::dropIfExists('character_profile_option');
        Schema::dropIfExists('profile_options');

        Schema::table('characters', function (Blueprint $table) {
            $table->dropColumn([
                'age', 'origin', 'occupation', 'is_deceased', 'physical_description', 'psychological_description',
                'powers', 'talents_other', 'is_reborn', 'is_channeler', 'current_strength', 'potential_strength',
                'channeler_level', 'bio_thread_id', 'bio_page_id', 'legacy_wiki_slug', 'submitted_at',
                'profile_edited_at', 'profile_imported_at',
            ]);
        });
    }
};
