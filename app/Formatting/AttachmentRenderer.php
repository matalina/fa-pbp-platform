<?php

namespace App\Formatting;

use App\Models\Upload;
use Illuminate\Support\Collection;

/**
 * Fills [attachment=N] placeholders with their file from the uploads
 * library: images inline, other files as a download link.
 */
class AttachmentRenderer
{
    private const PLACEHOLDER = '/<span class="fa-attachment" data-fa-upload="(\d+)"><\/span>/';

    /** @var array<int, Upload|null> */
    private array $known = [];

    /**
     * Loads every upload a page of HTML refers to, in one query.
     *
     * @param  iterable<string>  $html
     */
    public function prime(iterable $html): void
    {
        $ids = [];

        foreach ($html as $piece) {
            if (preg_match_all(self::PLACEHOLDER, $piece, $matches)) {
                $ids = [...$ids, ...array_map('intval', $matches[1])];
            }
        }

        $this->load($ids);
    }

    /**
     * @param  array<int, int>  $ids
     * @return Collection<int, Upload>
     */
    public function load(array $ids): Collection
    {
        $missing = array_values(array_diff(array_unique($ids), array_keys($this->known)));

        if ($missing !== []) {
            $found = Upload::query()->whereIn('id', $missing)->get()->keyBy('id');

            foreach ($missing as $id) {
                $this->known[$id] = $found->get($id);
            }
        }

        return collect($ids)->map(fn (int $id) => $this->known[$id] ?? null)->filter()->values();
    }

    public function fill(string $html): string
    {
        $this->prime([$html]);

        return (string) preg_replace_callback(self::PLACEHOLDER, function (array $m) {
            $upload = $this->known[(int) $m[1]] ?? null;

            return $upload === null
                ? '<span class="fa-attachment fa-attachment-missing">(attachment unavailable)</span>'
                : self::html($upload);
        }, $html);
    }

    public static function html(Upload $upload): string
    {
        $name = e($upload->original_name);

        if ($upload->isImage()) {
            $size = $upload->width && $upload->height ? " width=\"{$upload->width}\" height=\"{$upload->height}\"" : '';

            return '<a class="fa-attachment-image" href="'.e($upload->url()).'"><img class="fa-img" src="'.e($upload->url()).'" alt="'.$name.'"'.$size.' loading="lazy"></a>';
        }

        return '<a class="fa-attachment" href="'.e($upload->pageUrl()).'">'.$name.' <span class="fa-attachment-size">('.e($upload->humanSize()).')</span></a>';
    }

    /**
     * @return array<int, int> upload ids a text refers to with [attachment=N]
     */
    public static function referencedIds(string $text): array
    {
        preg_match_all('/\[attachment=(\d{1,10})\]/i', $text, $matches);

        return array_values(array_unique(array_map('intval', $matches[1])));
    }
}
