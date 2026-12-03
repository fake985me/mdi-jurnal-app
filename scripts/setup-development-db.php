<?php

// Creates a separate, empty development schema; never copies business records.
// Refuses to overwrite an existing database, account, env or credentials file.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/vendor/autoload.php';

$base = dirname(__DIR__);
$source = Dotenv\Dotenv::parse(file_get_contents($base.'/.env'));
$sourceDatabase = $source['DB_DATABASE'] ?? '';
if (($source['DB_CONNECTION'] ?? 'mysql') !== 'mysql' || !preg_match('/^[a-zA-Z0-9_]+$/D', $sourceDatabase)
    || !empty($source['DATABASE_URL']) || !empty($source['DB_URL'])) {
    throw new RuntimeException('Expected a local MySQL configuration with an explicit database name.');
}
$developmentDatabase = $sourceDatabase.'_development';
$developmentUser = 'mdiapp_dev';
$developmentPassword = bin2hex(random_bytes(24));
$adminPassword = bin2hex(random_bytes(20));
$adminEmail = 'dev-admin@example.test';
$envFile = $base.'/.env.development';
$credentialsFile = $base.'/storage/app/private/security/development-login.txt';
if (is_file($envFile) || is_file($credentialsFile)) {
    throw new RuntimeException('Development configuration already exists; refusing to overwrite it.');
}
$host = $source['DB_HOST'] ?? '127.0.0.1';
if (!in_array($host, ['127.0.0.1', 'localhost'], true)) {
    throw new RuntimeException('This helper provisions only a local MySQL server.');
}
$port = (int) ($source['DB_PORT'] ?? 3306);
$dsn = "mysql:host={$host};port={$port};charset=utf8mb4";
$pdo = new PDO($dsn, $source['DB_USERNAME'] ?? '', $source['DB_PASSWORD'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$existing = $pdo->prepare('SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = ?');
$existing->execute([$developmentDatabase]);
if ($existing->fetchColumn()) { throw new RuntimeException('Development database already exists; refusing to overwrite it.'); }
$existing = $pdo->prepare('SELECT COUNT(*) FROM mysql.user WHERE User = ?');
$existing->execute([$developmentUser]);
if ($existing->fetchColumn()) { throw new RuntimeException('Development MySQL account already exists; refusing to alter it.'); }
$pdo->exec("USE `{$sourceDatabase}`");
$tables = $pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM);
if (array_filter($tables, fn ($table) => $table[1] !== 'BASE TABLE') || $pdo->query('SHOW TRIGGERS')->fetch()) {
    throw new RuntimeException('Views or triggers need manual review before cloning this schema.');
}
$definitions = [];
foreach ($tables as [$table]) {
    $quoted = '`'.str_replace('`', '``', $table).'`';
    $definitions[$table] = $pdo->query('SHOW CREATE TABLE '.$quoted)->fetch(PDO::FETCH_NUM)[1];
}
// Migration history is schema metadata, not application/business data.
$migrations = isset($definitions['migrations']) ? $pdo->query('SELECT * FROM migrations')->fetchAll(PDO::FETCH_ASSOC) : [];
$pdo->exec("CREATE DATABASE `{$developmentDatabase}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `{$developmentDatabase}`");
$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
try {
    foreach ($definitions as $definition) { $pdo->exec($definition); }
} finally { $pdo->exec('SET FOREIGN_KEY_CHECKS=1'); }
foreach ($migrations as $migration) {
    $pdo->prepare('INSERT INTO migrations (id, migration, batch) VALUES (?, ?, ?)')->execute([
        $migration['id'], $migration['migration'], $migration['batch'],
    ]);
}
$account = $pdo->quote($developmentUser)."@'127.0.0.1'";
$pdo->exec('CREATE USER '.$account.' IDENTIFIED BY '.$pdo->quote($developmentPassword));
$pdo->exec("GRANT ALL PRIVILEGES ON `{$developmentDatabase}`.* TO ".$account);

$paths = ['cache' => $base.'/storage/framework/development/cache',
    'sessions' => $base.'/storage/framework/development/sessions',
    'views' => $base.'/storage/framework/development/views'];
foreach (array_merge(array_values($paths), [dirname($credentialsFile)]) as $directory) {
    if (!is_dir($directory)) { mkdir($directory, 0700, true); }
}
$environment = array_merge($source, [
    'APP_NAME' => 'MDI_Development', 'APP_ENV' => 'development', 'APP_DEBUG' => 'true',
    'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'APP_URL' => 'http://127.0.0.1:8010',
    'DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => (string) $port,
    'DB_DATABASE' => $developmentDatabase, 'DB_USERNAME' => $developmentUser, 'DB_PASSWORD' => $developmentPassword,
    'BOOTSTRAP_ADMIN_EMAIL' => $adminEmail, 'BOOTSTRAP_ADMIN_PASSWORD' => $adminPassword,
    'INTERNAL_ALLOWED_EMAILS' => $adminEmail, 'MAIL_MAILER' => 'log', 'MAIL_LOG_CHANNEL' => 'single',
    'QUEUE_CONNECTION' => 'sync', 'LOG_CHANNEL' => 'single', 'LOG_LEVEL' => 'debug',
    'LOG_PATH' => $base.'/storage/logs/development.log',
    'CACHE_DRIVER' => 'file', 'CACHE_STORE' => 'file', 'CACHE_PREFIX' => 'mdi_development', 'CACHE_FILE_PATH' => $paths['cache'],
    'SESSION_DRIVER' => 'file', 'SESSION_COOKIE' => 'mdi_development_session',
    'SESSION_FILES' => $paths['sessions'], 'SESSION_DOMAIN' => 'null', 'SESSION_SECURE_COOKIE' => 'false',
    'VIEW_COMPILED_PATH' => $paths['views'], 'SANCTUM_STATEFUL_DOMAINS' => '127.0.0.1:8010,localhost:8010,127.0.0.1:5173,localhost:5173',
    'CORS_ALLOWED_ORIGINS' => 'http://127.0.0.1:8010,http://localhost:8010',
    'APP_CONFIG_CACHE' => $base.'/storage/framework/development/config.php',
    'APP_ROUTES_CACHE' => $base.'/storage/framework/development/routes.php',
]);
// Do not carry production mail, external-service credentials or URL overrides.
foreach (array_keys($environment) as $key) {
    if ((str_starts_with($key, 'MAIL_') && !in_array($key, ['MAIL_MAILER', 'MAIL_LOG_CHANNEL'], true))
        || preg_match('/^(AWS_|REDIS_|PUSHER_|VITE_PUSHER_|BROADCAST_|SENTRY_|DATABASE_URL$|DB_URL$|DB_SOCKET$)/', $key)) {
        unset($environment[$key]);
    }
}
$environment['MAIL_FROM_ADDRESS'] = $adminEmail;
$environment['MAIL_FROM_NAME'] = 'MDI Development';
$contents = "# Local development only. Never publish this environment or its database.\n";
foreach ($environment as $key => $value) {
    $contents .= $key.'="'.str_replace(['\\', '"', '$', "\r", "\n"], ['\\\\', '\\"', '\\$', '', '\\n'], (string) $value)."\"\n";
}
if (file_put_contents($envFile, $contents, LOCK_EX) === false
    || file_put_contents($credentialsFile, "Development only\nURL: http://127.0.0.1:8010/login\nEmail: {$adminEmail}\nPassword: {$adminPassword}\n2FA codes: storage/logs/development.log (no real email sent).\n", LOCK_EX) === false) {
    throw new RuntimeException('Could not save development configuration.');
}
chmod($envFile, 0600);
chmod($credentialsFile, 0600);
// Confirm that the new account can connect, without using root.
$development = new PDO($dsn.';dbname='.$developmentDatabase, $developmentUser, $developmentPassword, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
echo "Created {$developmentDatabase} with ".count($tables)." tables (schema only).\n";
echo "Dedicated MySQL user: {$developmentUser}; configuration: .env.development\n";
echo "Private login details: storage/app/private/security/development-login.txt\n";
echo "Next: php artisan db:seed --env=development --force\n";
