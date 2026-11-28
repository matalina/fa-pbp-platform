<?php

namespace App\Formatting;

use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use s9e\TextFormatter\Parser;
use s9e\TextFormatter\Renderer;
use s9e\TextFormatter\Unparser;

/**
 * Parses what members type into s9e/TextFormatter's XML (stored with the
 * post) and renders that XML to HTML. The parsers, renderers and the
 * preview script are built once and cached on disk.
 */
class Formatter
{
    /** @var array<string, Parser> */
    private array $parsers = [];

    /** @var array<string, Renderer> */
    private array $renderers = [];

    public function __construct(private FormatterConfig $config) {}

    public function parse(string $text, string $flavour): string
    {
        return $this->parser($flavour)->parse($text);
    }

    public function render(string $xml): string
    {
        // Every flavour renders the same tags; one renderer does for all.
        return $this->renderer('mixed')->render($xml);
    }

    public function unparse(string $xml): string
    {
        return Unparser::unparse($xml);
    }

    /**
     * The JavaScript port of a flavour, for the editor's live preview.
     */
    public function javascript(string $flavour): string
    {
        $path = $this->cachePath($flavour, 'js');

        if (! is_file($path)) {
            $configurator = $this->config->build($this->flavour($flavour));
            $configurator->enableJavaScript();
            $configurator->javascript->exports = ['preview', 'parse'];
            $built = $configurator->finalize();
            File::ensureDirectoryExists(dirname($path));
            File::put($path, (string) $built['js']);
        }

        return (string) file_get_contents($path);
    }

    public function version(): string
    {
        return substr(md5(FormatterConfig::VERSION.'|'.md5_file((new \ReflectionClass(FormatterConfig::class))->getFileName() ?: '')), 0, 12);
    }

    private function parser(string $flavour): Parser
    {
        if (! isset($this->parsers[$flavour])) {
            $parser = $this->load($this->flavour($flavour))['parser'];

            if ($flavour === 'chat') {
                foreach (FormatterConfig::CHAT_DISABLED as $tag) {
                    $parser->disableTag($tag);
                }
            }

            $this->parsers[$flavour] = $parser;
        }

        return $this->parsers[$flavour];
    }

    private function renderer(string $flavour): Renderer
    {
        return $this->renderers[$flavour] ??= $this->load($this->flavour($flavour))['renderer'];
    }

    /**
     * @return array{parser: Parser, renderer: Renderer}
     */
    private function load(string $flavour): array
    {
        $path = $this->cachePath($flavour, 'ser');

        if (is_file($path)) {
            $built = unserialize((string) file_get_contents($path));

            if (is_array($built) && ($built['parser'] ?? null) instanceof Parser && ($built['renderer'] ?? null) instanceof Renderer) {
                return $built;
            }
        }

        $built = $this->config->build($flavour)->finalize();
        $pair = ['parser' => $built['parser'], 'renderer' => $built['renderer']];
        File::ensureDirectoryExists(dirname($path));
        File::put($path, serialize($pair));

        return $pair;
    }

    private function flavour(string $flavour): string
    {
        if (! in_array($flavour, FormatterConfig::FLAVOURS, true)) {
            throw new InvalidArgumentException("Unknown text format [{$flavour}].");
        }

        return $flavour;
    }

    private function cachePath(string $flavour, string $extension): string
    {
        return storage_path("framework/formatter/{$flavour}-{$this->version()}.{$extension}");
    }
}
