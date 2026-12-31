<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Models\Concerns;

trait KeepsCachedCasts
{
    /**
     * Eloquent writes a cached cast back to JSON on every read, and a list reads the settings once per cell.
     * A save collects the changes through getAttributes(), which still writes them back.
     *
     * @param  string  $key
     */
    protected function getAttributeFromArray($key): mixed
    {
        return isset($this->classCastCache[$key]) ? ($this->attributes[$key] ?? null) : parent::getAttributeFromArray($key);
    }
}
