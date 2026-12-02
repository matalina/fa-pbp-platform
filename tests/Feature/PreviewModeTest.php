<?php

use App\Http\Middleware\PreviewMode;
use App\Jobs\SendDiscordMessage;
use App\Models\DiscordChannel;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

test('off by default: sign-ups open, no banner, robots allowed', function () {
    $this->get('/register')->assertOk();
    $this->get('/')->assertInertia(fn (Assert $p) => $p->where('preview', null))
        ->assertHeaderMissing('X-Robots-Tag');
    $this->get('/robots.txt')->assertSee("Disallow:\n", false)->assertDontSee('Disallow: /', false);
});

describe('in preview mode', function () {
    beforeEach(fn () => config(['fa.preview.enabled' => true, 'fa.preview.feedback_url' => 'https://discord.gg/example']));

    test('every page carries the banner with the feedback link, and asks not to be indexed', function () {
        $this->get('/')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertInertia(fn (Assert $p) => $p->where('preview', ['feedbackUrl' => 'https://discord.gg/example']));

        $this->get('/robots.txt')->assertSee("User-agent: *\nDisallow: /", false)->assertDontSee('Sitemap');
    });

    test('sign-ups are closed and point members at their forum login', function () {
        $this->get('/register')->assertRedirect('/login')->assertSessionHas('status', PreviewMode::NO_SIGNUPS);

        $this->post('/register', [
            'name' => 'Newcomer', 'email' => 'new@example.com',
            'password' => 'a-long-password-1', 'password_confirmation' => 'a-long-password-1',
        ])->assertRedirect('/login');

        expect(User::where('email', 'new@example.com')->exists())->toBeFalse();
    });

    test('nothing is posted to Discord', function () {
        Http::fake();
        $channel = DiscordChannel::create(['name' => 'IC', 'webhook_url' => 'https://discord.com/api/webhooks/1/fake', 'send_threads' => true]);

        (new SendDiscordMessage($channel->id, ['content' => 'hello']))->handle();

        Http::assertNothingSent();
    });
});
