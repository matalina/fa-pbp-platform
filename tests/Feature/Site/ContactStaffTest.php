<?php

use App\Models\User;
use App\Notifications\ContactMessage;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Notification::fake();
    $this->staff = User::factory()->create(['name' => 'Ascendancy', 'email' => 'staff@example.test']);
});

test('signed-in members start a private message to the staff account', function () {
    $this->actingAs(User::factory()->create())->get('/contact-staff')->assertRedirect("/messages/new?to={$this->staff->id}");
});

test('visitors get a form that emails staff, with a reply-to, and nothing is stored', function () {
    $this->get('/contact-staff')->assertOk()->assertInertia(fn (Assert $page) => $page->component('site/Contact')->where('canSend', true));

    $this->post('/contact-staff', ['name' => 'Mira', 'email' => 'mira@example.test', 'message' => 'How do I join the game?', 'website' => ''])
        ->assertRedirect('/contact-staff')->assertSessionHasNoErrors();

    Notification::assertSentOnDemand(ContactMessage::class, function (ContactMessage $message, array $channels, AnonymousNotifiable $to) {
        $mail = $message->toMail($to);

        return $to->routes['mail'] === 'staff@example.test' && $mail->replyTo[0] === ['mira@example.test', 'Mira'] && $message->body === 'How do I join the game?';
    });
});

test('FA_CONTACT_EMAIL sends it elsewhere', function () {
    config(['fa.contact.email' => 'admin@example.test']);
    $this->post('/contact-staff', ['name' => 'Mira', 'email' => 'mira@example.test', 'message' => 'How do I join the game?']);

    Notification::assertSentOnDemand(ContactMessage::class, fn ($m, $c, AnonymousNotifiable $to) => $to->routes['mail'] === 'admin@example.test');
});

test('the hidden field catches bots, and bad input is refused', function () {
    $this->post('/contact-staff', ['name' => 'Bot', 'email' => 'bot@example.test', 'message' => 'Buy cheap things now!', 'website' => 'https://spam.example'])
        ->assertRedirect('/contact-staff');
    $this->post('/contact-staff', ['name' => '', 'email' => 'not-an-email', 'message' => 'Hi'])->assertSessionHasErrors(['name', 'email', 'message']);

    Notification::assertNothingSent();
});

test('the form is rate limited', function () {
    foreach (range(1, 3) as $i) {
        $this->post('/contact-staff', ['name' => 'Mira', 'email' => 'mira@example.test', 'message' => "Message number {$i} here."])->assertRedirect();
    }

    $this->post('/contact-staff', ['name' => 'Mira', 'email' => 'mira@example.test', 'message' => 'One message too many.'])->assertStatus(429);
});

test('without an address the form says it isn’t set up', function () {
    $this->staff->forceFill(['name' => 'Someone else'])->save();
    config(['fa.defaults.contact_account' => 'Nobody']);

    $this->get('/contact-staff')->assertInertia(fn (Assert $page) => $page->where('canSend', false));
});
