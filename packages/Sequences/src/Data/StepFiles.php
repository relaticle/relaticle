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

    // The form that changes the email of one run holds each image under its key.
    public static function keyed(string $html): string
    {
        return (string) preg_replace_callback(self::IMAGE, static fn (array $match): string => $match[1].'data-id="'.self::key(html_entity_decode($match[2])).'"', $html);
    }

    /** Puts the paths of the images back, and drops an image the text did not hold. */
    public static function unkeyed(string $html, string $original): string
    {
        $paths = collect(self::images($original))->keyBy(self::key(...));

        return (string) preg_replace_callback('/<img\b[^>]*?\bdata-id="([^"]*)"[^>]*>/i',
            static fn (array $match): string => isset($paths[$match[1]]) ? str_replace($match[1], e($paths[$match[1]]), $match[0]) : '', $html);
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
