<?php

namespace App\Http\Controllers\Staff;

use App\Chat\ChatAnnouncer;
use App\Chat\ChatBot;
use App\Http\Controllers\Controller;
use App\Models\ChatBotLine;
use App\Models\ChatChannel;
use App\Rules\LibraryAvatar;
use App\Support\SiteSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Staff run FAbot: its name and avatar, whether it announces new forum
 * posts in the default channel, and its welcomes and sayings. Which
 * channels it speaks in is set on each channel.
 */
class ChatBotController extends Controller
{
    public function edit(ChatBot $bot, ChatAnnouncer $announcer): Response
    {
        return Inertia::render('staff/ChatBot', [
            'bot' => [
                'name' => $bot->name(),
                'avatar' => $bot->avatar(),
                'announce' => $announcer->enabled(),
            ],
            'defaultChannel' => ChatChannel::query()->where('is_default', true)->value('name'),
            'channels' => ChatChannel::query()->orderBy('name')->get(['name', 'bot_enabled'])
                ->map(fn (ChatChannel $c) => ['name' => $c->name, 'botEnabled' => $c->bot_enabled])->all(),
            'lines' => ChatBotLine::query()->orderBy('kind')->orderBy('id')->get()
                ->map(fn (ChatBotLine $l) => ['id' => $l->id, 'kind' => $l->kind, 'text' => $l->text])->all(),
        ]);
    }

    public function update(Request $request, SiteSettings $settings, ChatBot $bot): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:30', 'regex:/^[\p{L}\p{N}][\p{L}\p{N} _\-]*$/u'],
            'avatar' => ['nullable', 'string', 'max:255', new LibraryAvatar($request->user(), $bot->avatar())],
            'announce' => ['boolean'],
        ], ['name.regex' => 'Use letters, numbers, spaces, dashes or underscores.']);

        $settings->set(ChatBot::NAME_SETTING, trim($data['name']));
        $settings->set(ChatBot::AVATAR_SETTING, $data['avatar'] ?? null);
        $settings->set(ChatAnnouncer::SETTING, (bool) ($data['announce'] ?? false));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Saved.']);

        return to_route('staff.chat.bot');
    }

    public function storeLine(Request $request): RedirectResponse
    {
        $data = $this->validatedLine($request);
        ChatBotLine::create($data);

        return to_route('staff.chat.bot');
    }

    public function updateLine(Request $request, ChatBotLine $line): RedirectResponse
    {
        $line->update($this->validatedLine($request));

        return to_route('staff.chat.bot');
    }

    public function destroyLine(ChatBotLine $line): RedirectResponse
    {
        $line->delete();

        return to_route('staff.chat.bot');
    }

    /**
     * @return array{kind: string, text: string}
     */
    private function validatedLine(Request $request): array
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in([ChatBotLine::WELCOME, ChatBotLine::SAYING])],
            'text' => ['required', 'string', 'max:300'],
        ], ['text.required' => 'Write what FAbot says.']);

        return ['kind' => $data['kind'], 'text' => trim($data['text'])];
    }
}
