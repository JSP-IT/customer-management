<?php

namespace App\Directory;

use App\Suite\CallState;

/** What came of a search in one app's directory: the entries, or why there are none. */
final readonly class DirectoryResult
{
    /** @param list<DirectoryEntry> $entries */
    public function __construct(public CallState $state, public string $app = '', public string $appName = '', public array $entries = []) {}

    /** The entry with the id, or null. */
    public function find(string $id): ?DirectoryEntry
    {
        foreach ($this->entries as $entry) {
            if ($entry->id === $id) {
                return $entry;
            }
        }

        return null;
    }
}
