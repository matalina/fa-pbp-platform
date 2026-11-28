<?php

namespace App\Http\Controllers\Admin;

use App\Accounts\MergeAccounts;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Merge accounts: pick the old login and the current one, choose how the
 * old one comes over, see what will change, then confirm.
 */
class MergeController extends Controller
{
    public function show(Request $request, MergeAccounts $merge): Response
    {
        $sourceName = trim((string) $request->query('source', ''));
        $targetName = trim((string) $request->query('target', ''));
        $mode = $request->query('mode') === MergeAccounts::AS_PERSON ? MergeAccounts::AS_PERSON : MergeAccounts::AS_CHARACTER;
        $preview = null;
        $problem = null;

        if ($sourceName !== '' && $targetName !== '') {
            $source = $this->find($sourceName);
            $target = $this->find($targetName);

            $problem = match (true) {
                $source === null => "No account is called “{$sourceName}”.",
                $target === null => "No account is called “{$targetName}”.",
                default => $merge->refusal($source, $target, $mode),
            };

            if ($problem === null && $source !== null && $target !== null) {
                $preview = [
                    'source' => ['id' => $source->id, 'name' => $source->name, 'url' => "/staff/members/{$source->id}"],
                    'target' => ['id' => $target->id, 'name' => $target->name, 'url' => "/staff/members/{$target->id}"],
                    'counts' => $merge->preview($source, $target, $mode),
                ];
            }
        }

        return Inertia::render('admin/Merge', [
            'form' => ['source' => $sourceName, 'target' => $targetName, 'mode' => $mode],
            'preview' => $preview,
            'problem' => $problem,
        ]);
    }

    public function store(Request $request, MergeAccounts $merge): RedirectResponse
    {
        $data = $request->validate([
            'source' => ['required', 'integer', Rule::exists('users', 'id')],
            'target' => ['required', 'integer', Rule::exists('users', 'id')],
            'mode' => ['required', Rule::in([MergeAccounts::AS_CHARACTER, MergeAccounts::AS_PERSON])],
        ]);

        $source = User::query()->findOrFail((int) $data['source']);
        $target = User::query()->findOrFail((int) $data['target']);
        $problem = $merge->refusal($source, $target, $data['mode']);

        if ($problem !== null) {
            return back()->withErrors(['source' => $problem]);
        }

        $name = $source->name;
        $merge->merge($source, $target, $data['mode'], $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => "Merged {$name} into {$target->name}."]);

        return redirect("/staff/members/{$target->id}");
    }

    private function find(string $name): ?User
    {
        return ctype_digit($name) ? User::query()->find((int) $name) : User::findByName($name);
    }
}
