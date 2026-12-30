<?php

namespace App\Import;

use RuntimeException;

/** A file that cannot be imported. The message is the key of the text that tells why. */
final class InvalidImport extends RuntimeException
{
    /** @param array<string, string|int> $with */
    public function __construct(string $key, public readonly array $with = [])
    {
        parent::__construct($key);
    }

    public function text(): string
    {
        return __('imports.errors.'.$this->getMessage(), $this->with);
    }
}
