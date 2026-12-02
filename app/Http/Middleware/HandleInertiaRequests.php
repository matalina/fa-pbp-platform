<?php

namespace App\Http\Middleware;

use App\Chat\ChatAccess;
use App\Enums\ApprovalStatus;
use App\Enums\CharacterStatus;
use App\Enums\Permission;
use App\Forums\ForumAccess;
use App\Http\Controllers\Moderation\ReportController;
use App\Messages\Inbox;
use App\Messages\MessageAccess;
use App\Models\Character;
use App\Models\ClaimRequest;
use App\Models\Report;
use App\Models\User;
use App\Moderation\Suspensions;
use App\Notifications\Notifier;
use App\Online\OnlineList;
use App\Support\Appearance;
use App\Support\SiteSettings;
use App\Support\Timezones;
use App\Wiki\WikiAccess;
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
     * @return array{pendingApprovals: int, characters: bool, review: bool, moderates: bool, openReports: int, manageForums: bool, isStaff: bool, uploads: bool}|null
     */
    private function staffProps(?User $user): ?array
    {
        $moderates = $user !== null && $user->can('moderate-any');

        if ($user === null || (! $user->can('review-queue') && ! $moderates)) {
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
            'review' => $user->can('review-queue'),
            'moderates' => $moderates,
            'openReports' => $moderates
                ? Report::where('status', Report::OPEN)
                    ->where(fn ($query) => ReportController::visibleTo($query, app(ForumAccess::class)->moderatedIds($user), app(MessageAccess::class)->moderatesMessages($user), app(ChatAccess::class)->moderatedIds($user)))
                    ->count()
                : 0,
            'manageForums' => $user->can(Permission::ManageGroups->value),
            'isStaff' => $user->isStaff(),
            'uploads' => $user->can(Permission::ModerateForums->value),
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
            // A suspended member's banner: what they can't do, and until when.
            'preview' => PreviewMode::on() ? ['feedbackUrl' => config('fa.preview.feedback_url') ?: null] : null,
            'suspension' => fn () => app(Suspensions::class)->summary($request->user()),
            'appearance' => $this->appearance->forPage($request),
            'timezone' => $this->timezones->for($request->user()),
            'site' => [
                'gameYear' => $this->settings->gameYear(),
                // For canonical links and link previews.
                'url' => rtrim((string) config('app.url'), '/'),
            ],
            // Site editors find the site pages from their account menu.
            'sitePages' => fn () => app(WikiAccess::class)->editsSitePages($request->user()),
            'staff' => fn () => $this->staffProps($request->user()),
            // Who's online, for the footer: counts, and names for members.
            'online' => fn () => app(OnlineList::class)->footer($request->user()),
            // The bell's unread count (it then updates live).
            'notifications' => fn () => $request->user() !== null
                ? ['unread' => app(Notifier::class)->unreadCount($request->user())]
                : null,
            // Conversations with unread private messages, for the header.
            'messages' => fn () => $request->user() !== null
                ? ['unread' => app(Inbox::class)->unreadCount($request->user())]
                : null,
            // Live updates: the Reverb app key (public by design) for signed-in members.
            'realtime' => fn () => $request->user() !== null && config('broadcasting.default') === 'reverb' && config('broadcasting.connections.reverb.key')
                ? ['key' => (string) config('broadcasting.connections.reverb.key')]
                : null,
        ];
    }
}
