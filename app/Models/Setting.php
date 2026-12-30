<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Application-wide settings, stored in a single row.
 *
 * @property int $id
 * @property string|null $organization_name
 * @property bool $demo The suite demo filled the empty organisation name (see App\Demo\SuiteDemo).
 * @property string|null $suite_import_id The `exportId` of the last suite import (see App\Transfer\SuiteImport).
 * @property CarbonImmutable|null $suite_imported_at
 */
#[Fillable(['organization_name'])]
class Setting extends Model
{
    protected function casts(): array
    {
        return ['suite_imported_at' => 'immutable_datetime', 'demo' => 'boolean'];
    }

    public static function current(): self
    {
        return self::query()->find(1) ?? self::query()->forceCreate(['id' => 1]);
    }
}
