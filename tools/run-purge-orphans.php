<?php

// (522) Μόνο από γραμμή εντολών: από browser δεν τρέχει τίποτα.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
// Χρειάζεται όρισμα (φάκελος προορισμού, εκτός site) — το περνάμε μέσω $args
// (eval-file) ή $argv (CLI), το ίδιο μοτίβο με τα υπόλοιπα loaders.
$GLOBALS['argv'] = array_merge(['purge-orphan-documents.php'], $args ?? $argv ?? []);
require __DIR__ . '/purge-orphan-documents.php';
