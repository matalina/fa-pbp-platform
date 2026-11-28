<?php

namespace App\Http\Middleware;

use App\Enums\ApprovalStatus;
use App\Enums\CharacterStatus;
use App\Enums\Permission;
use App\Models\Character;
use App\Models\ClaimRequest;
use App\Models\User;
use App\Support\Appearance;
use App\Support\SiteSettings;
use App\Support\Timezones;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    public function __construct(
        private Appearance $appearance,
        private Timezones $timezones,
        private SiteSettings $settings,
    ) {}

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    /**
     * What the account menu offers staff, with the queue's waiting count.
     *
     * @return array{pendingApprovals: int, characters: bool}|null
     */
    private function staffProps(?User $user): ?array
    {
        if ($user === null || ! $user->can('review-queue')) {
            return null;
        }

        $accounts = $user->can(Permission::ApproveAccounts->value)
            ? User::where('approval_status', ApprovalStatus::Pending)->whereNotNull('email_verified_at')
                ->whereNull('deleted_member_at')->count()
            : 0;
        $characters = $user->can(Permission::ApproveCharacters->value);

        return [
            'pendingApprovals' => $accounts + ($characters
                ? Character::where('status', CharacterStatus::Pending)->count() + ClaimRequest::where('status', ClaimRequest::PENDING)->count()
                : 0),
            'characters' => $characters,
        ];
    }

    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'appearance' => $this->appearance->forPage($request),
            'timezone' => $this->timezones->for($request->user()),
            'site' => [
                'gameYear' => $this->settings->gameYear(),
            ],
            'staff' => fn () => $this->staffProps($request->user()),
        ];
    }
}
