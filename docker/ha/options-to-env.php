<?php

/**
 * Home Assistant app start-up: turn /data/options.json (the app's Configuration
 * tab) into shell `export` lines for run.sh to eval. Also keeps a generated
 * APP_KEY in /data and prepares the database.
 *
 * Nothing secret is printed to the log; errors go to stderr.
 */

const DATA = '/data';

function fail(string $message): never
{
    fwrite(STDERR, "[volunteer-checkin] ERROR: {$message}\n");
    exit(1);
}

function info(string $message): void
{
    fwrite(STDERR, "[volunteer-checkin] {$message}\n");
}

$optionsFile = getenv('HA_OPTIONS_FILE') ?: DATA.'/options.json';
$options = is_readable($optionsFile) ? json_decode((string) file_get_contents($optionsFile), true) : null;
if (! is_array($options)) {
    fail("Could not read {$optionsFile}.");
}

$opt = fn (string $key, mixed $default = null) => array_key_exists($key, $options) && $options[$key] !== '' ? $options[$key] : $default;

// ---- Application key (generated once, kept in /data) ----------------------
$keyFile = DATA.'/app_key';
if (! is_file($keyFile)) {
    file_put_contents($keyFile, 'base64:'.base64_encode(random_bytes(32)));
    chmod($keyFile, 0600);
    info('Generated a new application key.');
}
$appKey = trim((string) file_get_contents($keyFile));

$appUrl = rtrim((string) $opt('app_url', ''), '/');
if ($appUrl === '' || ! filter_var($appUrl, FILTER_VALIDATE_URL)) {
    fail('Set "app_url" to the address people use to reach the app, for example https://checkin.example.org');
}

$env = [
    'APP_NAME' => 'Volunteer Check-In',
    'APP_ENV' => 'production',
    'APP_DEBUG' => $opt('debug', false) ? 'true' : 'false',
    'APP_KEY' => $appKey,
    'APP_URL' => $appUrl,
    'APP_TIMEZONE' => $opt('timezone') ?: (getenv('TZ') ?: 'UTC'),
    'LOG_CHANNEL' => 'stderr',
    'LOG_LEVEL' => $opt('log_level', 'info'),
    'SESSION_DRIVER' => 'database',
    'SESSION_ENCRYPT' => 'true',
    'SESSION_SECURE_COOKIE' => str_starts_with($appUrl, 'https://') ? 'true' : 'false',
    'CACHE_STORE' => 'database',
    // Background jobs (CSV imports) run in the queue worker started by run.sh.
    'QUEUE_CONNECTION' => 'database',
    'MAIL_MAILER' => 'log',
    'GOOGLE_CLIENT_ID' => (string) $opt('google_client_id', ''),
    'GOOGLE_CLIENT_SECRET' => (string) $opt('google_client_secret', ''),
    'ADMIN_EMAILS' => implode(',', array_map('strval', (array) $opt('admin_emails', []))),
    // Empty = the app's default (Docker networks incl. Home Assistant's, and localhost).
    'TRUSTED_PROXIES' => (string) $opt('trusted_proxies', ''),
];

if ($env['GOOGLE_CLIENT_ID'] === '' || $env['GOOGLE_CLIENT_SECRET'] === '') {
    info('Google sign-in is not configured yet: set google_client_id and google_client_secret.');
}
if (trim($env['TRUSTED_PROXIES']) === '*') {
    info('trusted_proxies is "*": anyone who can reach port 8080 directly can fake their IP address. Clear the option to trust only the NGINX proxy / Cloudflared apps and other Docker networks.');
}
if ($env['ADMIN_EMAILS'] === '') {
    info('No admin_emails set: nobody can sign in to the admin panel yet.');
}

// ---- Database --------------------------------------------------------------
$database = $opt('database', 'sqlite');

switch ($database) {
    case 'sqlite':
        $file = DATA.'/checkin.sqlite';
        if (! is_file($file)) {
            touch($file);
            info('Created a new SQLite database in /data.');
        }
        $env += ['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $file, 'DB_FOREIGN_KEYS' => 'true'];
        break;

    case 'mariadb_addon':
        // Credentials from the official MariaDB app via the Supervisor services API.
        $token = getenv('SUPERVISOR_TOKEN');
        if (! $token) {
            fail('database is "mariadb_addon" but no Supervisor token is available.');
        }
        $response = @file_get_contents('http://supervisor/services/mysql', false, stream_context_create([
            'http' => ['header' => "Authorization: Bearer {$token}\r\n", 'timeout' => 10, 'ignore_errors' => true],
        ]));
        $service = json_decode((string) $response, true)['data'] ?? null;
        if (! is_array($service) || empty($service['host'])) {
            fail('Could not get MariaDB details. Install and start the official "MariaDB" app first.');
        }
        // The MariaDB app only lets its "service" user in from Home Assistant's
        // IPv4 app network ('service'@'172.30.32.%' / '172.30.33.%'). With IPv6
        // enabled, "core-mariadb" may resolve to an IPv6 address and be refused,
        // so connect to its IPv4 address. (Logins from the MariaDB app's own
        // configuration allow any host; the "external" mode with one of those
        // avoids this and uses a less privileged account.)
        $host = $service['host'];
        $ipv4 = gethostbyname($host); // IPv4 only; returns the name unchanged if none
        if ($ipv4 !== $host && filter_var($ipv4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            info("Connecting to the MariaDB app at {$ipv4} (IPv4).");
            $host = $ipv4;
        }
        $env += [
            'DB_CONNECTION' => 'mariadb',
            'DB_HOST' => $host,
            'DB_PORT' => (string) ($service['port'] ?? 3306),
            'DB_USERNAME' => $service['username'],
            'DB_PASSWORD' => $service['password'],
            'DB_DATABASE' => (string) $opt('db_name', 'volunteer_checkin'),
        ];
        break;

    case 'external':
        foreach (['db_host', 'db_name', 'db_user', 'db_password'] as $key) {
            if ($opt($key) === null) {
                fail("database is \"external\" but {$key} is not set.");
            }
        }
        $env += [
            'DB_CONNECTION' => 'mariadb',
            'DB_HOST' => (string) $opt('db_host'),
            'DB_PORT' => (string) $opt('db_port', 3306),
            'DB_DATABASE' => (string) $opt('db_name'),
            'DB_USERNAME' => (string) $opt('db_user'),
            'DB_PASSWORD' => (string) $opt('db_password'),
        ];
        break;

    default:
        fail("Unknown database option \"{$database}\".");
}

if ($env['DB_CONNECTION'] === 'mariadb') {
    // Create the database if needed (the MariaDB app's service user may do this).
    $dsn = "mysql:host={$env['DB_HOST']};port={$env['DB_PORT']}";
    for ($attempt = 1; ; $attempt++) {
        try {
            $pdo = new PDO($dsn, $env['DB_USERNAME'], $env['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $name = str_replace('`', '', $env['DB_DATABASE']);
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            break;
        } catch (PDOException $e) {
            if ($attempt >= 10) {
                fail("Could not connect to the database at {$env['DB_HOST']}: ".$e->getMessage());
            }
            info("Waiting for the database ({$attempt}/10)…");
            sleep(3);
        }
    }
}

info("Using database: {$database}.");

foreach ($env as $key => $value) {
    echo 'export '.$key.'='.escapeshellarg((string) $value)."\n";
}
