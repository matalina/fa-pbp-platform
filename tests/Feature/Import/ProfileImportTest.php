<?php

use App\Enums\ChannelerLevel;
use App\Formatting\CharacterTags;
use App\Import\Profiles\NameMatcher;
use App\Import\Profiles\ProfileImporter;
use App\Import\Profiles\ProfileImportReport;
use App\Import\Profiles\ProfileSource;
use App\Import\Profiles\StatisticsTable;
use App\Models\Character;
use App\Models\Forum;
use App\Models\ImportMatch;
use App\Models\Post;
use App\Models\ProfileOption;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/*
 * A made-up Statistics page and MyBB profile fields, shaped like the real
 * ones, for characters with short MyBB account names.
 */
beforeEach(function () {
    Storage::fake('local');

    config([
        'database.connections.mybb_fake' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        'database.connections.wp_fake' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        'fa-import.mybb.connection' => 'mybb_fake',
        'fa-import.wordpress.connection' => 'wp_fake',
        'fa-import.forums.keep_character_forums' => [10],
        'fa-import.profiles.keep_names' => [],
    ]);

    Schema::connection('mybb_fake')->create('mybb_userfields', function (Blueprint $table) {
        $table->unsignedInteger('ufid')->primary();
        foreach (['fid5', 'fid6', 'fid7', 'fid8', 'fid9'] as $fid) {
            $table->text($fid)->nullable();
        }
    });

    Schema::connection('wp_fake')->create('wp_posts', function (Blueprint $table) {
        $table->id('ID');
        $table->string('post_title');
        $table->string('post_status');
        $table->longText('post_content');
        $table->dateTime('post_modified')->nullable();
    });

    $row = fn (string $name, string $potential, string $gods, string $lives, string $talents, string $loyalty) => "<tr><td><a href=\"https://thefirstage.org/wiki/x/\">{$name}</a></td><td><center>{$potential}</center></td><td>{$gods}</td><td>{$lives}</td><td>{$talents}</td><td>{$loyalty}</td></tr>";

    DB::connection('wp_fake')->table('wp_posts')->insert([
        'post_title' => 'Character Statistics',
        'post_status' => 'publish',
        'post_content' => '<figure><table><tbody><tr><th>Name</th><th>Power Potential</th><th>Reborn God</th><td><strong>Other Lives</strong></td><th>Talents</th><th>Loyalty</th></tr>'
            .$row('Nikolai Brandon', '42', '<a href="#">Hades</a> (Greek)', '', "Ta'veren, Dreamwalking", 'CCD (Ascendancy)')
            .$row('Thalia Milton', '19', 'Sothis (Egyptian), Lethe (Greek)', 'Alethea (2nd Age), Miraseia (3rd Age)', '-', 'Neutral')
            .$row('John "Hood" White', '-', '<center>-</center>', '', '-', 'Atharim')
            .$row('Old Soldier (deceased)', '-', '-', '', '-', 'Yakuza')
            .$row('Nobody Here', '30', '-', '', '-', 'Neutral')
            .'</tbody></table></figure>',
    ]);

    $this->ascendancy = Character::factory()->create(['first_name' => 'Ascendancy', 'last_name' => null]);
    $this->thalia = Character::factory()->create(['first_name' => 'Thalia', 'last_name' => 'Milton']);
    $this->hood = Character::factory()->create(['first_name' => 'Hood', 'last_name' => null]);
    $this->soldier = Character::factory()->create(['first_name' => 'Old', 'last_name' => 'Soldier']);
    $this->other = Character::factory()->create(['first_name' => 'Mybb', 'last_name' => 'Only']);

    DB::connection('mybb_fake')->table('mybb_userfields')->insert([
        ['ufid' => $this->ascendancy->id, 'fid5' => "Channeler\nCivilian", 'fid6' => 'Master', 'fid7' => 'Hades', 'fid8' => '41', 'fid9' => '40'],
        ['ufid' => $this->other->id, 'fid5' => "Sentient\nGovernment", 'fid6' => '-none-', 'fid7' => 'Nephthys (Egyptian) | Loki', 'fid8' => '', 'fid9' => ''],
    ]);

    // Bio threads, each posted by the character's own account.
    $this->bios = Forum::factory()->create(['id' => 10]);
    $this->bio = Thread::factory()->for($this->bios)->create(['subject' => 'The Ascendancy, Nikolai Brandon', 'character_id' => $this->ascendancy->id, 'created_at' => now()->subYears(5)]);
    $this->npcBio = Thread::factory()->for($this->bios)->create(['subject' => 'Some NPC', 'character_id' => $this->ascendancy->id, 'created_at' => now()->subYears(2)]);
    Thread::factory()->for($this->bios)->create(['subject' => "John 'Hood' White", 'character_id' => $this->hood->id]);
});

function importProfiles(array $options = []): ProfileImportReport
{
    return app(ProfileImporter::class)->run(ProfileSource::fromConfig(), $options);
}

test('the statistics table parses names, numbers and bracketed details', function () {
    $rows = StatisticsTable::parse(DB::connection('wp_fake')->table('wp_posts')->value('post_content'));

    expect($rows)->toHaveCount(5)
        ->and($rows[0]['name'])->toBe('Nikolai Brandon')
        ->and($rows[0]['potential'])->toBe(42)
        ->and($rows[0]['gods'])->toBe([['god' => 'Hades', 'pantheon' => 'Greek']])
        ->and($rows[0]['loyalties'])->toBe([['name' => 'CCD', 'detail' => 'Ascendancy']])
        ->and($rows[1]['other_lives'][1])->toBe(['name' => 'Miraseia', 'age_label' => '3rd Age'])
        ->and($rows[2]['potential'])->toBeNull()
        ->and($rows[2]['gods'])->toBe([])
        ->and($rows[3]['deceased'])->toBeTrue()
        ->and($rows[3]['name'])->toBe('Old Soldier');
});

test('rows match by name, by bio thread title, or loosely for staff to confirm', function () {
    $report = importProfiles();

    expect($report->get('statistics_auto'))->toBe(3)
        ->and($report->get('statistics_suggested'))->toBe(1)
        ->and($report->unmatchedRows)->toBe(['Nobody Here']);

    expect(ImportMatch::where('source_label', 'Nikolai Brandon')->first())
        ->character_id->toBe($this->ascendancy->id)->status->toBe('auto')
        ->and(ImportMatch::where('source_label', 'John "Hood" White')->first())
        ->character_id->toBe($this->hood->id)->status->toBe('suggested');
});

test('profiles are filled from the Statistics row and MyBB fields together', function () {
    importProfiles();

    $nikolai = $this->ascendancy->refresh();

    expect($nikolai->is_channeler)->toBeTrue()
        ->and($nikolai->potential_strength)->toBe(42)
        ->and($nikolai->current_strength)->toBe(41)
        ->and($nikolai->channeler_level)->toBe(ChannelerLevel::Master)
        ->and($nikolai->gods->map->label()->all())->toBe(['Hades (Greek)'])
        ->and($nikolai->options->where('kind', 'talent')->pluck('name')->all())->toBe(['Dreamwalker'])
        ->and($nikolai->talents_other)->toBe("Ta'veren")
        ->and($nikolai->options->where('kind', 'loyalty')->first()->pivot->detail)->toBe('Ascendancy');

    $thalia = $this->thalia->refresh();
    expect($thalia->otherLives->map->label()->all())->toBe(['Alethea (2nd Age)', 'Miraseia (3rd Age)'])
        ->and($thalia->gods)->toHaveCount(2);

    // MyBB alone: options become talents and loyalties; the god text is split.
    $other = $this->other->refresh();
    expect($other->options->pluck('name')->sort()->values()->all())->toBe(['Government', 'Sentient'])
        ->and($other->gods->map->label()->all())->toBe(['Nephthys (Egyptian)', 'Loki'])
        ->and($other->is_channeler)->toBeFalse();

    expect($this->soldier->refresh()->is_deceased)->toBeTrue()
        ->and(ProfileOption::findByName('loyalty', 'Yakuza'))->not->toBeNull();
});

test('certain matches give a short-named character its full name, keeping the old one for tags', function () {
    importProfiles();

    $nikolai = $this->ascendancy->refresh();
    expect($nikolai->name)->toBe('Nikolai Brandon')
        ->and($nikolai->alias_name)->toBe('Ascendancy')
        ->and($this->hood->refresh()->name)->toBe('Hood');

    CharacterTags::flush();
    expect(CharacterTags::lookup('Ascendancy'))->toBe($nikolai->id)
        ->and(CharacterTags::lookup('Nikolai Brandon'))->toBe($nikolai->id);
});

test('each character links its oldest bio thread', function () {
    $report = importProfiles();

    expect($this->ascendancy->refresh()->bio_thread_id)->toBe($this->bio->id)
        ->and($report->get('bio_threads'))->toBe(3)
        ->and($report->get('bio_threads_extra'))->toBe(1)
        ->and($report->get('characters_with_bio_thread'))->toBe(2);
});

test('staff choices survive a re-run, and so do profiles edited on the site', function () {
    importProfiles();

    ImportMatch::where('source_label', 'John "Hood" White')->update(['status' => 'confirmed']);
    ImportMatch::where('source_label', 'Nobody Here')->update(['status' => 'confirmed', 'character_id' => $this->other->id]);
    ImportMatch::where('kind', 'bio_thread')->where('source_key', (string) $this->npcBio->id)->update(['status' => 'confirmed']);
    $this->thalia->refresh()->forceFill(['profile_edited_at' => now(), 'age' => '30'])->save();
    $this->thalia->gods()->delete();

    $report = importProfiles();

    expect($report->get('statistics_confirmed'))->toBe(2)
        ->and($report->unmatchedRows)->toBe([])
        ->and($this->hood->refresh()->name)->toBe('John "Hood" White')
        ->and($this->other->refresh()->potential_strength)->toBe(30)
        ->and($this->ascendancy->refresh()->bio_thread_id)->toBe($this->npcBio->id)
        ->and($this->thalia->refresh()->gods)->toHaveCount(0)
        ->and($report->get('profiles_skipped_edited_on_site'))->toBe(1);
});

test('a dry run saves nothing', function () {
    importProfiles(['dry_run' => true]);

    expect(ImportMatch::count())->toBe(0)
        ->and($this->ascendancy->refresh()->name)->toBe('Ascendancy')
        ->and($this->ascendancy->bio_thread_id)->toBeNull();
});

test('the command prints a report and saves it', function () {
    Artisan::call('fa:import-profiles');

    expect(Artisan::output())->toContain('Character profile import')->toContain('Nobody Here')
        ->and(Storage::disk('local')->files('import'))->toHaveCount(1);
});

test('loose names ignore accents and quoted nicknames', function () {
    expect(NameMatcher::loose('Martin Borovský'))->toBe('martin borovsky')
        ->and(NameMatcher::loose('Alessandra "Alex" Pirozzi'))->toBe('alessandra pirozzi')
        ->and(NameMatcher::firstLast('Vladimir Igorovich Perov'))->toBe('vladimir perov')
        ->and(ProfileImporter::mybbGods('Itzpapalotl - Aztec, Melpomene (muse of tragedy)'))
        ->toBe([['god' => 'Itzpapalotl', 'pantheon' => 'Aztec'], ['god' => 'Melpomene', 'pantheon' => null]]);
});

test('imported profile changes are logged on submitted characters', function () {
    importProfiles();

    expect($this->thalia->events()->where('action', 'imported')->exists())->toBeTrue()
        ->and(Post::count())->toBe(0)
        ->and(User::count())->toBeGreaterThan(0);
});

test('a character whose name is a title keeps it, with the full name as an alias', function () {
    config(['fa-import.profiles.keep_names' => [$this->ascendancy->id]]);

    importProfiles();

    $ascendancy = $this->ascendancy->refresh();
    expect($ascendancy->name)->toBe('Ascendancy')
        ->and($ascendancy->keep_name)->toBeTrue()
        ->and($ascendancy->alias_name)->toBe('Nikolai Brandon');

    CharacterTags::flush();
    expect(CharacterTags::lookup('Nikolai Brandon'))->toBe($ascendancy->id)
        ->and(CharacterTags::lookup('Ascendancy'))->toBe($ascendancy->id);
});

test('flagging keep-name after a rename gives the old name back on the next run', function () {
    importProfiles();
    expect($this->ascendancy->refresh()->name)->toBe('Nikolai Brandon');

    $staff = User::factory()->staff()->create();
    $this->actingAs($staff)->post("/staff/import-review/characters/{$this->ascendancy->id}/keep-name", ['keep' => true])
        ->assertRedirect();

    $report = importProfiles();

    $ascendancy = $this->ascendancy->refresh();
    expect($ascendancy->name)->toBe('Ascendancy')
        ->and($ascendancy->alias_name)->toBe('Nikolai Brandon')
        ->and($report->get('characters_name_kept'))->toBe(1);

    // A further run changes nothing.
    expect(importProfiles()->get('characters_name_kept'))->toBe(0)
        ->and($this->ascendancy->refresh()->name)->toBe('Ascendancy');
});
