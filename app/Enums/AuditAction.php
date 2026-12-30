<?php

namespace App\Enums;

/** What the audit log records (App\Models\AuditEvent). */
enum AuditAction: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Archived = 'archived';
    case Restored = 'restored';
    case Merged = 'merged';
    case MarkedDifferent = 'marked_different';
    case Deleted = 'deleted';
    case ContactAdded = 'contact_added';
    case ContactUpdated = 'contact_updated';
    case ContactRemoved = 'contact_removed';
    case ActivityAdded = 'activity_added';
    case ActivityUpdated = 'activity_updated';
    case ActivityRemoved = 'activity_removed';
    case ReferenceAdded = 'reference_added';
    case ReferenceRemoved = 'reference_removed';
    case Imported = 'imported';
    case Completed = 'completed';
    case ImportFinished = 'import_finished';
    case Exported = 'exported';
    case ReferencesExported = 'references_exported';

    public function label(): string
    {
        return __('enums.audit.'.$this->value);
    }
}
