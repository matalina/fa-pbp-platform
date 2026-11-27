<?php

use App\Enums\ForumKind;
use App\Forums\ForumAccess;
use App\Models\Forum;
use App\Models\Group;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('forums nest under categories and keep a MyBB-style parent list', function () {
    $category = Forum::factory()->category()->ic()->create(['name' => 'Central Moscow']);
    $forum = Forum::factory()->in($category)->create(['name' => 'Kremlin and Red Square']);
    $sub = Forum::factory()->in($forum)->create();

    expect($sub->fresh()->parentlist)->toBe("{$category->id},{$forum->id},{$sub->id}")
        ->and($sub->fresh()->ancestorIds())->toBe([$category->id, $forum->id])
        ->and($forum->kind)->toBe(ForumKind::Ic)
        ->and($forum->url())->toBe("/forums/{$forum->id}/kremlin-and-red-square");
});

test('forums can keep an imported MyBB id', function () {
    $forum = Forum::factory()->make();
    $forum->id = 43;
    $forum->save();

    expect(Forum::find(43)?->parentlist)->toBe('43');
});

test('the forum index lists visible categories and forums', function () {
    $category = Forum::factory()->category()->create(['name' => 'News & Discussion']);
    Forum::factory()->in($category)->create(['name' => 'General Discussion']);
    Forum::factory()->in($category)->membersOnly()->create(['name' => 'Members Lounge']);

    $this->get('/forums')
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn (Assert $page) => $page
            ->component('forums/Index')
            ->has('categories', 1)
            ->where('categories.0.name', 'News & Discussion')
            ->has('categories.0.forums', 1)
            ->where('categories.0.forums.0.name', 'General Discussion'));

    $this->actingAs(User::factory()->create())
        ->get('/forums')
        ->assertInertia(fn (Assert $page) => $page->has('categories.0.forums', 2));
});

test('a private forum is only visible to its groups and to staff', function () {
    $betaReaders = Group::factory()->create();
    $reader = User::factory()->create();
    $reader->groups()->attach($betaReaders);
    $member = User::factory()->create();
    $staff = User::factory()->create();
    $staff->groups()->attach(Group::staff());

    $forum = Forum::factory()->privateTo($betaReaders)->create();
    $sub = Forum::factory()->in($forum)->create();

    $this->get($forum->url())->assertNotFound();
    $this->actingAs($member)->get($forum->url())->assertNotFound();
    // Sub-forums of a private forum are private too.
    $this->actingAs($member)->get($sub->fresh()->url())->assertNotFound();
    $this->actingAs($reader)->get($forum->url())->assertOk();
    $this->actingAs($staff)->get($forum->url())->assertOk();
});

test('members-only forums need a login', function () {
    $forum = Forum::factory()->membersOnly()->create();

    $this->get($forum->url())->assertNotFound();
    $this->actingAs(User::factory()->pending()->create())->get($forum->url())->assertOk();
});

test('posting needs an approved account, an open forum and post access', function () {
    $access = app(ForumAccess::class);
    $group = Group::factory()->create();
    $member = User::factory()->create();
    $pending = User::factory()->pending()->create();
    $open = Forum::factory()->create();
    $closed = Forum::factory()->closed()->create();
    $staffOnly = Forum::factory()->create(['post_access' => 'groups']);
    $staffOnly->groups()->attach($group->id, ['can_view' => true, 'can_post' => true]);
    $category = Forum::factory()->category()->create();

    expect($access->canPost($member, $open))->toBeTrue()
        ->and($access->canPost(null, $open))->toBeFalse()
        ->and($access->canPost($pending, $open))->toBeFalse()
        ->and($access->canPost($member, $closed))->toBeFalse()
        ->and($access->canPost($member, $staffOnly))->toBeFalse()
        ->and($access->canPost($member, $category))->toBeFalse()
        // Everyone can still read the announcements forum.
        ->and($access->canView($member, $staffOnly))->toBeTrue();

    $member->groups()->attach($group);
    expect(app(ForumAccess::class)->canPost($member, $staffOnly))->toBeTrue();
});

test('a forum page lists its sub-forums and fixes its slug', function () {
    $forum = Forum::factory()->create(['name' => 'Rest of the world']);
    Forum::factory()->in($forum)->create(['name' => 'Africa']);

    $this->get("/forums/{$forum->id}/wrong-slug")->assertRedirect($forum->url());

    $this->get($forum->url())
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertInertia(fn (Assert $page) => $page
            ->component('forums/Forum')
            ->where('forum.name', 'Rest of the world')
            ->where('subforums.0.name', 'Africa'));
});

test('an unknown forum is not found', function () {
    $this->get('/forums/999/nothing')->assertNotFound();
});
