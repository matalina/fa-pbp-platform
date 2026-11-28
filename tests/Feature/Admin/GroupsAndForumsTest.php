<?php

use App\Enums\Permission;
use App\Models\Forum;
use App\Models\Group;
use App\Models\ModerationEntry;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('admins create a group, grant it permissions and add members', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $player = User::factory()->create(['name' => 'Plotter']);

    $this->actingAs($admin)->post('/admin/groups', ['name' => 'Kremlin plot', 'description' => 'A private plot'])
        ->assertRedirect();
    $group = Group::query()->where('name', 'Kremlin plot')->firstOrFail();

    $this->actingAs($admin)->put("/admin/groups/{$group->id}", ['name' => 'Kremlin plot', 'permissions' => [Permission::EditWiki->value]])
        ->assertSessionHasNoErrors();
    $this->actingAs($admin)->post("/admin/groups/{$group->id}/members", ['name' => 'plotter'])->assertSessionHasNoErrors();

    $player->flushPermissionCache();
    expect($group->fresh()->permissions()->all())->toBe([Permission::EditWiki])
        ->and($player->fresh()->hasPermission(Permission::EditWiki))->toBeTrue()
        ->and(ModerationEntry::query()->whereIn('action', ['group.create', 'group.update', 'group.add'])->count())->toBe(3);

    $this->actingAs($admin)->delete("/admin/groups/{$group->id}/members/{$player->id}");
    expect($player->fresh()->hasPermission(Permission::EditWiki))->toBeFalse();
});

test('built-in groups cannot be deleted; others can', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $plot = Group::factory()->create();

    $this->actingAs($admin)->delete('/admin/groups/'.Group::staff()->id)->assertForbidden();
    $this->actingAs($admin)->delete("/admin/groups/{$plot->id}")->assertRedirect('/admin/groups');

    expect(Group::query()->whereKey($plot->id)->exists())->toBeFalse();
});

test('admin rights are not a permission a group can grant', function () {
    expect(array_map(fn (Permission $p) => $p->value, Permission::cases()))->not->toContain('admin');

    $staff = User::factory()->staff()->create();
    $this->actingAs($staff)->get('/admin/settings')->assertForbidden();
    $this->actingAs($staff)->get('/admin/forums')->assertForbidden();
    $this->actingAs($staff)->get('/admin/merge')->assertForbidden();
});

test('admins create a category and a forum under it, then reorder them', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();

    $this->actingAs($admin)->post('/admin/forums', [
        'type' => 'category', 'kind' => 'ooc', 'name' => 'Community', 'view_access' => 'everyone', 'post_access' => 'members',
    ])->assertRedirect('/admin/forums')->assertSessionHasNoErrors();
    $category = Forum::query()->where('name', 'Community')->firstOrFail();

    foreach (['First', 'Second'] as $name) {
        $this->actingAs($admin)->post('/admin/forums', [
            'type' => 'forum', 'parent_id' => $category->id, 'kind' => 'ic', 'name' => $name,
            'view_access' => 'members', 'post_access' => 'members', 'is_open' => true,
        ])->assertSessionHasNoErrors();
    }

    $second = Forum::query()->where('name', 'Second')->firstOrFail();
    expect($second->parent_id)->toBe($category->id)->and($second->parentlist)->toBe("{$category->id},{$second->id}");

    $this->actingAs($admin)->post("/admin/forums/{$second->id}/move", ['direction' => 'up']);
    expect(Forum::query()->where('parent_id', $category->id)->orderBy('disporder')->pluck('name')->all())->toBe(['Second', 'First']);

    $this->actingAs($admin)->get('/admin/forums')->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/Forums')->where('tree.0.name', 'Community'));
});

test('a forum limited to groups records which groups can view and post', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $group = Group::factory()->create();
    $category = Forum::factory()->category()->create();

    $this->actingAs($admin)->post('/admin/forums', [
        'type' => 'forum', 'parent_id' => $category->id, 'kind' => 'ic', 'name' => 'Secret scene',
        'view_access' => 'groups', 'post_access' => 'groups',
        'groups' => [['id' => $group->id, 'view' => true, 'post' => true]],
    ])->assertSessionHasNoErrors();

    $forum = Forum::query()->where('name', 'Secret scene')->firstOrFail();
    expect($forum->groups()->first()?->getRelationValue('pivot')->can_post)->toBeTruthy();
});

test('a forum can’t go under itself', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $category = Forum::factory()->category()->create();
    $forum = Forum::factory()->in($category)->create();
    $child = Forum::factory()->in($forum)->create();

    $this->actingAs($admin)->put("/admin/forums/{$forum->id}", [
        'type' => 'forum', 'parent_id' => $child->id, 'kind' => 'ooc', 'name' => $forum->name,
        'view_access' => 'everyone', 'post_access' => 'members',
    ])->assertStatus(422);
});

test('deleting a forum moves its threads and posts to another', function () {
    $admin = User::factory()->admin()->withTwoFactor()->create();
    $category = Forum::factory()->category()->create();
    $old = Forum::factory()->in($category)->create(['id' => 5001]);
    $new = Forum::factory()->in($category)->create(['id' => 5002]);
    $thread = Thread::factory()->create(['forum_id' => $old->id]);
    Post::factory()->create(['thread_id' => $thread->id]);

    $this->actingAs($admin)->delete("/admin/forums/{$old->id}", [])->assertSessionHasErrors('target');
    $this->actingAs($admin)->delete("/admin/forums/{$old->id}", ['target' => $new->id])->assertRedirect('/admin/forums');

    expect(Forum::query()->whereKey($old->id)->exists())->toBeFalse()
        ->and($thread->fresh()->forum_id)->toBe($new->id)
        ->and(Post::query()->where('thread_id', $thread->id)->value('forum_id'))->toBe($new->id)
        ->and($new->fresh()->threads)->toBe(1);
});
