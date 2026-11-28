<?php

use App\Models\Character;
use App\Models\ImportMatch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function reviewRow(array $attributes): ImportMatch
{
    return ImportMatch::create([
        'kind' => ImportMatch::STATISTICS,
        'source_key' => mb_strtolower($attributes['source_label']),
        'status' => ImportMatch::UNMATCHED,
        ...$attributes,
    ]);
}

test('staff see the matching list: folds, rows to check and characters with no bio', function () {
    $lead = Character::factory()->create(['first_name' => 'Lead', 'last_name' => 'Main']);
    $alt = Character::factory()->create(['first_name' => 'Second', 'last_name' => 'Group']);
    $login = User::factory()->create(['mybb_uid' => $lead->id, 'name' => 'player']);
    DB::table('mybb_import_folds')->insert([
        'email_hash' => sha1('shared@example.test'), 'master_uids' => json_encode([$lead->id, $alt->id]),
        'primary_uid' => $lead->id, 'status' => 'suggested', 'created_at' => now(), 'updated_at' => now(),
    ]);
    reviewRow(['source_label' => 'Nobody Here']);
    reviewRow(['source_label' => 'Lead Main', 'status' => ImportMatch::AUTO, 'character_id' => $lead->id]);

    $this->actingAs(User::factory()->staff()->create())->get('/staff/import-review')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('staff/ImportReview')
            ->has('folds', 1)
            ->where('folds.0.login.name', 'player')
            ->where('folds.0.groups.0.isLead', true)
            ->missing('folds.0.email_hash')
            ->has('statistics', 2)
            ->has('withoutBio', 2));
    expect($login)->not->toBeNull();
});

test('confirming a row keeps the character; choosing another changes it', function () {
    $staff = User::factory()->staff()->create();
    $a = Character::factory()->create();
    $b = Character::factory()->create();
    $row = reviewRow(['source_label' => 'Someone', 'status' => ImportMatch::SUGGESTED, 'character_id' => $a->id]);

    $this->actingAs($staff)->post("/staff/import-review/matches/{$row->id}", ['action' => 'confirm'])->assertRedirect();
    expect($row->refresh())->status->toBe('confirmed')->character_id->toBe($a->id)->decided_by->toBe($staff->id);

    $this->actingAs($staff)->post("/staff/import-review/matches/{$row->id}", ['action' => 'confirm', 'character_id' => $b->id]);
    expect($row->refresh()->character_id)->toBe($b->id);

    $this->actingAs($staff)->post("/staff/import-review/matches/{$row->id}", ['action' => 'ignore']);
    expect($row->refresh())->status->toBe('ignored')->character_id->toBeNull();

    $this->actingAs($staff)->post("/staff/import-review/matches/{$row->id}", ['action' => 'confirm'])
        ->assertSessionHasErrors('character_id');
});

test('staff keep folds together or apart for the next account import', function () {
    $id = DB::table('mybb_import_folds')->insertGetId([
        'email_hash' => sha1('x'), 'master_uids' => '[1,2]', 'primary_uid' => 1, 'status' => 'suggested',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->actingAs(User::factory()->staff()->create())->post("/staff/import-review/folds/{$id}", ['status' => 'rejected'])
        ->assertRedirect();

    expect(DB::table('mybb_import_folds')->where('id', $id)->value('status'))->toBe('rejected');
});

test('members cannot open the review', function () {
    $this->actingAs(User::factory()->withTwoFactor()->create())->get('/staff/import-review')->assertForbidden();
    $row = reviewRow(['source_label' => 'Someone']);
    $this->actingAs(User::factory()->withTwoFactor()->create())
        ->post("/staff/import-review/matches/{$row->id}", ['action' => 'ignore'])->assertForbidden();
});
