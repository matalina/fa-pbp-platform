<?php

namespace App\Site;

use Illuminate\Support\Facades\Cache;

/**
 * The open-source software the site is built with, read from the
 * project's own dependency lists (composer.json and package.json, with
 * licences from their lock files), so the Credits page stays current.
 */
class Credits
{
    /**
     * @return array<int, array{name: string, licence: string, url: string|null, kind: string}>
     */
    public function software(): array
    {
        $files = array_map(fn (string $f) => base_path($f), ['composer.json', 'composer.lock', 'package.json', 'package-lock.json']);
        $stamp = implode('|', array_map(fn (string $f) => is_file($f) ? (string) filemtime($f) : '-', $files));

        return Cache::remember('site-credits:'.md5($stamp), now()->addDay(), fn () => [
            ...$this->php($files[0], $files[1]),
            ...$this->javascript($files[2], $files[3]),
        ]);
    }

    /**
     * @return array<int, array{name: string, licence: string, url: string|null, kind: string}>
     */
    private function php(string $manifest, string $lock): array
    {
        $wanted = array_keys((array) ($this->json($manifest)['require'] ?? []));
        $locked = collect((array) ($this->json($lock)['packages'] ?? []))->keyBy('name');
        $out = [];

        foreach ($wanted as $name) {
            if ($name === 'php' || str_starts_with($name, 'ext-')) {
                continue;
            }

            $package = (array) ($locked[$name] ?? []);
            $out[] = [
                'name' => $name,
                'licence' => implode(' or ', (array) ($package['license'] ?? [])) ?: 'See the project',
                'url' => is_string($package['homepage'] ?? null) ? $package['homepage'] : "https://packagist.org/packages/{$name}",
                'kind' => 'PHP',
            ];
        }

        return $out;
    }

    /**
     * @return array<int, array{name: string, licence: string, url: string|null, kind: string}>
     */
    private function javascript(string $manifest, string $lock): array
    {
        $wanted = array_keys((array) ($this->json($manifest)['dependencies'] ?? []));
        $locked = (array) ($this->json($lock)['packages'] ?? []);
        $out = [];

        foreach ($wanted as $name) {
            $package = (array) ($locked["node_modules/{$name}"] ?? []);
            $out[] = [
                'name' => $name,
                'licence' => is_string($package['license'] ?? null) ? $package['license'] : 'See the project',
                'url' => "https://www.npmjs.com/package/{$name}",
                'kind' => 'JavaScript',
            ];
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function json(string $path): array
    {
        if (! is_file($path)) {
            return [];
        }

        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : [];
    }
}
