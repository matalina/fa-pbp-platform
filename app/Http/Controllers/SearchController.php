<?php

namespace App\Http\Controllers;

use App\Forums\ForumAccess;
use App\Mentions\Mentions;
use App\Models\Forum;
use App\Search\Search;
use App\Search\SearchArea;
use App\Search\SearchQuery;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The search page: everything at once (a few of each area), or one area
 * page by page, with filters for forum, who it was posted as and dates.
 */
class SearchController extends Controller
{
    public const PER_AREA = 5;

    public const PER_PAGE = 20;

    public function __invoke(Request $request, Search $search, ForumAccess $access, Mentions $mentions): Response
    {
        $viewer = $request->user();
        $areas = $search->areas($viewer);
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:200'],
            'area' => ['nullable', 'string'],
            'forum' => ['nullable', 'integer'],
            'by' => ['nullable', 'string', 'max:80'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $area = isset($data['area'], $areas[$data['area']]) ? $data['area'] : 'all';
        $byText = trim((string) ($data['by'] ?? ''));
        $by = $byText === '' ? null : $mentions->findExact($byText);
        $forum = isset($data['forum']) ? $access->find((int) $data['forum']) : null;

        $query = new SearchQuery(
            text: trim((string) ($data['q'] ?? '')),
            forumId: $forum !== null && $access->canView($viewer, $forum) ? $forum->id : null,
            by: $by,
            from: isset($data['from']) ? Carbon::parse($data['from']) : null,
            to: isset($data['to']) ? Carbon::parse($data['to']) : null,
        );

        $results = [];

        if (! $query->isEmpty() && ($byText === '' || $by !== null)) {
            $chosen = $area === 'all' ? $areas : [$area => $areas[$area]];

            foreach ($chosen as $key => $handler) {
                $page = $this->run($handler, $query, $viewer, $area === 'all' ? self::PER_AREA : self::PER_PAGE, $area === 'all' ? 1 : (int) ($data['page'] ?? 1));
                $results[] = ['key' => $key, 'label' => $handler->label(), ...$page];
            }
        }

        return Inertia::render('search/Index', [
            'query' => [
                'q' => $query->text,
                'area' => $area,
                'forum' => $query->forumId,
                'by' => $byText,
                'from' => $data['from'] ?? null,
                'to' => $data['to'] ?? null,
            ],
            'byNotFound' => $byText !== '' && $by === null,
            'areas' => collect($areas)->map(fn (SearchArea $a) => ['key' => $a->key(), 'label' => $a->label()])->values()->all(),
            'forums' => $access->all()
                ->filter(fn (Forum $f) => $access->canView($viewer, $f))
                ->map(fn (Forum $f) => ['id' => $f->id, 'name' => str_repeat('— ', count($f->ancestorIds())).$f->name])
                ->values()->all(),
            'results' => $results,
            'searched' => ! $query->isEmpty(),
        ]);
    }

    /**
     * @return array{items: array<int, mixed>, total: int, current: int, last: int}
     */
    private function run(SearchArea $area, SearchQuery $query, mixed $viewer, int $perPage, int $page): array
    {
        $found = $area->search($query, $viewer, $perPage, $page);

        return [
            'items' => $found->items(),
            'total' => $found->total(),
            'current' => $found->currentPage(),
            'last' => $found->lastPage(),
        ];
    }
}
