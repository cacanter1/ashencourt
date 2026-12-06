<?php
set_exception_handler(function (Throwable $t) {
    error_log('Ellowyn site error: ' . $t->getMessage());
    if (!headers_sent()) http_response_code(500);
    echo '<!DOCTYPE html><meta charset="utf-8"><title>Site unavailable</title><body style="font-family:sans-serif;padding:2rem">'
       . '<h1>Site temporarily unavailable</h1><p>The database is not reachable. If you are the site owner, check _ADMIN/_config/config.php.</p>';
});

function config(): array {
    static $c;
    if ($c !== null) return $c;
    $c = require __DIR__ . '/../_ADMIN/_config/config.php';
    $local = __DIR__ . '/../_ADMIN/_config/config.local.php';          // optional dev override
    if (is_file($local)) $c = array_merge($c, require $local);
    if (empty($c['dsn']) && !empty($c['db'])) {                   // build the MySQL DSN from the 'db' block
        $d = $c['db'];
        $c['dsn']  = 'mysql:host=' . ($d['host'] ?? 'localhost') . ';dbname=' . $d['name'] . ';charset=utf8mb4';
        $c['user'] = $d['user'] ?? null;
        $c['pass'] = $d['pass'] ?? null;
    }
    $c['base_url'] = rtrim($c['base_url'] ?? '', '/');
    date_default_timezone_set($c['timezone'] ?? 'America/New_York');
    return $c;
}

function db(): PDO {
    static $pdo;
    if (!$pdo) {
        $c = config();
        $pdo = new PDO($c['dsn'], $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        if (str_starts_with($c['dsn'], 'mysql:')) $pdo->exec("SET NAMES utf8mb4");
    }
    return $pdo;
}

function q(string $sql, array $args = []): array {
    $st = db()->prepare($sql);
    $st->execute($args);
    return $st->fetchAll();
}

/** All cards in a category, with the JSON payload decoded into ['d'] */
function cards(string $category): array {
    $rows = q('SELECT * FROM cards WHERE category = ? ORDER BY sort_order', [$category]);
    foreach ($rows as &$r) $r['d'] = json_decode($r['data'], true) ?: [];
    return $rows;
}

function e(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
