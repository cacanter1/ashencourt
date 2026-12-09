<?php
/**
 * Ellowyn Chronicles — content admin.
 * Edit cards and pages live in the database; the public site reads the same tables,
 * so every save shows up on the website immediately (no seed.sql re-import).
 *
 * Login: _ADMIN/_config/config.php  'admin' => ['user' => '...', 'pass_hash' => '...']
 * (the password can then be changed from inside this page).
 */
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/sync.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
session_name('ellowyn_admin');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
                           'secure' => !empty($_SERVER['HTTPS'])]);
session_start();

/* ───────────────────────── tables this page owns ───────────────────────── */
function admin_setup(): void {
    $my  = str_starts_with(config()['dsn'], 'mysql:');
    $pk  = $my ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $big = $my ? 'LONGTEXT' : 'TEXT';
    $eng = $my ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    db()->exec("CREATE TABLE IF NOT EXISTS admin_auth (id INT PRIMARY KEY, user VARCHAR(64) NOT NULL, pass_hash VARCHAR(255) NOT NULL)$eng");
    db()->exec("CREATE TABLE IF NOT EXISTS card_history (id $pk, card_id INT NOT NULL, category VARCHAR(32) NOT NULL,
                name VARCHAR(128) NOT NULL, action VARCHAR(16) NOT NULL, old_row $big, changed_at VARCHAR(19) NOT NULL)$eng");
    sync_setup();
    db()->exec("CREATE TABLE IF NOT EXISTS page_history (id $pk, slug VARCHAR(64) NOT NULL, old_row $big, changed_at VARCHAR(19) NOT NULL)$eng");
}

/* ───────────────────────── helpers ───────────────────────── */
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf()) . '">'; }
function check_csrf(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) { http_response_code(400); exit('Bad request (session expired — reload and try again).'); }
}
function go(string $qs, string $msg = '', string $kind = 'success'): never {
    if ($msg !== '') $_SESSION['flash'] = [$kind, $msg];
    header('Location: admin.php' . ($qs !== '' ? '?' . $qs : '')); exit;
}
function creds(): ?array {
    $r = q('SELECT user, pass_hash FROM admin_auth WHERE id = 1');
    if ($r) return $r[0];
    $a = config()['admin'] ?? null;
    return ($a && !empty($a['pass_hash'])) ? ['user' => $a['user'] ?? 'admin', 'pass_hash' => $a['pass_hash']] : null;
}
function search_text(string $name, string $rarity, string $tier, string $section, array $data): string {
    $parts = [$name, $rarity, $tier, $section];
    array_walk_recursive($data, function ($v) use (&$parts) { if (is_string($v) || is_int($v)) $parts[] = (string)$v; });
    $t = preg_replace('/<[^>]+>/', ' ', implode(' ', array_filter($parts, fn($x) => $x !== '')));
    $t = preg_replace('/&[a-z#0-9]+;/i', ' ', $t);
    return mb_strtolower(trim(preg_replace('/\s+/', ' ', $t)));
}

/* ───────────────────────── page chrome ───────────────────────── */
function head(string $title): void { ?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= e($title) ?> · Ellowyn Admin</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="icon" href="favicon.ico?v=4" sizes="any">
<style>
 body{background:#12101c} .navbar{background:#1b1730!important;border-bottom:1px solid #3b2a5a}
 .card{background:#1b1730;border-color:#3b2a5a} .table{--bs-table-bg:transparent}
 textarea.form-control{font-size:.92rem} .cc{font-size:.75rem;color:#9a8fc0;white-space:nowrap}
 .cc.over{color:#ffb366} label.form-label{font-size:.78rem;text-transform:uppercase;letter-spacing:.05em;color:#b9aee0;margin-bottom:.15rem}
 .sticky-save{position:sticky;bottom:0;background:#12101cf0;padding:.75rem 0;border-top:1px solid #3b2a5a;z-index:5}
 code.k{color:#8fd3c8}
</style>
</head>
<body>
<?php }
function nav(bool $authed): void { ?>
<nav class="navbar navbar-expand mb-4"><div class="container">
  <a class="navbar-brand fw-semibold" href="admin.php">Ellowyn Admin</a>
  <?php if ($authed): ?>
  <div class="navbar-nav me-auto">
    <a class="nav-link" href="admin.php">Cards</a>
    <a class="nav-link" href="admin.php?a=pages">Pages</a>
    <a class="nav-link" href="admin.php?a=history">History</a>
    <a class="nav-link" href="admin.php?a=sync">Update</a>
    <a class="nav-link" href="admin.php?a=account">Account</a>
  </div>
  <a class="btn btn-sm btn-outline-secondary me-2" href="index.html" target="_blank">View site ↗</a>
  <form method="post" action="admin.php?a=logout" class="m-0"><?= csrf_field() ?><button class="btn btn-sm btn-outline-light">Log out</button></form>
  <?php endif; ?>
</div></nav>
<div class="container pb-5">
<?php
    if (!empty($_SESSION['flash'])) { [$k, $m] = $_SESSION['flash']; unset($_SESSION['flash']);
        echo '<div class="alert alert-' . e($k) . ' py-2">' . e($m) . '</div>'; }
}
function foot(): void { echo "</div>\n</body></html>"; }

/* ───────────────────────── boot ───────────────────────── */
try { admin_setup(); } catch (Throwable $t) { error_log('admin_setup: ' . $t->getMessage()); throw $t; }
$a = $_GET['a'] ?? 'home';
$cred = creds();

/* ── login / logout ── */
if ($a === 'logout' && $_SERVER['REQUEST_METHOD'] === 'POST') { check_csrf(); $_SESSION = []; session_destroy(); header('Location: admin.php'); exit; }

if (empty($_SESSION['ok'])) {
    $err = '';
    if ($cred && $_SERVER['REQUEST_METHOD'] === 'POST') {
        check_csrf();
        $tries = $_SESSION['tries'] = ($_SESSION['tries'] ?? 0) + 1;
        usleep(min($tries, 8) * 400000);                               // slow down guessing
        $okUser = hash_equals(strtolower($cred['user']), strtolower(trim((string)($_POST['user'] ?? ''))));
        $okPass = password_verify((string)($_POST['pass'] ?? ''), $cred['pass_hash']);
        if ($okUser && $okPass) { session_regenerate_id(true); $_SESSION['ok'] = 1; $_SESSION['csrf'] = bin2hex(random_bytes(16)); $_SESSION['tries'] = 0; header('Location: admin.php'); exit; }
        $err = 'Wrong user name or password.';
    }
    head('Log in'); nav(false); ?>
    <div class="row justify-content-center"><div class="col-md-5 col-lg-4"><div class="card"><div class="card-body p-4">
      <h1 class="h4 mb-3">Log in</h1>
      <?php if (!$cred): ?>
        <div class="alert alert-warning mb-0">No admin login is configured. Add an <code>'admin' =&gt; ['user' =&gt; …, 'pass_hash' =&gt; …]</code> block to <code>_ADMIN/_config/config.php</code>.</div>
      <?php else: if ($err) echo '<div class="alert alert-danger py-2">' . e($err) . '</div>'; ?>
      <form method="post"><?= csrf_field() ?>
        <div class="mb-3"><label class="form-label">User</label><input class="form-control" name="user" autocomplete="username" autofocus required></div>
        <div class="mb-3"><label class="form-label">Password</label><input class="form-control" type="password" name="pass" autocomplete="current-password" required></div>
        <button class="btn btn-primary w-100">Log in</button>
      </form>
      <?php endif; ?>
    </div></div></div></div>
    <?php foot(); exit;
}

/* ───────────────────────── actions (POST) ───────────────────────── */
$CATS = ['spell' => 'Spells', 'item' => 'Items', 'monster' => 'Monsters', 'hero' => 'Heroes', 'quest' => 'Quests',
         'encounter' => 'Encounters', 'ultimate' => 'Ultimates', 'darkpact' => 'Dark Pacts', 'tile' => 'Realm Tiles',
         'fate' => 'Fate Tokens', 'prophecy' => 'Prophecy Tokens', 'story' => 'Stories'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    if ($a === 'save') {                                                   // ── save a card
        $id  = (int)($_POST['id'] ?? 0);
        $row = q('SELECT * FROM cards WHERE id = ?', [$id])[0] ?? null;
        if (!$row) go('', 'Card not found.', 'danger');
        $old = json_decode($row['data'], true) ?: [];
        $new = []; $errs = [];
        foreach ($old as $k => $ov) {
            $in = $_POST['f'][$k] ?? null;
            if (is_bool($ov))                       $new[$k] = isset($_POST['f'][$k]);
            elseif (is_array($ov)) {                                       // list / object edited as JSON
                $j = json_decode((string)$in, true);
                if ($j === null && trim((string)$in) !== 'null') { $errs[] = "“$k” is not valid JSON."; $new[$k] = $ov; } else $new[$k] = $j;
            }
            elseif (is_int($ov) || is_float($ov)) {
                $s = trim((string)$in);
                if (!is_numeric($s)) { $errs[] = "“$k” must be a number."; $new[$k] = $ov; } else $new[$k] = is_float($ov) ? (float)$s : (int)$s;
            }
            elseif ($ov === null) { $s = trim((string)$in); $new[$k] = $s === '' ? null : (is_numeric($s) ? (int)$s : $s); }
            else                                    $new[$k] = str_replace("\r\n", "\n", (string)$in);
        }
        if ($errs) go('a=edit&id=' . $id, implode(' ', $errs), 'danger');
        $name = trim((string)($_POST['name'] ?? '')); if ($name === '') go('a=edit&id=' . $id, 'Name cannot be empty.', 'danger');
        $sec  = trim((string)($_POST['section'] ?? '')); $rar = trim((string)($_POST['rarity'] ?? '')); $tier = trim((string)($_POST['tier'] ?? ''));
        $ord  = (int)($_POST['sort_order'] ?? $row['sort_order']);
        db()->prepare('INSERT INTO card_history (card_id, category, name, action, old_row, changed_at) VALUES (?,?,?,?,?,?)')
            ->execute([$id, $row['category'], $row['name'], 'edit', json_encode($row, jflags()), now()]);
        db()->prepare('UPDATE cards SET name=?, section=?, rarity=?, tier=?, sort_order=?, search_text=?, data=? WHERE id=?')
            ->execute([$name, $sec, $rar, $tier, $ord, search_text($name, $rar, $tier, $sec, $new), json_encode($new, jflags()), $id]);
        go('a=edit&id=' . $id, 'Saved “' . $name . '”. It is live on the site now.');
    }

    if ($a === 'clone') {                                                  // ── duplicate a card
        $id = (int)($_POST['id'] ?? 0);
        $row = q('SELECT * FROM cards WHERE id = ?', [$id])[0] ?? null;
        if (!$row) go('', 'Card not found.', 'danger');
        $max = (int)q('SELECT MAX(sort_order) AS m FROM cards WHERE category = ?', [$row['category']])[0]['m'];
        $nm  = 'Copy of ' . $row['name'];
        db()->prepare('INSERT INTO cards (category, section, sort_order, name, rarity, tier, search_text, data) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$row['category'], $row['section'], $max + 1, $nm, $row['rarity'], $row['tier'], mb_strtolower($nm . ' ' . $row['search_text']), $row['data']]);
        $nid = (int)db()->lastInsertId();
        db()->prepare('INSERT INTO card_history (card_id, category, name, action, old_row, changed_at) VALUES (?,?,?,?,?,?)')
            ->execute([$nid, $row['category'], $nm, 'add', null, now()]);
        go('a=edit&id=' . $nid, 'Card duplicated. Rename it and edit the text below.');
    }

    if ($a === 'delete') {                                                 // ── delete a card (kept in history)
        $id = (int)($_POST['id'] ?? 0);
        $row = q('SELECT * FROM cards WHERE id = ?', [$id])[0] ?? null;
        if ($row) {
            db()->prepare('INSERT INTO card_history (card_id, category, name, action, old_row, changed_at) VALUES (?,?,?,?,?,?)')
                ->execute([$id, $row['category'], $row['name'], 'delete', json_encode($row, jflags()), now()]);
            db()->prepare('DELETE FROM cards WHERE id = ?')->execute([$id]);
        }
        go('a=list&cat=' . urlencode($row['category'] ?? ''), 'Deleted. You can restore it from History.');
    }

    if ($a === 'restore') {                                                // ── put an old version back
        $h = q('SELECT * FROM card_history WHERE id = ?', [(int)($_POST['hid'] ?? 0)])[0] ?? null;
        $o = $h && $h['old_row'] ? json_decode($h['old_row'], true) : null;
        if (!$o) go('a=history', 'Nothing to restore for that entry.', 'danger');
        $cur = q('SELECT * FROM cards WHERE id = ?', [(int)$o['id']])[0] ?? null;
        if ($cur) db()->prepare('INSERT INTO card_history (card_id, category, name, action, old_row, changed_at) VALUES (?,?,?,?,?,?)')
                      ->execute([$cur['id'], $cur['category'], $cur['name'], 'edit', json_encode($cur, jflags()), now()]);
        if ($cur) db()->prepare('UPDATE cards SET category=?, section=?, sort_order=?, name=?, rarity=?, tier=?, search_text=?, data=? WHERE id=?')
                      ->execute([$o['category'], $o['section'], $o['sort_order'], $o['name'], $o['rarity'], $o['tier'], $o['search_text'], $o['data'], $o['id']]);
        else db()->prepare('INSERT INTO cards (id, category, section, sort_order, name, rarity, tier, search_text, data) VALUES (?,?,?,?,?,?,?,?,?)')
                      ->execute([$o['id'], $o['category'], $o['section'], $o['sort_order'], $o['name'], $o['rarity'], $o['tier'], $o['search_text'], $o['data']]);
        go('a=edit&id=' . (int)$o['id'], 'Restored “' . $o['name'] . '”.');
    }

    if ($a === 'savepage') {                                               // ── save a page
        $slug = (string)($_POST['slug'] ?? '');
        $p = q('SELECT * FROM pages WHERE slug = ?', [$slug])[0] ?? null;
        if (!$p) go('a=pages', 'Page not found.', 'danger');
        db()->prepare('INSERT INTO page_history (slug, old_row, changed_at) VALUES (?,?,?)')->execute([$slug, json_encode($p, jflags()), now()]);
        $f = fn($k) => str_replace("\r\n", "\n", (string)($_POST[$k] ?? ''));
        db()->prepare('UPDATE pages SET title=?, eyebrow=?, heading=?, tagline=?, download_label=?, download_file=?, body_html=? WHERE slug=?')
            ->execute([$f('title'), $f('eyebrow'), $f('heading'), $f('tagline'), $f('download_label'), $f('download_file'), $f('body_html'), $slug]);
        go('a=editpage&slug=' . urlencode($slug), 'Page saved. It is live on the site now.');
    }

    if ($a === 'restorepage') {
        $h = q('SELECT * FROM page_history WHERE id = ?', [(int)($_POST['hid'] ?? 0)])[0] ?? null;
        $o = $h ? json_decode($h['old_row'], true) : null;
        if (!$o) go('a=history', 'Nothing to restore.', 'danger');
        db()->prepare('UPDATE pages SET title=?, eyebrow=?, heading=?, tagline=?, download_label=?, download_file=?, body_html=? WHERE slug=?')
            ->execute([$o['title'], $o['eyebrow'], $o['heading'], $o['tagline'], $o['download_label'], $o['download_file'], $o['body_html'], $o['slug']]);
        go('a=editpage&slug=' . urlencode($o['slug']), 'Page version restored.');
    }

    if ($a === 'dosync') {                                                 // ── load seed.sql
        try { go('a=sync', do_sync(!empty($_POST['rebuild']))); }
        catch (RuntimeException | PDOException $e) { error_log('sync: ' . $e->getMessage()); go('a=sync', 'Update failed — nothing was changed. ' . $e->getMessage(), 'danger'); }
    }
    if ($a === 'dorestore') {
        try { go('a=sync', restore_backup((int)($_POST['bid'] ?? 0))); }
        catch (RuntimeException | PDOException $e) { go('a=sync', 'Restore failed: ' . $e->getMessage(), 'danger'); }
    }

    if ($a === 'account') {                                                // ── change login
        $user = trim((string)($_POST['user'] ?? '')); $p1 = (string)($_POST['p1'] ?? ''); $p2 = (string)($_POST['p2'] ?? '');
        if (!password_verify((string)($_POST['cur'] ?? ''), $cred['pass_hash'])) go('a=account', 'Current password is wrong.', 'danger');
        if ($user === '' || strlen($p1) < 10 || $p1 !== $p2) go('a=account', 'Use a user name, and a new password of 10+ characters entered twice.', 'danger');
        $h = password_hash($p1, PASSWORD_DEFAULT);
        if (q('SELECT id FROM admin_auth WHERE id = 1')) db()->prepare('UPDATE admin_auth SET user=?, pass_hash=? WHERE id=1')->execute([$user, $h]);
        else db()->prepare('INSERT INTO admin_auth (id, user, pass_hash) VALUES (1,?,?)')->execute([$user, $h]);
        go('a=account', 'Login updated. The new password takes effect immediately.');
    }
    go('', 'Unknown action.', 'danger');
}

/* ───────────────────────── export (GET) ───────────────────────── */
if ($a === 'export') {
    $cat = $_GET['cat'] ?? '';
    $rows = $cat !== '' ? q('SELECT * FROM cards WHERE category = ? ORDER BY sort_order', [$cat]) : q('SELECT * FROM cards ORDER BY category, sort_order');
    foreach ($rows as &$r) { $r['data'] = json_decode($r['data'], true); unset($r['search_text']); }
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="ellowyn_cards' . ($cat ? "_$cat" : '') . '_' . date('Ymd_His') . '.json"');
    echo json_encode($rows, jflags() | JSON_PRETTY_PRINT); exit;
}

/* ───────────────────────── views (GET) ───────────────────────── */
function cc(string $v): string { return '<span class="cc">' . mb_strlen($v) . ' chars</span>'; }

/* ── home: category overview ── */
if ($a === 'home') {
    $n = array_column(q('SELECT category, COUNT(*) AS n FROM cards GROUP BY category'), 'n', 'category');
    $st = sync_state(); $newer = is_file(seed_file()) && (!$st || $st['seed_hash'] !== seed_hash());
    head('Cards'); nav(true);
    if ($newer): ?><div class="alert alert-info d-flex flex-wrap align-items-center gap-2 py-2">
      <span class="me-auto">A content file (<code>seed.sql</code>) has been uploaded that hasn’t been loaded into the database yet.</span>
      <a class="btn btn-sm btn-info" href="admin.php?a=sync">Review &amp; update</a></div><?php endif; ?>
    <h1 class="h3 mb-1">Cards</h1>
    <p class="text-secondary">Pick a card type to edit. Changes save straight to the database and appear on the website immediately.</p>
    <div class="row g-3">
    <?php foreach ($CATS as $c => $label): ?>
      <div class="col-6 col-md-4 col-lg-3"><a class="card text-decoration-none h-100" href="admin.php?a=list&cat=<?= e($c) ?>">
        <div class="card-body"><div class="h5 mb-1"><?= e($label) ?></div><div class="text-secondary"><?= (int)($n[$c] ?? 0) ?> cards</div></div></a></div>
    <?php endforeach; ?>
    </div>
    <p class="mt-4 small text-secondary">
      <a href="admin.php?a=export">Download every card as JSON</a> (a backup, or a way to carry edits back into the game files).
      Note: re-importing <code>seed.sql</code> overwrites everything edited here — don’t, unless you want to reset the site to the generated version.
    </p>
    <?php foot(); exit;
}

/* ── list one category ── */
if ($a === 'list') {
    $cat = (string)($_GET['cat'] ?? ''); if (!isset($CATS[$cat])) go('', 'Unknown card type.', 'danger');
    $rows = cards($cat);
    $textKeys = ['spell' => ['effect', 'upcast'], 'item' => ['passive', 'active'], 'monster' => ['healthy', 'wounded'], 'quest' => ['goal'], 'encounter' => ['narrative'],
                 'ultimate' => ['effect'], 'darkpact' => ['effect'], 'hero' => ['ability_desc'], 'tile' => ['flavor'], 'fate' => ['short'], 'story' => ['subtitle']][$cat] ?? [];
    head($CATS[$cat]); nav(true); ?>
    <div class="d-flex flex-wrap align-items-end gap-2 mb-3">
      <div class="me-auto"><h1 class="h3 mb-0"><?= e($CATS[$cat]) ?> <span class="text-secondary fs-6">(<?= count($rows) ?>)</span></h1></div>
      <input class="form-control form-control-sm" style="max-width:240px" id="flt" placeholder="Filter…">
      <a class="btn btn-sm btn-outline-secondary" href="admin.php?a=export&cat=<?= e($cat) ?>">Export JSON</a>
    </div>
    <div class="table-responsive"><table class="table table-hover align-middle">
      <thead><tr><th>#</th><th>Name</th><th>Section</th><th>Rarity / tier</th>
        <?php foreach ($textKeys as $k) echo '<th>' . e(ucfirst($k)) . ' <span class="cc">chars</span></th>'; ?><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr><td class="text-secondary"><?= (int)$r['sort_order'] ?></td>
          <td><a href="admin.php?a=edit&id=<?= (int)$r['id'] ?>"><?= e($r['name']) ?></a></td>
          <td><?= e($r['section']) ?></td><td><?= e(trim($r['rarity'] . ' ' . $r['tier'])) ?></td>
          <?php foreach ($textKeys as $k) { $v = (string)($r['d'][$k] ?? ''); echo '<td class="small"><span class="text-secondary">' . e(mb_strimwidth($v, 0, 70, '…')) . '</span> <span class="cc">' . mb_strlen($v) . '</span></td>'; } ?>
          <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="admin.php?a=edit&id=<?= (int)$r['id'] ?>">Edit</a></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <script>
      document.getElementById('flt').addEventListener('input', function () {
        var q = this.value.toLowerCase();
        document.querySelectorAll('tbody tr').forEach(function (tr) { tr.style.display = tr.textContent.toLowerCase().includes(q) ? '' : 'none'; });
      });
    </script>
    <?php foot(); exit;
}

/* ── edit one card ── */
if ($a === 'edit') {
    $id = (int)($_GET['id'] ?? 0);
    $row = q('SELECT * FROM cards WHERE id = ?', [$id])[0] ?? null;
    if (!$row) go('', 'Card not found.', 'danger');
    $d = json_decode($row['data'], true) ?: [];
    head($row['name']); nav(true); ?>
    <nav aria-label="breadcrumb"><ol class="breadcrumb small">
      <li class="breadcrumb-item"><a href="admin.php">Cards</a></li>
      <li class="breadcrumb-item"><a href="admin.php?a=list&cat=<?= e($row['category']) ?>"><?= e($CATS[$row['category']] ?? $row['category']) ?></a></li>
      <li class="breadcrumb-item active"><?= e($row['name']) ?></li></ol></nav>
    <form method="post" action="admin.php?a=save" id="f"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
      <div class="card mb-3"><div class="card-body"><div class="row g-3">
        <div class="col-md-6"><label class="form-label">Name <?= cc($row['name']) ?></label><input class="form-control cnt" name="name" value="<?= e($row['name']) ?>" required></div>
        <div class="col-md-6"><label class="form-label">Section</label><input class="form-control" name="section" value="<?= e($row['section']) ?>"></div>
        <div class="col-md-4"><label class="form-label">Rarity</label><input class="form-control" name="rarity" value="<?= e($row['rarity']) ?>"></div>
        <div class="col-md-4"><label class="form-label">Tier</label><input class="form-control" name="tier" value="<?= e($row['tier']) ?>"></div>
        <div class="col-md-4"><label class="form-label">Order on page</label><input class="form-control" type="number" name="sort_order" value="<?= (int)$row['sort_order'] ?>"></div>
      </div></div></div>
      <div class="card mb-3"><div class="card-body"><div class="row g-3">
      <?php foreach ($d as $k => $v):
          $kk = e((string)$k);
          if (is_bool($v)): ?>
            <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="f[<?= $kk ?>]" id="f_<?= $kk ?>" <?= $v ? 'checked' : '' ?>><label class="form-check-label" for="f_<?= $kk ?>"><?= $kk ?></label></div></div>
          <?php elseif (is_array($v)): $j = json_encode($v, jflags() | JSON_PRETTY_PRINT); ?>
            <div class="col-12"><label class="form-label"><?= $kk ?> <span class="cc">JSON — keep the structure</span></label>
              <textarea class="form-control font-monospace" name="f[<?= $kk ?>]" rows="<?= min(14, substr_count($j, "\n") + 2) ?>"><?= e($j) ?></textarea></div>
          <?php elseif (is_int($v) || is_float($v)): ?>
            <div class="col-md-3"><label class="form-label"><?= $kk ?></label><input class="form-control" type="number" step="any" name="f[<?= $kk ?>]" value="<?= e((string)$v) ?>"></div>
          <?php else: $s = (string)$v; $long = mb_strlen($s) > 70 || str_contains($s, "\n"); ?>
            <div class="<?= $long ? 'col-12' : 'col-md-6' ?>"><label class="form-label"><?= $kk ?> <?= cc($s) ?></label>
              <?php if ($long): ?><textarea class="form-control cnt" name="f[<?= $kk ?>]" rows="<?= max(2, min(10, (int)ceil(mb_strlen($s) / 95) + substr_count($s, "\n"))) ?>"><?= e($s) ?></textarea>
              <?php else: ?><input class="form-control cnt" name="f[<?= $kk ?>]" value="<?= e($s) ?>"><?php endif; ?></div>
          <?php endif;
      endforeach; ?>
      </div></div></div>
      <div class="sticky-save d-flex gap-2 align-items-center">
        <button class="btn btn-primary">Save changes</button>
        <a class="btn btn-outline-secondary" href="admin.php?a=list&cat=<?= e($row['category']) ?>">Back to list</a>
        <span class="text-secondary small ms-2" id="dirty"></span>
        <button class="btn btn-outline-light ms-auto" type="submit" formaction="admin.php?a=clone" formnovalidate>Duplicate</button>
        <button class="btn btn-outline-danger" type="submit" formaction="admin.php?a=delete" formnovalidate onclick="return confirm('Delete this card from the site? (You can restore it from History.)')">Delete</button>
      </div>
    </form>
    <script>
      var f = document.getElementById('f');
      f.querySelectorAll('.cnt').forEach(function (el) {
        var badge = el.closest('div').querySelector('.cc');
        el.addEventListener('input', function () { badge.textContent = el.value.length + ' chars'; });
      });
      f.addEventListener('input', function () { document.getElementById('dirty').textContent = 'Unsaved changes'; });
      window.addEventListener('beforeunload', function (e) { if (document.getElementById('dirty').textContent && !f.dataset.sub) { e.preventDefault(); e.returnValue = ''; } });
      f.addEventListener('submit', function () { f.dataset.sub = 1; });
    </script>
    <?php foot(); exit;
}

/* ── update site content from seed.sql ── */
if ($a === 'sync') {
    $st = sync_state(); $has = is_file(seed_file()); $cur = seed_hash();
    $same = $st && $st['seed_hash'] === $cur;
    $bk = q('SELECT id, label, created_at FROM content_backup ORDER BY id DESC');
    head('Update content'); nav(true); ?>
    <h1 class="h3 mb-1">Update site content</h1>
    <p class="text-secondary">When you regenerate the site, upload the new files (including <code>database/seed.sql</code>), then click the button here. No phpMyAdmin needed.</p>
    <div class="card mb-4" style="max-width:720px"><div class="card-body">
      <dl class="row mb-3 small">
        <dt class="col-sm-4">seed.sql on the server</dt><dd class="col-sm-8"><?= $has ? e(date('Y-m-d H:i', filemtime(seed_file()))) . ' · ' . number_format(filesize(seed_file()) / 1024, 0) . ' KB' : '<span class="text-danger">not found</span>' ?></dd>
        <dt class="col-sm-4">Last loaded</dt><dd class="col-sm-8"><?= $st ? e($st['imported_at']) : 'never (content came from a manual import)' ?></dd>
        <dt class="col-sm-4">Status</dt><dd class="col-sm-8"><?= !$has ? '—' : ($same ? '<span class="text-success">Database matches this seed.sql</span>' : '<span class="text-warning">New content is waiting to be loaded</span>') ?></dd>
      </dl>
      <form method="post" action="admin.php?a=dosync" onsubmit="return confirm('Replace ALL cards and pages with the content in seed.sql? Edits made in this admin since the last update will be replaced (a backup is saved first).')"><?= csrf_field() ?>
        <?php if (is_mysql()): ?><div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="rebuild" id="rb"><label class="form-check-label small" for="rb">Also rebuild the tables from schema.sql (only needed if a new version adds or changes columns)</label></div><?php endif; ?>
        <button class="btn btn-primary" <?= $has ? '' : 'disabled' ?>>Update site content from seed.sql</button>
      </form>
      <p class="small text-secondary mt-3 mb-0">This replaces every card and page with the generated version. It runs as a single step — if anything fails, nothing changes. The admin login, history and backups are left alone.</p>
    </div></div>
    <h2 class="h5">Backups</h2>
    <p class="small text-secondary">Saved automatically before each update or restore (last 10).</p>
    <div class="table-responsive" style="max-width:720px"><table class="table align-middle"><tbody>
    <?php foreach ($bk as $b): ?><tr><td><?= e($b['label']) ?></td>
      <td class="text-end"><form method="post" action="admin.php?a=dorestore" class="m-0 d-inline"><?= csrf_field() ?><input type="hidden" name="bid" value="<?= (int)$b['id'] ?>">
        <button class="btn btn-sm btn-outline-warning" onclick="return confirm('Restore the site content from this backup?')">Restore</button></form></td></tr><?php endforeach;
      if (!$bk) echo '<tr><td class="text-secondary">No backups yet.</td></tr>'; ?>
    </tbody></table></div>
    <?php foot(); exit;
}

/* ── pages ── */
if ($a === 'pages') {
    $ps = q('SELECT slug, title, heading FROM pages ORDER BY slug');
    head('Pages'); nav(true); ?>
    <h1 class="h3 mb-3">Pages</h1>
    <div class="table-responsive"><table class="table table-hover align-middle"><thead><tr><th>Page</th><th>Title</th><th></th></tr></thead><tbody>
    <?php foreach ($ps as $p): ?><tr><td><code class="k"><?= e($p['slug']) ?></code></td><td><?= e($p['title']) ?></td>
      <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="admin.php?a=editpage&slug=<?= urlencode($p['slug']) ?>">Edit</a></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php foot(); exit;
}
if ($a === 'editpage') {
    $slug = (string)($_GET['slug'] ?? '');
    $p = q('SELECT * FROM pages WHERE slug = ?', [$slug])[0] ?? null;
    if (!$p) go('a=pages', 'Page not found.', 'danger');
    head($p['title']); nav(true); ?>
    <nav aria-label="breadcrumb"><ol class="breadcrumb small"><li class="breadcrumb-item"><a href="admin.php?a=pages">Pages</a></li><li class="breadcrumb-item active"><?= e($p['slug']) ?></li></ol></nav>
    <form method="post" action="admin.php?a=savepage"><?= csrf_field() ?><input type="hidden" name="slug" value="<?= e($p['slug']) ?>">
      <div class="card mb-3"><div class="card-body"><div class="row g-3">
        <?php foreach (['title' => 'Browser title', 'eyebrow' => 'Eyebrow', 'heading' => 'Heading', 'download_label' => 'Download button label', 'download_file' => 'Download file (under pdfs/)'] as $k => $lab): ?>
          <div class="col-md-6"><label class="form-label"><?= e($lab) ?></label><input class="form-control" name="<?= e($k) ?>" value="<?= e((string)$p[$k]) ?>"></div>
        <?php endforeach; ?>
        <div class="col-12"><label class="form-label">Tagline</label><textarea class="form-control" name="tagline" rows="2"><?= e((string)$p['tagline']) ?></textarea></div>
        <div class="col-12"><label class="form-label">Body (HTML) <span class="cc">tokens like <code>{{PILLS}}</code> are filled in by the site — leave them in place</span></label>
          <textarea class="form-control font-monospace" name="body_html" rows="22"><?= e((string)$p['body_html']) ?></textarea></div>
      </div></div></div>
      <div class="sticky-save d-flex gap-2"><button class="btn btn-primary">Save page</button><a class="btn btn-outline-secondary" href="admin.php?a=pages">Back</a>
        <a class="btn btn-outline-light ms-auto" target="_blank" href="<?= e($p['slug']) ?>.html">View page ↗</a></div>
    </form>
    <?php foot(); exit;
}

/* ── history ── */
if ($a === 'history') {
    $h  = q('SELECT * FROM card_history ORDER BY id DESC LIMIT 100');
    $ph = q('SELECT * FROM page_history ORDER BY id DESC LIMIT 30');
    head('History'); nav(true); ?>
    <h1 class="h3 mb-1">History</h1><p class="text-secondary">Every save, duplicate and delete is recorded. “Restore” puts the older version back (and keeps the current one in history too).</p>
    <div class="table-responsive"><table class="table align-middle"><thead><tr><th>When</th><th>Card</th><th>Type</th><th>Action</th><th></th></tr></thead><tbody>
    <?php foreach ($h as $r): ?><tr><td class="small text-secondary"><?= e($r['changed_at']) ?></td><td><?= e($r['name']) ?></td><td><?= e($r['category']) ?></td><td><?= e($r['action']) ?></td>
      <td class="text-end"><?php if ($r['old_row']): ?><form method="post" action="admin.php?a=restore" class="m-0"><?= csrf_field() ?><input type="hidden" name="hid" value="<?= (int)$r['id'] ?>">
        <button class="btn btn-sm btn-outline-warning" onclick="return confirm('Restore the version from before this change?')">Restore</button></form><?php endif; ?></td></tr><?php endforeach;
      if (!$h) echo '<tr><td colspan="5" class="text-secondary">No card changes yet.</td></tr>'; ?>
    </tbody></table></div>
    <?php if ($ph): ?><h2 class="h5 mt-4">Pages</h2><div class="table-responsive"><table class="table align-middle"><tbody>
    <?php foreach ($ph as $r): ?><tr><td class="small text-secondary"><?= e($r['changed_at']) ?></td><td><code class="k"><?= e($r['slug']) ?></code></td>
      <td class="text-end"><form method="post" action="admin.php?a=restorepage" class="m-0"><?= csrf_field() ?><input type="hidden" name="hid" value="<?= (int)$r['id'] ?>">
        <button class="btn btn-sm btn-outline-warning" onclick="return confirm('Restore the page as it was before this change?')">Restore</button></form></td></tr><?php endforeach; ?>
    </tbody></table></div><?php endif;
    foot(); exit;
}

/* ── account ── */
if ($a === 'account') {
    head('Account'); nav(true); ?>
    <h1 class="h3 mb-3">Change login</h1>
    <div class="card" style="max-width:480px"><div class="card-body">
      <form method="post" action="admin.php?a=account"><?= csrf_field() ?>
        <div class="mb-3"><label class="form-label">User name</label><input class="form-control" name="user" value="<?= e($cred['user']) ?>" required></div>
        <div class="mb-3"><label class="form-label">Current password</label><input class="form-control" type="password" name="cur" autocomplete="current-password" required></div>
        <div class="mb-3"><label class="form-label">New password (10+ characters)</label><input class="form-control" type="password" name="p1" autocomplete="new-password" required></div>
        <div class="mb-3"><label class="form-label">New password again</label><input class="form-control" type="password" name="p2" autocomplete="new-password" required></div>
        <button class="btn btn-primary">Update login</button>
      </form></div></div>
    <?php foot(); exit;
}

go('', 'Unknown page.', 'danger');
