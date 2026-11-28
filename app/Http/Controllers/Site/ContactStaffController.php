<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\ContactMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Contact staff". Signed-in members start a private message to the
 * staff account (the Ascendancy). Visitors get a short email form (name,
 * email, message) that goes to the site's admin address; nothing is kept.
 */
class ContactStaffController extends Controller
{
    /** The hidden field bots fill in and people don't. */
    public const TRAP = 'website';

    public function show(Request $request): Response|RedirectResponse
    {
        if ($request->user() !== null) {
            $staff = self::staffAccount();

            return redirect($staff !== null && $staff->id !== $request->user()->id
                ? "/messages/new?to={$staff->id}"
                : '/messages/new');
        }

        return Inertia::render('site/Contact', ['canSend' => self::address() !== null]);
    }

    public function send(Request $request): RedirectResponse
    {
        if ($request->user() !== null) {
            return redirect('/contact-staff');
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:191'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            self::TRAP => ['nullable', 'string'],
        ], [
            'message.min' => 'Please write a little more.',
        ]);

        $address = self::address();
        abort_if($address === null, 503);

        // A bot filled in the hidden field: say thanks and send nothing.
        if (blank($data[self::TRAP] ?? null)) {
            Notification::route('mail', $address)
                ->notify(new ContactMessage(trim($data['name']), $data['email'], trim($data['message'])));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Thanks: your message is on its way to staff.']);

        return redirect('/contact-staff');
    }

    /**
     * Where the form's emails go: FA_CONTACT_EMAIL, or the staff account's own email.
     */
    private static function address(): ?string
    {
        $configured = config('fa.contact.email');

        if (is_string($configured) && filter_var($configured, FILTER_VALIDATE_EMAIL)) {
            return $configured;
        }

        $email = self::staffAccount()?->email;

        return is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    private static function staffAccount(): ?User
    {
        return User::findByName((string) config('fa.defaults.contact_account', 'Ascendancy'));
    }
}
