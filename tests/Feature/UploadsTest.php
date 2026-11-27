<?php

use App\Formatting\PostFormatter;
use App\Forums\PostWriter;
use App\Models\Forum;
use App\Models\Group;
use App\Models\Post;
use App\Models\Upload;
use App\Models\User;
use App\Support\SiteSettings;
use App\Uploads\UploadLibrary;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('public'));

test('members upload a file into the shared library', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post('/uploads', [
        'file' => UploadedFile::fake()->image('Nox portrait.png', 300, 200),
    ], ['Accept' => 'application/json']);

    $response->assertCreated()->assertJson(['name' => 'Nox portrait.png', 'isImage' => true, 'width' => 300, 'height' => 200]);
    $upload = Upload::sole();

    expect($upload->user_id)->toBe($user->id)
        ->and($response->json('bbcode'))->toBe("[attachment={$upload->id}]");
    Storage::disk('public')->assertExists($upload->path);
});

test('uploads need an approved account and respect the staff limits', function () {
    $this->actingAs(User::factory()->pending()->create())
        ->post('/uploads', ['file' => UploadedFile::fake()->image('a.png')], ['Accept' => 'application/json'])
        ->assertForbidden();

    app(SiteSettings::class)->set('upload_max_kb', 100);
    app(SiteSettings::class)->set('upload_types', ['png']);
    $user = User::factory()->create();

    $this->actingAs($user)->post('/uploads', ['file' => UploadedFile::fake()->create('big.png', 500, 'image/png')], ['Accept' => 'application/json'])
        ->assertUnprocessable();
    $this->actingAs($user)->post('/uploads', ['file' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
        ->assertUnprocessable();
});

test('SVG and HTML are never allowed, even if staff list them', function () {
    $staff = User::factory()->withTwoFactor()->create();
    $staff->groups()->attach(Group::staff());

    $this->actingAs($staff)->put('/staff/uploads/limits', ['max_kb' => 2048, 'types' => 'png, svg, .HTML, jpg'])->assertRedirect();

    expect(app(UploadLibrary::class)->allowedTypes())->toBe(['png', 'jpg']);
});

test('an attachment renders in the post and is listed with it', function () {
    $user = User::factory()->create();
    $image = app(UploadLibrary::class)->storeBytes(UploadedFile::fake()->image('map.png', 40, 30)->get(), 'map.png', 'image/png', ['user_id' => $user->id]);
    $doc = app(UploadLibrary::class)->storeBytes('plain notes', 'notes.txt', 'text/plain', ['user_id' => $user->id]);

    $thread = app(PostWriter::class)->startThread($user, Forum::factory()->create(), 'Map', "Here: [attachment={$image->id}] and [attachment={$doc->id}]", null);
    $post = Post::sole();

    $html = app(PostFormatter::class)->renderPosts([$post])[$post->id];

    expect($html)->toContain('<img class="fa-img" src="'.$image->url().'" alt="map.png" width="40" height="30"')
        ->toContain('href="'.$doc->pageUrl().'">notes.txt')
        ->and($post->uploads()->count())->toBe(2);

    // Placed inline, so not repeated under the post.
    $this->get($thread->url())->assertInertia(fn ($page) => $page->has('posts.0.attachments', 0));
});

test('MyBB-style attachments not placed inline are listed under the post', function () {
    $user = User::factory()->create();
    app(PostWriter::class)->startThread($user, $forum = Forum::factory()->create(), 'Old', 'see below', null);
    $upload = app(UploadLibrary::class)->storeBytes('x', 'old.txt', 'text/plain');
    Post::sole()->uploads()->attach($upload);

    $this->get(Post::sole()->thread->url())
        ->assertInertia(fn ($page) => $page->where('posts.0.attachments.0.name', 'old.txt'));
});

test('a missing attachment says so', function () {
    $html = app(PostFormatter::class)->finish(['<span class="fa-attachment" data-fa-upload="999"></span>'], [null])[0];

    expect($html)->toContain('attachment unavailable');
});

test('identical files share one stored copy, which goes when the last upload does', function () {
    $library = app(UploadLibrary::class);
    $first = $library->storeBytes('same bytes', 'a.txt', 'text/plain');
    $second = $library->storeBytes('same bytes', 'b.txt', 'text/plain');

    expect($second->path)->toBe($first->path);

    $library->delete($first);
    Storage::disk('public')->assertExists($second->path);
    $library->delete($second);
    Storage::disk('public')->assertMissing($second->path);
});

test('staff browse and find files in one list', function () {
    $staff = User::factory()->withTwoFactor()->create();
    $staff->groups()->attach(Group::staff());
    app(UploadLibrary::class)->storeBytes('x', 'needle.txt', 'text/plain');
    app(UploadLibrary::class)->storeBytes('y', 'hay.txt', 'text/plain');

    $this->actingAs($staff)->get('/staff/uploads?q=need')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('staff/Uploads')->has('uploads', 1)->where('uploads.0.name', 'needle.txt'));

    $this->actingAs(User::factory()->create())->get('/staff/uploads')->assertForbidden();
});

test('/files/{id} sends the reader to the file and counts it', function () {
    $upload = app(UploadLibrary::class)->storeBytes('x', 'a.txt', 'text/plain');

    $this->get("/files/{$upload->id}/a")->assertRedirect($upload->url());
    expect($upload->fresh()->downloads)->toBe(1);
});
