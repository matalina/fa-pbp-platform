<?php

namespace App\Http\Controllers;

use App\Enums\NotificationKind;
use App\Models\UserNotification;
use App\Notifications\NotificationPresenter;
use App\Notifications\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The bell: the member's notifications, opening one (which marks it
 * read), mark read and mark all read, and the per-kind settings.
 */
class NotificationController extends Controller
{
    public const PER_PAGE = 30;

    public const RECENT = 10;

    public function __construct(private Notifier $notifier, private NotificationPresenter $presenter) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $unreadOnly = $request->boolean('unread');
        $page = UserNotification::query()
            ->where('user_id', $user->id)
            ->when($unreadOnly, fn ($query) => $query->whereNull('read_at'))
            ->latest('updated_at')->latest('id')
            ->paginate(self::PER_PAGE)->withQueryString();

        return Inertia::render('notifications/Index', [
            'items' => $this->presenter->present($user, $page->getCollection()),
            'unreadOnly' => $unreadOnly,
            'unread' => $this->notifier->unreadCount($user),
            'pagination' => ['current' => $page->currentPage(), 'last' => $page->lastPage()],
        ]);
    }

    /**
     * The bell's drop-down: the latest few, fetched when it opens.
     */
    public function recent(Request $request): JsonResponse
    {
        $user = $request->user();
        $latest = UserNotification::query()->where('user_id', $user->id)
            ->latest('updated_at')->latest('id')->limit(self::RECENT)->get();

        return response()->json([
            'items' => $this->presenter->present($user, $latest),
            'unread' => $this->notifier->unreadCount($user),
        ]);
    }

    /**
     * Opening a notification marks it read and goes straight to the item.
     */
    public function open(Request $request, int $notification): RedirectResponse
    {
        $model = $this->own($request, $notification);
        $url = $this->presenter->stillVisible($request->user(), $model) ? $this->presenter->target($model) : null;

        $this->notifier->markRead($model);

        if ($url === null) {
            $model->delete();
            Inertia::flash('toast', ['type' => 'info', 'message' => 'That is no longer available.']);

            return redirect('/notifications');
        }

        return redirect($url);
    }

    public function read(Request $request, int $notification): JsonResponse|RedirectResponse
    {
        $this->notifier->markRead($this->own($request, $notification));

        return $request->wantsJson()
            ? response()->json(['unread' => $this->notifier->unreadCount($request->user())])
            : back();
    }

    public function readAll(Request $request): JsonResponse|RedirectResponse
    {
        $this->notifier->markAllRead($request->user());

        return $request->wantsJson() ? response()->json(['unread' => 0]) : back();
    }

    public function settings(Request $request): Response
    {
        $user = $request->user();
        $off = $user->notifications_off ?? [];

        return Inertia::render('settings/Notifications', [
            'kinds' => collect(NotificationKind::cases())
                ->filter(fn (NotificationKind $kind) => $kind->appliesTo($user))
                ->map(fn (NotificationKind $kind) => [
                    'kind' => $kind->value,
                    'label' => $kind->label(),
                    'on' => ! in_array($kind->value, $off, true),
                ])->values()->all(),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'on' => ['present', 'array'],
            'on.*' => ['string', Rule::enum(NotificationKind::class)],
        ]);

        $off = collect(NotificationKind::cases())
            ->map(fn (NotificationKind $kind) => $kind->value)
            ->diff($data['on'])
            ->values()->all();

        $request->user()->forceFill(['notifications_off' => $off === [] ? null : $off])->save();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Notification settings saved.']);

        return to_route('notification-settings.edit');
    }

    private function own(Request $request, int $id): UserNotification
    {
        return UserNotification::query()->where('user_id', $request->user()->id)->findOrFail($id);
    }
}
