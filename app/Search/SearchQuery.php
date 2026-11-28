<?php

namespace App\Search;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What someone searched for, and the filters: area, forum, who it was
 * posted as, and dates. Knows how to match words on MySQL (full-text
 * indexes, natural word matching) and on SQLite (tests and CI), so each
 * area only says which columns to look in.
 */
class SearchQuery
{
    /** MySQL's full-text search skips these; requiring one would find nothing. */
    private const STOPWORDS = ['a', 'about', 'an', 'are', 'as', 'at', 'be', 'by', 'com', 'de', 'en', 'for', 'from', 'how', 'i', 'in', 'is', 'it', 'la', 'of', 'on', 'or', 'that', 'the', 'this', 'to', 'was', 'what', 'when', 'where', 'who', 'will', 'with', 'und', 'www'];

    /** InnoDB's shortest indexed word (innodb_ft_min_token_size). */
    private const MIN_WORD = 3;

    /**
     * @param  array{kind: string, id: int, name: string}|null  $by  posted as this character ("c") or account ("a")
     */
    public function __construct(
        public readonly string $text,
        public readonly ?int $forumId = null,
        public readonly ?array $by = null,
        public readonly ?Carbon $from = null,
        public readonly ?Carbon $to = null,
    ) {}

    public function isEmpty(): bool
    {
        return $this->words() === [] && $this->phrases() === [];
    }

    /**
     * The words searched for (quoted phrases aside), lower-case.
     *
     * @return array<int, string>
     */
    public function words(): array
    {
        $rest = (string) preg_replace('/"[^"]*"/u', ' ', $this->text);
        preg_match_all('/[\p{L}\p{N}][\p{L}\p{M}\p{N}\'’_-]*/u', mb_strtolower($rest), $matches);

        return array_values(array_unique($matches[0]));
    }

    /**
     * "Quoted phrases", searched for as written.
     *
     * @return array<int, string>
     */
    public function phrases(): array
    {
        preg_match_all('/"([^"]+)"/u', $this->text, $matches);

        return array_values(array_filter(array_map(fn (string $p) => trim((string) preg_replace('/\s+/u', ' ', $p)), $matches[1])));
    }

    /**
     * Everything searched for must appear in at least one of the columns.
     * On MySQL, columns that share a full-text index are matched with it
     * (words starting with what was typed); otherwise every word and
     * phrase is looked for with LIKE.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>|QueryBuilder  $query
     * @param  array<int, string>  $columns  a full-text index's columns, in its order
     */
    public function match(Builder|QueryBuilder $query, array $columns): void
    {
        $boolean = $this->booleanQuery();

        if (DB::connection()->getDriverName() === 'mysql' && $boolean !== null) {
            $query->whereFullText($columns, $boolean, ['mode' => 'boolean']);

            return;
        }

        foreach ([...$this->words(), ...$this->phrases()] as $term) {
            $like = '%'.$term.'%';
            $query->where(function ($inner) use ($columns, $like) {
                foreach ($columns as $column) {
                    $inner->orWhere($column, 'like', $like);
                }
            });
        }
    }

    /**
     * +word* +"a phrase" for MySQL's boolean full-text mode, or null when
     * nothing in the search can use the index (only very short words).
     */
    private function booleanQuery(): ?string
    {
        $parts = [];

        foreach ($this->words() as $word) {
            $word = (string) preg_replace('/[^\p{L}\p{M}\p{N}_]/u', '', $word);

            if (mb_strlen($word) >= self::MIN_WORD && ! in_array($word, self::STOPWORDS, true)) {
                $parts[] = '+'.$word.'*';
            }
        }

        foreach ($this->phrases() as $phrase) {
            $clean = trim((string) preg_replace('/[^\p{L}\p{M}\p{N}_ ]/u', ' ', $phrase));

            if ($clean !== '') {
                $parts[] = '+"'.$clean.'"';
            }
        }

        // Short words left out of the index are still required, by LIKE.
        $short = array_filter($this->words(), fn (string $w) => mb_strlen($w) < self::MIN_WORD && ! in_array($w, self::STOPWORDS, true));

        return $parts === [] || $short !== [] ? null : implode(' ', $parts);
    }
}
