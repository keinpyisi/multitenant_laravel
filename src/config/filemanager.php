<?php

return [
    // Change to wherever you store files for the manager:
    // e.g. storage_path('logs'), storage_path('app/public/uploads'), etc.
    'root' => env('FILEMANAGER_ROOT', storage_path()),

    // Max bytes read by /read (text preview)
    'max_preview_bytes' => env('FILEMANAGER_MAX_PREVIEW_BYTES', 100 * 1024 * 1024), // 100MB
];
