<?php

use App\Actions\Accounts\DeleteMember;
use App\Enums\CharacterStatus;
use App\Models\Character;
use App\Models\Forum;
use App\Models\Group;
use App\Models\Post;
use App\Models\Thread;
use App\Models\Upload;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('an account page shows its details, groups and recent OOC posts', function () {
    $user = User::factory()->create(['name' => 'ian', 'created_at' => now()->subYears(5), 'last_active_at' => now()->subHour()]);
    $user->groups()->attach(Group::wikiEditors()->id);
    $forum = Forum::factory()->create();
    $thread = Thread::factory()->for($forum)->for($user)->create(['subject' => 'Plot ideas']);
    Post::factory()->for($thread)->create(['user_id' => $user->id]);
    Post::factory()->for($thread)->create(['user_id' => $user->id, 'character_id' => Character::factory()->for($user, 'owner')]);

    $this->get('/members/'.$user->id.'/ian')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('members/Show')
        ->where('member.name', 'ian')
        ->where('member.postCount', 1)
        ->where('member.allPostCount', null)
        ->where('member.groups.0.name', 'Wiki editors')
        ->where('characters', null)
        ->has('activity', 1)
        ->where('activity.0.subject', 'Plot ideas'));
});

test('signed-in members see the account’s characters and full post count', function () {
    $user = User::factory()->create(['name' => 'ian']);
    Character::factory()->for($user, 'owner')->create(['first_name' => 'Connor', 'last_name' => 'Kent']);
    Character::factory()->for($user, 'owner')->status(CharacterStatus::Draft)->create();

    $this->actingAs(User::factory()->create())->get($user->profileUrl())
        ->assertInertia(fn (Assert $page) => $page
            ->has('characters', 1)
            ->where('characters.0.name', 'Connor Kent')
            ->where('member.allPostCount', 0));
});

test('profile addresses use the id, so renames redirect', function () {
    $user = User::factory()->create(['name' => 'New Name']);

    $this->get("/members/{$user->id}/old-name")->assertRedirect("/members/{$user->id}/new-name");
    $this->get("/members/{$user->id}")->assertRedirect("/members/{$user->id}/new-name");
});

test('deleted and unapproved accounts have no public page', function () {
    $pending = User::factory()->pending()->create();
    $deleted = User::factory()->create();
    app(DeleteMember::class)->handle($deleted);

    $this->get($pending->profileUrl())->assertNotFound();
    $this->get("/members/{$deleted->id}/deleted-member")->assertNotFound();
    $this->actingAs($pending)->get($pending->profileUrl())->assertOk();
});

test('members set their account avatar and signature in settings', function () {
    $user = User::factory()->create();
    $upload = Upload::create(['user_id' => $user->id, 'path' => 'u/me.png', 'original_name' => 'me.png', 'mime' => 'image/png', 'size' => 10, 'sha256' => str_repeat('c', 64)]);

    $this->actingAs($user)->put('/settings/profile/look', ['avatar' => $upload->url(), 'signature' => '[i]Hello[/i]'])
        ->assertRedirect('/settings/profile');

    expect($user->refresh()->avatar)->toBe('/storage/u/me.png')
        ->and($user->signature)->toBe('[i]Hello[/i]');

    $this->actingAs($user)->put('/settings/profile/look', ['avatar' => '/storage/elsewhere.png'])
        ->assertSessionHasErrors('avatar');
});

test('post authors link to their character or account page', function () {
    $user = User::factory()->create(['name' => 'ian']);
    $character = Character::factory()->for($user, 'owner')->create();
    $thread = Thread::factory()->for($user)->create();
    Post::factory()->for($thread)->create(['user_id' => $user->id, 'character_id' => $character->id]);
    Post::factory()->for($thread)->create(['user_id' => $user->id]);

    $this->get($thread->url())->assertInertia(fn (Assert $page) => $page
        ->where('posts.0.author.url', $character->url())
        ->where('posts.1.author.url', $user->profileUrl()));
});
