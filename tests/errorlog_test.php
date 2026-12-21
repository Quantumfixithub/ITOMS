<?php
// CLI test of the error-reference + SQL-aware logging added in Phase 2 (no web server involved).
define('ITOMS_ROOT', dirname(__DIR__) . '/itoms_private');
require ITOMS_ROOT . '/app/bootstrap.php'; require __DIR__ . '/bootstrap_cli_tail.php';
