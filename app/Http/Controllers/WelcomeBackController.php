<?php

namespace App\Http\Controllers;

use App\Characters\CharacterClaim;
use App\Concerns\ProfileValidationRules;
use App\Forums\Identity;
use App\Models\Character;
use App\Models\ClaimRequest;
use App\Models\User;
use App\Rules\ReadableSpeechColour;
use App\Support\Appearance;
use App\Support\SiteSettings;
use App\Support\Timezones;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Welcome back page: the first time an existing member signs in to
 * the new site, it fills in what the old systems never knew. Birthdate and
 * the Rules and Terms are required; every other step can be skipped and
 * finished later (Settings links back here).
 */
class WelcomeBackController extends Controller
{
    use ProfileValidationRules;

    /** Profile fields worth filling in, by label, when the import left them empty. */
    private const FIELDS = [
        'age' => 'Age',
        'origin' => 'Origin',
        'occupation' => 'Occupation',
        'physical_description' => 'Physical description',
        'psychological_description' => 'Psychological description',
        'powers' => 'Powers and supernatural abilities',
    ];

    public function show(Request $request, SiteSettings $settings): Response
    {
        $user = $request->user();
        $characters = $user->characters()->orderBy('first_name')->orderBy('last_name')->get();

        return Inertia::render('WelcomeBack', [
            'required' => [
                'done' => $user->hasRequiredWelcome(),
                'hasBirthdate' => $user->birthdate !== null,
                'minimumAge' => (int) config('fa.signup.minimum_age', 13),
            ],
            'account' => [
                'name' => $user->name,
                'renamed' => $user->name_changed_at !== null,
            ],
            'characters' => $characters->map(fn (Character $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'formerName' => $c->former_name,
                'url' => $c->url(),
                'status' => $c->status->value,
                'avatar' => Identity::avatarUrl($c->avatar),
                'initials' => Identity::initials($c->name),
                'light' => $c->speech_color_light,
                'dark' => $c->speech_color_dark,
                'missing' => collect(self::FIELDS)->filter(fn (string $label, string $field) => blank($c->{$field}))->values()->all(),
            ])->all(),
            'requests' => ClaimRequest::where('user_id', $user->id)->latest()->get()
                ->map(fn (ClaimRequest $r) => ['id' => $r->id, 'name' => $r->character_name, 'status' => $r->status, 'note' => $r->handled_note])->all(),
            'settings' => [
                'timezone' => $user->timezone,
                'appearance' => $user->appearance,
                'subscribeOnPost' => $user->subscribe_on_post,
            ],
            'timezones' => Timezones::grouped(),
            'siteTimezone' => $settings->defaultTimezone(),
            'siteAppearance' => $settings->defaultAppearance(),
            'welcomed' => $user->welcomed_at !== null,
            'links' => ['rules' => route('rules'), 'terms' => route('terms')],
        ]);
    }

    public function required(Request $request): RedirectResponse
    {
        $user = $request->user();
        $minimumAge = (int) config('fa.signup.minimum_age', 13);

        $data = $request->validate([
            'birthdate' => [$user->birthdate ? 'nullable' : 'required', 'date_format:Y-m-d', 'after:1900-01-01',
                'before_or_equal:'.now()->subYears($minimumAge)->toDateString()],
            'rules' => ['accepted'],
            'terms' => ['accepted'],
        ], [
            'birthdate.before_or_equal' => "Members must be at least {$minimumAge}. If that’s wrong, contact staff.",
            'rules.accepted' => 'Please confirm you have read the rules.',
            'terms.accepted' => 'Please agree to the Terms of Service.',
        ]);

        $user->forceFill([
            'birthdate' => $user->birthdate ?? $data['birthdate'],
            'rules_version' => config('fa.agreements.rules_version'),
            'rules_accepted_at' => now(),
            'terms_version' => config('fa.agreements.terms_version'),
            'terms_accepted_at' => now(),
        ])->save();

        return back();
    }

    /**
     * The name the account goes by. Choosing it here is free; after that,
     * renames are once a month from Settings.
     */
    public function name(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate(['name' => $this->nameRules($user->id)]);

        if (User::keyFor($data['name']) !== $user->name_key) {
            $user->forceFill(['name' => $data['name'], 'name_changed_at' => now()])->save();
        }

        return back();
    }

    /**
     * "This character is missing": the old account's name and password
     * move an unused old login's character here.
     */
    public function claim(Request $request, CharacterClaim $claims): RedirectResponse
    {
        $user = $request->user();
        $key = 'claim:'.$user->id;

        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw ValidationException::withMessages(['claim_name' => 'Too many tries. Wait a few minutes, or ask staff instead.']);
        }

        $data = $request->validate([
            'claim_name' => ['required', 'string', 'max:120'],
            'claim_password' => ['required', 'string', 'max:200'],
        ]);

        $character = $claims->find($data['claim_name']);

        if ($character === null || ! $claims->passwordMatches($character, $data['claim_password'])) {
            RateLimiter::hit($key, 600);

            throw ValidationException::withMessages(['claim_name' => 'That name and password don’t match an old account. Check them, or ask staff instead.']);
        }

        if (($refusal = $claims->refusal($character, $user)) !== null) {
            throw ValidationException::withMessages(['claim_name' => $refusal]);
        }

        $claims->takeOverLogin($character, $user, $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$character->name} is on your login now, with their posts."]);

        return back();
    }

    public function requestClaim(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'character_name' => ['required', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        abort_if(ClaimRequest::where('user_id', $request->user()->id)->where('status', ClaimRequest::PENDING)->count() >= 10, 429);

        ClaimRequest::create(['user_id' => $request->user()->id, ...$data]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Sent to staff. They’ll move the character once they’ve checked.']);

        return back();
    }

    public function colours(Request $request, Character $character): RedirectResponse
    {
        abort_unless($character->user_id === $request->user()->id, 403);

        $data = $request->validate([
            'speech_color_light' => ['nullable', new ReadableSpeechColour('light')],
            'speech_color_dark' => ['nullable', new ReadableSpeechColour('dark')],
        ]);

        $character->forceFill([
            'speech_color_light' => isset($data['speech_color_light']) ? strtoupper($data['speech_color_light']) : null,
            'speech_color_dark' => isset($data['speech_color_dark']) ? strtoupper($data['speech_color_dark']) : null,
        ])->save();

        return back();
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'timezone' => ['nullable', 'timezone:all'],
            'appearance' => ['nullable', 'in:'.implode(',', Appearance::CHOICES)],
            'subscribe_on_post' => ['boolean'],
        ]);

        $request->user()->forceFill([
            'timezone' => $data['timezone'] ?? null,
            'appearance' => $data['appearance'] ?? null,
            'subscribe_on_post' => (bool) ($data['subscribe_on_post'] ?? false),
        ])->save();

        return back();
    }

    /**
     * Done, or "skip the rest for now": the page stops opening by itself.
     */
    public function finish(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user->hasRequiredWelcome()) {
            throw ValidationException::withMessages(['rules' => 'Your birthdate and the Rules and Terms come first.']);
        }

        $user->forceFill(['welcomed_at' => $user->welcomed_at ?? now()])->save();

        return redirect('/');
    }
}
