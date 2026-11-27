<?php

namespace App\Import\MyBB;

use App\Models\Upload;
use App\Uploads\UploadLibrary;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Brings outside files home into the uploads library: MyBB attachments
 * and avatars, and images in posts that link to other sites, wherever
 * they can still be reached. Every attempt is remembered in
 * import_fetches, so a re-run reuses what worked and doesn't wait on
 * what failed (unless asked to retry).
 */
class RemoteFiles
{
    public function __construct(
        private UploadLibrary $library,
        private int $concurrency = 6,
        private int $timeout = 15,
        private int $maxBytes = 15_728_640,
        private bool $retryFailed = false,
    ) {}

    public function configure(int $concurrency, int $timeout, int $maxBytes, bool $retryFailed): self
    {
        return new self($this->library, $concurrency, $timeout, $maxBytes, $retryFailed);
    }

    /**
     * Fetches the files and returns the upload for each address that
     * worked (address => upload), and the reason for each that didn't.
     *
     * @param  array<string, array<string, mixed>>  $wanted  address => extra upload columns (id, source, user_id, original_name…)
     * @param  bool  $imagesOnly  refuse anything that isn't an image
     * @return array{0: array<string, Upload>, 1: array<string, string>}
     */
    public function fetch(array $wanted, bool $imagesOnly, ?callable $progress = null): array
    {
        $done = [];
        $failed = [];
        $todo = [];

        $previous = DB::table('import_fetches')
            ->whereIn('url_hash', array_map(fn (string $url) => sha1($url), array_keys($wanted)))
            ->get()->keyBy('url_hash');

        foreach ($wanted as $url => $attributes) {
            $seen = $previous->get(sha1($url));

            if ($seen?->status === 'ok' && $seen->upload_id && ($upload = Upload::query()->find((int) $seen->upload_id)) instanceof Upload) {
                $done[$url] = $upload;
            } elseif ($seen?->status === 'failed' && ! $this->retryFailed) {
                $failed[$url] = (string) $seen->error;
            } else {
                $todo[$url] = $attributes;
            }
        }

        foreach (array_chunk($todo, max(1, $this->concurrency), true) as $batch) {
            $responses = Http::pool(fn (Pool $pool) => array_map(
                fn (string $url) => $pool->as($url)
                    ->withHeaders(['User-Agent' => 'TheFirstAgeImport/1.0'])
                    ->connectTimeout(min(5, $this->timeout))
                    ->timeout($this->timeout)
                    ->withOptions(['allow_redirects' => ['max' => 5]])
                    ->get($url),
                array_keys($batch),
            ));

            foreach ($batch as $url => $attributes) {
                $result = $responses[$url] ?? null;

                try {
                    $upload = $this->store((string) $url, $result, $attributes, $imagesOnly);
                    $done[$url] = $upload;
                    $this->remember((string) $url, 'ok', $upload->id, null);
                } catch (Throwable $e) {
                    $failed[$url] = $e->getMessage();
                    $this->remember((string) $url, 'failed', null, $e->getMessage());
                }

                if ($progress) {
                    $progress();
                }
            }
        }

        return [$done, $failed];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function store(string $url, mixed $result, array $attributes, bool $imagesOnly): Upload
    {
        if ($result instanceof ConnectionException || $result instanceof Throwable) {
            throw new \RuntimeException('could not connect');
        }

        if (! $result instanceof Response) {
            throw new \RuntimeException('no response');
        }

        if (! $result->successful()) {
            throw new \RuntimeException('HTTP '.$result->status());
        }

        $bytes = $result->body();

        if ($bytes === '') {
            throw new \RuntimeException('empty file');
        }

        if (strlen($bytes) > $this->maxBytes) {
            throw new \RuntimeException('too big');
        }

        $hint = (string) ($attributes['mime_hint'] ?? '');
        unset($attributes['mime_hint']);
        $header = strtolower(trim(explode(';', (string) $result->header('Content-Type'))[0]));
        $mime = $this->sniff($bytes) ?? ($hint !== '' ? $hint : $header);

        if ($imagesOnly && ! in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
            throw new \RuntimeException('not an image ('.($mime ?: 'unknown type').')');
        }

        $name = (string) ($attributes['original_name'] ?? (rawurldecode(basename((string) parse_url($url, PHP_URL_PATH))) ?: 'image'));
        unset($attributes['original_name']);

        return $this->library->storeBytes($bytes, $name, $mime ?: 'application/octet-stream', [
            'source_url' => $url,
            ...$attributes,
        ]);
    }

    /**
     * What a file really is, from its first bytes. Servers often say
     * "application/octet-stream" (MyBB's .attach files) or lie.
     */
    private function sniff(string $bytes): ?string
    {
        return match (true) {
            str_starts_with($bytes, "\xFF\xD8\xFF") => 'image/jpeg',
            str_starts_with($bytes, "\x89PNG\r\n\x1A\n") => 'image/png',
            str_starts_with($bytes, 'GIF87a'), str_starts_with($bytes, 'GIF89a') => 'image/gif',
            str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP' => 'image/webp',
            str_starts_with($bytes, '%PDF') => 'application/pdf',
            default => null,
        };
    }

    private function remember(string $url, string $status, ?int $uploadId, ?string $error): void
    {
        DB::table('import_fetches')->upsert(
            [['url_hash' => sha1($url), 'url' => $url, 'status' => $status, 'upload_id' => $uploadId, 'error' => $error ? mb_substr($error, 0, 250) : null, 'tried_at' => now()]],
            ['url_hash'],
            ['url', 'status', 'upload_id', 'error', 'tried_at'],
        );
    }
}
