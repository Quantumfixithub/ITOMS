<?php
// Loads config from private config/local.php (written by the installer) or environment variables.
// Secrets are never committed: config/local.php is in .gitignore.
$local = [];
$file = __DIR__ . '/local.php';
if (is_file($file)) { $local = require $file; }
$env = static fn(string $k, $d = null) => $local[$k] ?? (getenv($k) !== false ? getenv($k) : $d);

return [
  'env' => $env('APP_ENV', 'production'),
  'debug' => filter_var($env('APP_DEBUG', false), FILTER_VALIDATE_BOOLEAN),
  'url' => rtrim((string)$env('APP_URL', ''), '/'),
  'key' => $env('APP_KEY', ''),
  'timezone' => 'UTC',
  // Test-only: lets the assistant talk to a local mock provider. Ignored unless APP_ENV is local.
  'allow_private_ai' => $env('APP_ENV', 'production') === 'local' && filter_var($env('ASSISTANT_ALLOW_PRIVATE_AI', false), FILTER_VALIDATE_BOOLEAN),
  'session_lifetime' => (int)$env('SESSION_LIFETIME', 3600),
  'force_https' => filter_var($env('FORCE_HTTPS', false), FILTER_VALIDATE_BOOLEAN),
  'db' => [
    'host' => $env('DB_HOST', 'localhost'), 'port' => (int)$env('DB_PORT', 3306),
    'name' => $env('DB_NAME', 'itoms_database'), 'user' => $env('DB_USER', ''), 'pass' => $env('DB_PASS', ''),
  ],
  'mail' => [
    'enabled' => filter_var($env('MAIL_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    'host' => $env('SMTP_HOST', ''), 'port' => (int)$env('SMTP_PORT', 587),
    'user' => $env('SMTP_USER', ''), 'pass' => $env('SMTP_PASS', ''),
    'secure' => $env('SMTP_SECURE', 'tls'),
    'from' => $env('MAIL_FROM', ''), 'from_name' => $env('MAIL_FROM_NAME', 'ITOMS'),
  ],
];
