<?php
// Helper for the sample article files. Loaded first (files are read in name order); returns no articles.
if (!function_exists('kbs')) {
    /** Build one sample article. Text fields use the app's light markdown: numbered lists, "- " bullets, `code`, **bold**. */
    function kbs(string $key, string $cat, string $title, array $tags, string $problem, string $symptoms, string $causes, string $requirements, string $troubleshooting, string $solution, string $verification, string $visibility = 'everyone'): array {
        return compact('key', 'cat', 'title', 'tags', 'problem', 'symptoms', 'causes', 'requirements', 'troubleshooting', 'solution', 'verification', 'visibility');
    }
}
return [];
