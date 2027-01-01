<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Data;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;

/**
 * A record type that carries custom attributes. Its words are read on each call, because the locale can change.
 */
final readonly class EntityData
{
    /**
     * @param  class-string<Model>  $model
     * @param  string  $words  the language file that holds its `label` and `plural_label`
     */
    public function __construct(
        public string $model,
        public string $titleAttribute,
        public string $icon,
        private string $words,
    ) {}

    /**
     * What `config:cache` rebuilds it from.
     *
     * @param  array{model: class-string<Model>, titleAttribute: string, icon: string, words: string}  $properties
     */
    public static function __set_state(array $properties): self
    {
        return new self(...$properties);
    }

    public function alias(): string
    {
        return (string) Relation::getMorphAlias($this->model);
    }

    /** The name of one record, as it stands inside a sentence. */
    public function singular(): string
    {
        return __("{$this->words}.label");
    }

    /** The name of many records, as it stands inside a sentence. */
    public function plural(): string
    {
        return __("{$this->words}.plural_label");
    }

    public function heading(): string
    {
        return Str::ucwords($this->plural());
    }
}
