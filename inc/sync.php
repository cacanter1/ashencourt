<?php
/**
 * Content sync: load database/seed.sql into the live tables (backup first, one transaction),
 * and the automatic version that runs after a deploy. Used by admin.php and by every public page.
 */
require_once __DIR__ . '/db.php';

function now(): string { return date('Y-m-d H:i:s'); }
function jflags(): int { return JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES; }

function sync_setup(): void {
    $my  = str_starts_with(config()['dsn'], 'mysql:');
    $pk  = $my ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $big = $my ? 'LONGTEXT' : 'TEXT';
    $eng = $my ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    db()->exec("CREATE TABLE IF NOT EXISTS content_backup (id $pk, label VARCHAR(120) NOT NULL, created_at VARCHAR(19) NOT NULL, payload $big)$eng");
    db()->exec("CREATE TABLE IF NOT EXISTS content_state (id INT PRIMARY KEY, seed_hash VARCHAR(40) NOT NULL, imported_at VARCHAR(19) NOT NULL)$eng");
}

/* ── content sync (load database/seed.sql into the live tables) ── */
const SYNC_TABLES = ['pages', 'nav_items', 'cards', 'downloads', 'miniatures'];
function is_mysql(): bool { return str_starts_with(config()['dsn'], 'mysql:'); }
function table_exists(string $t): bool {
    try { db()->query("SELECT 1 FROM $t LIMIT 1"); return true; } catch (Throwable $e) { return false; }
}
/** Split a generated .sql file into statements (each INSERT is one line; CREATEs end with ';'). */
function sql_statements(string $file): array {
    $out = []; $buf = '';
    foreach (preg_split('/\r?\n/', (string)file_get_contents($file)) as $line) {
        $t = trim($line);
        if ($t === '' || str_starts_with($t, '--')) continue;
        $buf .= ($buf === '' ? '' : "\n") . $line;
        if (str_ends_with($t, ';')) { $out[] = rtrim($buf, "; \n"); $buf = ''; }
    }
    return $out;
}
function sqlite_unescape(string $sql): string {                 // local testing only: MySQL string escapes -> SQLite
    return preg_replace_callback('/\\\\(.)/s', fn($m) => match ($m[1]) { "'" => "''", 'n' => "\n", 'r' => "\r", default => $m[1] }, $sql);
}
function seed_file(): string { return __DIR__ . '/../database/seed.sql'; }
function seed_hash(): string { return is_file(seed_file()) ? sha1_file(seed_file()) : ''; }
function sync_state(): ?array { sync_setup(); return q('SELECT * FROM content_state WHERE id = 1')[0] ?? null; }
function make_backup(string $label): int {
    sync_setup();
    $p = ['pages' => q('SELECT * FROM pages'), 'cards' => q('SELECT * FROM cards ORDER BY id')];
    db()->prepare('INSERT INTO content_backup (label, created_at, payload) VALUES (?,?,?)')->execute([$label, now(), json_encode($p, jflags())]);
    $id = (int)db()->lastInsertId();
    db()->exec('DELETE FROM content_backup WHERE id NOT IN (SELECT id FROM (SELECT id FROM content_backup ORDER BY id DESC LIMIT 10) k)');
    return $id;
}
/** Replace the site content with database/seed.sql. Backs up first; the replace is one transaction. */
function do_sync(bool $rebuild): string {
    if (!is_file(seed_file())) throw new RuntimeException('database/seed.sql was not found on the server — upload the site files first.');
    $pdo = db(); $my = is_mysql();
    $had = table_exists('cards') && table_exists('pages');
    if ($had) make_backup('Before update ' . now());
    if (($rebuild || !$had) && $my) {
        $schema = __DIR__ . '/../database/schema.sql';
        if (!is_file($schema)) throw new RuntimeException('database/schema.sql was not found.');
        foreach (sql_statements($schema) as $st) $pdo->exec($st);
    } elseif (!$had) throw new RuntimeException('The site tables do not exist yet — import database/schema.sql first.');
    $n = 0;
    $pdo->beginTransaction();
    try {
        foreach (SYNC_TABLES as $t) $pdo->exec("DELETE FROM $t");
        foreach (sql_statements(seed_file()) as $st) {
            if (preg_match('/^SET\s/i', $st)) continue;
            $pdo->exec($my ? $st : sqlite_unescape($st)); $n++;
        }
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    $h = seed_hash();
    if (sync_state()) $pdo->prepare('UPDATE content_state SET seed_hash=?, imported_at=? WHERE id=1')->execute([$h, now()]);
    else $pdo->prepare('INSERT INTO content_state (id, seed_hash, imported_at) VALUES (1,?,?)')->execute([$h, now()]);
    $c = (int)q('SELECT COUNT(*) AS n FROM cards')[0]['n']; $p = (int)q('SELECT COUNT(*) AS n FROM pages')[0]['n'];
    return "Site content updated from seed.sql ($n records: $c cards, $p pages). Your previous content was saved as a backup.";
}
function restore_backup(int $id): string {
    $b = q('SELECT * FROM content_backup WHERE id = ?', [$id])[0] ?? null;
    $d = $b ? json_decode($b['payload'], true) : null;
    if (!$d) throw new RuntimeException('Backup not found.');
    make_backup('Before restore ' . now());
    $pdo = db(); $pdo->beginTransaction();
    try {
        foreach (['pages', 'cards'] as $t) {
            $pdo->exec("DELETE FROM $t");
            foreach ($d[$t] as $r) {
                $cols = array_keys($r);
                $pdo->prepare("INSERT INTO $t (" . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')->execute(array_values($r));
            }
        }
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    return 'Restored the backup from ' . $b['created_at'] . '.';
}

/**
 * Automatic sync after a deploy. Cheap on every request (two file-time checks, no database):
 * when database/seed.sql is newer than the marker file, compare it with what was last loaded and,
 * if it changed, load it. Turn off with 'auto_sync' => false in the config. Never breaks a page.
 */
function autosync_check(): void {
    try {
        if (!is_file(seed_file()) || (config()['auto_sync'] ?? true) === false) return;
        $marker = __DIR__ . '/../database/.seed_synced';
        $mt = is_file($marker) ? (int)filemtime($marker) : 0;
        if ($mt >= (int)filemtime(seed_file())) return;                 // nothing new since the last check
        $lock = @fopen(__DIR__ . '/../database/.sync.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) return;         // another request is already doing it
        try {
            $h = seed_hash();
            $prev = is_file($marker) ? trim((string)file_get_contents($marker)) : '';
            if (str_starts_with($prev, 'fail ') && time() - (int)(explode(' ', $prev)[2] ?? 0) < 300) return;
            $st = null; try { $st = sync_state(); } catch (Throwable $e) { $st = null; }
            if ($prev !== $h && !($st && $st['seed_hash'] === $h)) {
                try { do_sync(false); }
                catch (Throwable $e) { error_log('autosync failed: ' . $e->getMessage()); @file_put_contents($marker, 'fail ' . substr($h, 0, 8) . ' ' . time()); return; }
            }
            @file_put_contents($marker, $h);
        } finally { flock($lock, LOCK_UN); fclose($lock); }
    } catch (Throwable $e) { error_log('autosync: ' . $e->getMessage()); }
}
