<?php

return [
    'role' => [
        'viewer' => 'Viewer',
        'editor' => 'Editor',
        'admin' => 'Administrator',
    ],
    'kind' => [
        'organization' => 'Organisation',
        'person' => 'Person',
    ],
    'activity' => [
        'note' => 'Note',
        'call' => 'Call',
        'email' => 'Email',
        'meeting' => 'Meeting',
        'visit' => 'Visit',
    ],
    'audit' => [
        'created' => 'Customer added',
        'updated' => 'Details changed',
        'archived' => 'Archived',
        'restored' => 'Taken back into use',
        'merged' => 'Another customer merged into this one',
        'marked_different' => 'Marked as a different customer',
        'deleted' => 'Deleted permanently',
        'contact_added' => 'Contact added',
        'contact_updated' => 'Contact changed',
        'contact_removed' => 'Contact removed',
        'activity_added' => 'Note added',
        'activity_updated' => 'Note changed',
        'activity_removed' => 'Note removed',
        'reference_added' => 'Reference added',
        'reference_removed' => 'Reference removed',
        'imported' => 'Added in an import',
        'completed' => 'Completed in an import',
        'import_finished' => 'Import finished',
        'exported' => 'Customers exported as CSV',
        'references_exported' => 'Project reference file saved',
    ],
];
