<?php

namespace App\Http\Controllers\Forums;

use App\Formatting\CharacterTags;
use App\Formatting\Formatter;
use App\Formatting\FormatterConfig;
use App\Formatting\PostFormatter;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Wiki\WikiEditController;
use App\Mentions\Mentions;
use App\Models\Character;
use App\Models\Conversation;
use App\Models\Draft;
use App\Models\Post;
use App\Models\Thread;
use App\Models\WikiPage;
use App\Wiki\WikiHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * What the post editor needs: the preview script, character colours for
 * the preview, and drafts that save themselves.
 */
class EditorController extends Controller
{
    /**
     * s9e/TextFormatter's JavaScript port, so the preview matches the post.
     */
    public function script(Formatter $formatter, string $flavour): Response
    {
        abort_unless(in_array($flavour, FormatterConfig::FLAVOURS, true), 404);

        return response($formatter->javascript($flavour), 200, [
            'Content-Type' => 'text/javascript; charset=utf-8',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    /**
     * Characters named in [speech=…] and friends, for the preview: which
     * character was matched, and its colours.
     */
    public function characters(Request $request): JsonResponse
    {
        $data = $request->validate([
            'who' => ['required', 'array', 'max:20'],
            'who.*' => ['string', 'max:120'],
        ]);

        $out = [];

        foreach ($data['who'] as $who) {
            $id = CharacterTags::lookup(trim($who));
            $character = $id ? Character::find($id) : null;
            $out[$who] = $character === null ? null : [
                'id' => $character->id,
                'name' => $character->name,
                'light' => $character->speech_color_light,
                'dark' => $character->speech_color_dark,
            ];
        }

        return response()->json($out);
    }

    public function saveDraft(Request $request): JsonResponse
    {
        $data = $request->validate([
            'key' => ['required', 'string', 'regex:'.Draft::KEY_PATTERN],
            'subject' => ['nullable', 'string', 'max:200'],
            // Block-editor pages are longer than posts.
            'message' => ['present', 'nullable', 'string', 'max:'.(preg_match('/^(wiki|bio|page):/', (string) $request->input('key')) ? WikiEditController::MAX_CONTENT : PostingController::MAX_MESSAGE)],
            'identity' => ['nullable', 'string', 'max:40'],
        ]);

        if (trim((string) $data['message']) === '' && trim((string) ($data['subject'] ?? '')) === '') {
            Draft::forget($request->user(), $data['key']);

            return response()->json(['savedAt' => null]);
        }

        $draft = Draft::query()->updateOrCreate(
            ['user_id' => $request->user()->id, 'key' => $data['key']],
            ['subject' => $data['subject'] ?? null, 'message' => (string) $data['message'], 'identity' => $data['identity'] ?? null],
        );
        $draft->touch();

        return response()->json(['savedAt' => $draft->updated_at?->toIso8601String()]);
    }

    public function deleteDraft(Request $request, int $draft): RedirectResponse
    {
        Draft::query()->where('user_id', $request->user()->id)->whereKey($draft)->delete();

        return back();
    }

    /**
     * Your drafts, under your account.
     */
    public function drafts(Request $request): InertiaResponse
    {
        $drafts = Draft::query()->where('user_id', $request->user()->id)->latest('updated_at')->get();

        return Inertia::render('forums/Drafts', [
            'drafts' => $drafts->map(function (Draft $draft) {
                [$kind, $id] = explode(':', $draft->key);
                [$where, $url] = match ($kind) {
                    'forum' => ['New thread', "/forums/{$id}/new"],
                    'thread' => ['Reply to '.(Thread::query()->whereKey((int) $id)->value('subject') ?? 'a thread'), "/forums/t/{$id}/last"],
                    'pm' => ['New private message', '/messages/new'],
                    'conversation' => ['Message in '.(Conversation::query()->whereKey((int) $id)->value('subject') ?? 'a conversation'), "/messages/{$id}/last"],
                    'message' => ['Edit of a private message', "/messages/m/{$id}"],
                    'wiki' => $id === '0' ? ['New wiki page', '/wiki/new'] : ['Edit of '.(WikiPage::query()->whereKey((int) $id)->value('title') ?? 'a wiki page'), '/wiki/'.(WikiPage::query()->whereKey((int) $id)->value('slug') ?? '').'/edit'],
                    'page' => $id === '0' ? ['New site page', '/pages/new'] : ['Edit of '.(WikiPage::query()->whereKey((int) $id)->value('title') ?? 'a site page'), '/pages/'.(WikiPage::query()->whereKey((int) $id)->value('slug') ?? '').'/edit'],
                    'bio' => ['Bio of '.(Character::query()->whereKey((int) $id)->value('name') ?? 'a character'), "/characters/{$id}/bio/edit"],
                    default => ['Edit of a post', "/forums/p/{$id}"],
                };

                return [
                    'id' => $draft->id,
                    'where' => $where,
                    'url' => $url,
                    'subject' => $draft->subject,
                    'excerpt' => mb_strimwidth(in_array($kind, ['wiki', 'bio', 'page'], true) ? WikiHtml::plainText($draft->message) : $draft->message, 0, 200, '…'),
                    'savedAt' => $draft->updated_at?->toIso8601String(),
                ];
            })->all(),
        ]);
    }

    /**
     * Server-side preview, used by tests and as a fallback when the
     * preview script can't load.
     */
    public function preview(Request $request, PostFormatter $formatter): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:'.PostingController::MAX_MESSAGE],
            'format' => ['nullable', 'in:mybb,mixed'],
            'character_id' => ['nullable', 'integer'],
        ]);

        $format = ($data['format'] ?? 'mixed') === 'mybb' ? Post::FORMAT_MYBB : Post::FORMAT_MIXED;
        $xml = $formatter->parse(app(Mentions::class)->normalise($data['message']), $format);
        $html = $formatter->finish([0 => app(Formatter::class)->render($xml)], [0 => $data['character_id'] ?? null])[0];

        return response()->json(['html' => $html]);
    }
}
