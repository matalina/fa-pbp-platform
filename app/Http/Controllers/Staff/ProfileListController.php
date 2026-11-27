<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\ProfileOption;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The staff-managed Loyalty and Talents lists the profile form offers.
 */
class ProfileListController extends Controller
{
    public function index(): Response
    {
        $counts = DB::table('character_profile_option')
            ->selectRaw('profile_option_id, count(*) as total')
            ->groupBy('profile_option_id')
            ->pluck('total', 'profile_option_id');

        $lists = [];

        foreach (ProfileOption::KINDS as $kind) {
            $lists[$kind] = ProfileOption::query()->ofKind($kind)->get()
                ->map(fn (ProfileOption $o) => ['id' => $o->id, 'name' => $o->name, 'used' => (int) ($counts[$o->id] ?? 0)])
                ->all();
        }

        return Inertia::render('staff/ProfileLists', ['lists' => $lists]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(ProfileOption::KINDS)],
            'name' => ['required', 'string', 'max:80', $this->unique($request->input('kind'))],
        ]);

        ProfileOption::create([
            ...$data,
            'position' => (int) ProfileOption::where('kind', $data['kind'])->max('position') + 1,
        ]);

        return back();
    }

    public function update(Request $request, ProfileOption $option): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', $this->unique($option->kind, $option->id)],
        ]);

        $option->update($data);

        return back();
    }

    public function move(Request $request, ProfileOption $option): RedirectResponse
    {
        $direction = $request->validate(['direction' => ['required', 'in:up,down']])['direction'];
        $list = ProfileOption::query()->ofKind($option->kind)->get()->values();
        $index = $list->search(fn (ProfileOption $o) => $o->id === $option->id);
        $swap = $direction === 'up' ? $index - 1 : $index + 1;

        if ($index !== false && $list->has($swap)) {
            $ordered = $list->all();
            [$ordered[$index], $ordered[$swap]] = [$ordered[$swap], $ordered[$index]];

            foreach ($ordered as $position => $item) {
                $item->forceFill(['position' => $position])->save();
            }
        }

        return back();
    }

    /**
     * Removing a value takes it off every profile that chose it.
     */
    public function destroy(ProfileOption $option): RedirectResponse
    {
        $option->delete();

        return back();
    }

    private function unique(mixed $kind, ?int $ignore = null): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($kind, $ignore) {
            $exists = ProfileOption::where('kind', $kind)
                ->where('name_key', mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $value))))
                ->when($ignore, fn ($q) => $q->whereKeyNot($ignore))
                ->exists();

            if ($exists) {
                $fail('That value is already on the list.');
            }
        };
    }
}
