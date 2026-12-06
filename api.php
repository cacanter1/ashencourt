<?php
// JSON API:  api.php?cat=items|monsters|spells|...  [&q=text] [&tag=Rare]
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/sync.php';
autosync_check();
header('Content-Type: application/json; charset=utf-8');
$map = ['heroes' => 'hero', 'monsters' => 'monster', 'items' => 'item', 'spells' => 'spell', 'quests' => 'quest',
        'encounters' => 'encounter', 'ultimates' => 'ultimate', 'dark-pacts' => 'darkpact', 'fate' => 'fate',
        'tiles' => 'tile', 'stories' => 'story'];
$cat = $map[$_GET['cat'] ?? ''] ?? null;
if (!$cat) { http_response_code(400); echo json_encode(['error' => 'unknown cat', 'valid' => array_keys($map)]); exit; }
$sql = 'SELECT name, section, rarity, tier, data FROM cards WHERE category = ?';
$args = [$cat];
if (($q = trim($_GET['q'] ?? '')) !== '') { $sql .= ' AND search_text LIKE ?'; $args[] = '%' . strtolower($q) . '%'; }
if (($t = trim($_GET['tag'] ?? '')) !== '') { $sql .= ' AND (rarity = ? OR tier = ?)'; array_push($args, $t, $t); }
$out = [];
foreach (q($sql . ' ORDER BY sort_order', $args) as $r) {
    $d = json_decode($r['data'], true); unset($d['section_desc']);
    $out[] = ['name' => $r['name'], 'section' => $r['section'], 'rarity' => $r['rarity'], 'tier' => $r['tier']] + $d;
}
echo json_encode(['count' => count($out), 'cards' => $out], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
