<?php

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/vendor/autoload.php';
$base = dirname(__DIR__);
$main = Dotenv\Dotenv::parse(file_get_contents($base.'/.env'));
$dev = Dotenv\Dotenv::parse(file_get_contents($base.'/.env.development'));
if (($main['DB_DATABASE'] ?? null) === ($dev['DB_DATABASE'] ?? null) && is_file($base.'/.env.backup')) {
    $main = Dotenv\Dotenv::parse(file_get_contents($base.'/.env.backup'));
}
if ($main['DB_DATABASE'] === $dev['DB_DATABASE'] || $main['DB_USERNAME'] === $dev['DB_USERNAME']) {
    throw new RuntimeException('Development must use a separate database and account.');
}
$pdo = new PDO('mysql:host='.$dev['DB_HOST'].';port='.$dev['DB_PORT'].';dbname='.$dev['DB_DATABASE'].';charset=utf8mb4',
    $dev['DB_USERNAME'], $dev['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== $dev['DB_DATABASE']) {
    throw new RuntimeException('Unexpected active database.');
}
echo 'PASS active database: '.$dev['DB_DATABASE']."\n";
try {
    $pdo->query('SELECT 1 FROM `'.str_replace('`', '``', $main['DB_DATABASE']).'`.`users` LIMIT 1');
    throw new RuntimeException('Development account can read the main database.');
} catch (PDOException $error) {
    if (!in_array((int) ($error->errorInfo[1] ?? 0), [1044, 1142], true)) { throw $error; }
    echo "PASS development account cannot access the main database\n";
}
foreach (['sales', 'purchases', 'stock_transactions'] as $table) {
    if ((int) $pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn() !== 0) {
        throw new RuntimeException('Unexpected business records in '.$table);
    }
}
echo "PASS no production sales, purchases or stock transactions copied\n";
$statement = $pdo->prepare('SELECT COUNT(*) FROM information_schema.key_column_usage WHERE table_schema = ? AND referenced_table_schema IS NOT NULL AND referenced_table_schema <> ?');
$statement->execute([$dev['DB_DATABASE'], $dev['DB_DATABASE']]);
if ((int) $statement->fetchColumn() !== 0) { throw new RuntimeException('Cross-database foreign key found.'); }
echo "PASS foreign keys do not point to the main database\n";
$before = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
$pdo->beginTransaction();
try {
    $statement = $pdo->prepare('INSERT INTO users (name, email, password, role, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())');
    $statement->execute(['Development isolation probe', 'probe-'.bin2hex(random_bytes(8)).'@example.test', password_hash(bin2hex(random_bytes(20)), PASSWORD_BCRYPT), 'admin']);
} finally { $pdo->rollBack(); }
if ((int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() !== $before) {
    throw new RuntimeException('Rollback did not restore development data.');
}
echo "PASS development account can write and roll back its own data\n";
if ($dev['MAIL_MAILER'] !== 'log') { throw new RuntimeException('Development mail must stay local.'); }
foreach (['APP_KEY', 'SESSION_COOKIE', 'CACHE_FILE_PATH', 'SESSION_FILES', 'LOG_PATH'] as $key) {
    if (isset($main[$key]) && $main[$key] === $dev[$key]) { throw new RuntimeException('Shared development setting: '.$key); }
}
echo "PASS application key, session, cache and mail configuration are isolated\n";
