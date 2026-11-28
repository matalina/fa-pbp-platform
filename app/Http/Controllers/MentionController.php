<?php

namespace App\Http\Controllers;

use App\Mentions\Mentions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The @mention autocomplete, and the link a mention has in the editor's
 * preview (pages link straight to the profile).
 */
class MentionController extends Controller
{
    public function __construct(private Mentions $mentions) {}

    public function suggest(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'max:80']]);

        return response()->json(['results' => $this->mentions->suggest($data['q'])]);
    }

    public function show(string $kind, int $id): RedirectResponse
    {
        $url = $this->mentions->url($kind, $id);
        abort_if($url === null, 404);

        return redirect($url);
    }
}
