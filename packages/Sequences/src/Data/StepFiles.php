<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Data;

/** An image an author adds stands in the stored text as <img data-id="path">, and a file in the attachments of the step. */
final readonly class StepFiles
{
    public const string SEQUENCE = 'sequence';

    public const string RUN = 'run';

    private const string IMAGE = '/(<img\b[^>]*?)\bdata-id="([^"]*)"/i';

    private function __construct(private string $holder, private string $id) {}

    public static function ofSequence(string $id): self
    {
        return new self(self::SEQUENCE, $id);
    }

    public static function ofRun(string $id): self
    {
        return new self(self::RUN, $id);
    }

    /** @return list<string> the paths of the images in a text */
    public static function images(string $html): array
    {
        preg_match_all(self::IMAGE, $html, $found);

        return array_values(array_unique(array_map(html_entity_decode(...), $found[2])));
    }

    // A path opens an image in the composer for everyone in the workspace, so a link names the file without it.
    public static function key(string $path): string
    {
        return hash('sha256', $path);
    }

    public function shown(string $html): string
    {
        return (string) preg_replace_callback(self::IMAGE, fn (array $match): string => $match[1].'src="'.e($this->url(html_entity_decode($match[2]))).'"', $html);
    }

    public function url(string $path): string
    {
        return route('sequences.file', ['holder' => $this->holder, 'id' => $this->id, 'file' => self::key($path)]);
    }
}
