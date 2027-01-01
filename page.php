<?php
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/render.php';
require_once __DIR__ . '/inc/sync.php';
autosync_check();                    // loads a newly deployed seed.sql automatically (see inc/sync.php)

$slug = preg_replace('/[^a-z0-9-]/', '', strtolower($_GET['p'] ?? 'index')) ?: 'index';
$rows = q('SELECT * FROM pages WHERE slug = ?', [$slug]);
if (!$rows) {
    http_response_code(404);
    $rows = [['slug' => '404', 'title' => 'Not found', 'kind' => 'prose', 'layout' => 'wrap', 'eyebrow' => '404',
              'heading' => 'Page not found', 'tagline' => 'That page does not exist.', 'download_label' => '',
              'download_file' => '', 'body_html' => '']];
}
$p = $rows[0];

render_head($p['title']);
render_nav($p['slug']);
echo '<div class="page-content">', "\n";

if ($p['kind'] === 'raw') {                        // home page: free-form body with two live blocks
    $body = $p['body_html'];
    $n = fn($cat) => (int) q('SELECT COUNT(*) AS n FROM cards WHERE category = ?', [$cat])[0]['n'];
    $stats = ['heroes' => $n('hero'), 'monsters' => $n('monster'), 'items' => $n('item'), 'spells' => $n('spell'),
              'quests' => (int) q("SELECT COUNT(*) AS n FROM cards WHERE category='quest' AND tier<>'Final'")[0]['n'],
              'encounters' => $n('encounter'), 'tiles' => $n('tile'), 'dark_pacts' => $n('darkpact')];
    $pill = fn($c, $l) => '<span class="badge rounded-pill pill">' . $c . ' ' . $l . '</span>';
    $pills = '<div class="pill-row">' . $pill($stats['heroes'], 'Heroes') . $pill($stats['monsters'], 'Monsters')
           . $pill($stats['items'], 'Items') . $pill($stats['spells'], 'Spells') . $pill($stats['quests'], 'Quests')
           . $pill($stats['encounters'], 'Encounters') . $pill($stats['tiles'], 'Realm Tiles')
           . $pill($stats['dark_pacts'], 'Dark Pacts') . '</div>';
    $tiles = [ // class, slug, count, label, description
        ['tier-common', 'heroes', $stats['heroes'], 'Heroes', 'Stats, abilities, starting gear'],
        ['tier-elite', 'monsters', $stats['monsters'], 'Monsters', 'Common, Elite, and Boss bestiary'],
        ['', 'items', $stats['items'], 'Items', 'Weapons, trinkets, tomes &amp; more'],
        ['', 'spells', $stats['spells'], 'Spells', 'Common and Arcane magic'],
        ['', 'encounters', $stats['encounters'], 'Encounter Cards', '9 per tile, across 6 Realm decks'],
        ['', 'quests', $stats['quests'], 'Quests', 'Revealed one at a time, path to the Final Quest'],
        ['', 'tiles', $stats['tiles'], 'Realm Tiles', 'The modular octagon-tile board'],
        ['tier-boss', 'doom-track', 13, 'Blight Track', 'The shared pressure clock'],
        ['tier-boss', 'dark-pacts', $stats['dark_pacts'], 'Dark Pacts', 'Drawn when Corruption hits 6 or 0'],
        ['', 'fate', 19, 'Fate Tokens', 'The bag that drives every round'],
        ['', 'merchant', 1, 'The Merchant', 'Travelling NPC &amp; trade rules'],
        ['', 'ultimates', $n('ultimate'), 'Ultimates', 'Level 5 signature powers'],
    ];
    $grid = '<div class="section-grid">';
    foreach ($tiles as [$cls, $s, $count, $label, $desc])
        $grid .= '<a class="section-card' . ($cls ? " $cls" : '') . '" href="' . $s . '.html"><span class="count">' . $count
               . '</span><span class="label">' . $label . '</span><span class="desc">' . $desc . '</span></a>';
    $grid .= '</div>';
    echo str_replace(['{{PILLS}}', '{{SECTION_GRID}}'], [$pills, $grid], $body), "\n";
    render_foot(false);
    exit;
}

echo '<main class="' . e($p['layout'] ?: 'wrap') . '">', "\n";
echo '<header class="hero"><div class="eyebrow">' . $p['eyebrow'] . '</div><h1>' . $p['heading'] . '</h1>';
if ($p['tagline'] !== '') echo '<p class="tagline">' . $p['tagline'] . '</p>';
if ($slug === 'encounters') {
    echo '<div class="pill-row" style="justify-content:center;">';
    foreach (array_unique(array_column(q("SELECT section FROM cards WHERE category='encounter' ORDER BY sort_order"), 'section')) as $t)
        echo '<span class="badge rounded-pill pill">' . e($t) . '</span>';
    echo '</div>';
}
echo "</header>\n";
if ($p['download_file'] !== '')
    echo '<div class="dl-btn-wrap"><a class="btn dl-btn" href="' . e($p['download_file']) . '" download><span class="arrow">&darr;</span> ' . $p['download_label'] . "</a></div>\n";

switch ($slug) {
    case 'heroes':
        $heroes = cards('hero');
        echo '<div class="dl-row">';
        foreach ($heroes as $h)
            echo '<a class="btn dl-btn" href="' . e($h['d']['sheet']) . '" download><span class="arrow">&darr;</span> ' . e($h['d']['first']) . '</a>';
        echo '</div>';
        foreach ($heroes as $h) echo card_hero($h), "\n";
        break;
    case 'monsters':   render_sections(cards('monster'), 'card_monster'); break;
    case 'items':      render_sections(cards('item'), 'card_item', false, true); break;
    case 'spells':     render_sections(cards('spell'), 'card_spell', false, true); break;
    case 'quests':
        $all = cards('quest');
        render_sections(array_filter($all, fn($c) => !$c['d']['final']), 'card_quest', true, false, false);
        render_sections(array_filter($all, fn($c) => $c['d']['final']), 'card_quest', false);
        break;
    case 'encounters': render_sections(cards('encounter'), 'card_encounter', false, true); break;
    case 'ultimates':  foreach (cards('ultimate') as $c) echo card_ultimate($c), "\n"; break;
    case 'dark-pacts': foreach (cards('darkpact') as $c) echo card_darkpact($c), "\n"; break;
    case 'tiles':      echo '<div class="row g-3">'; foreach (cards('tile') as $c) echo card_tile($c), "\n"; echo '</div>'; break;
    case 'stories':    render_sections(cards('story'), 'card_story'); break;
    case 'fate':
        foreach (cards('fate') as $c) echo card_fate($c), "\n";
        echo '<h2>Prophecy Tokens</h2><div class="dl-row">';
        foreach (cards('prophecy') as $c)
            echo '<div class="ec-card" style="border-left: 3px solid ' . e($c['d']['hex']) . '"><h3>' . e($c['name'])
               . '</h3><p class="muted">&rarr; ' . e($c['d']['tile']) . '</p></div>';
        echo '</div>', $p['body_html'];
        break;
    case 'downloads':
        $sec = [];
        foreach (q('SELECT * FROM downloads ORDER BY sort_order') as $r) $sec[$r['section']][] = $r;
        foreach ($sec as $title => $list) {
            $label = $title === 'The Full Rulebook' ? 'Download PDF' : 'Download';
            echo '<h2>' . $title . '</h2><div class="downloads-list">';
            foreach ($list as $r)
                echo '<div class="ec-card"><div><h3>' . $r['title'] . '</h3><div class="desc">' . $r['description'] . '</div></div>'
                   . '<a class="btn dl-btn" href="pdfs/' . e($r['filename']) . '" download><span class="arrow">&darr;</span> ' . $label . '</a></div>';
            echo '</div>';
        }
        break;
    case 'miniatures':
        // The 3D-print STL zip is far too big for the repo: it is uploaded to downloads/ on the server by hand.
        // Its button shows only once the file is there.
        $stl = __DIR__ . '/downloads/Ellowyn_STLs.zip';
        if (is_file($stl))
            echo '<div class="dl-btn-wrap"><a class="btn dl-btn" href="downloads/Ellowyn_STLs.zip" download><span class="arrow">&darr;</span> '
               . 'Download STL Files for 3D Printing (.zip, ' . number_format(filesize($stl) / 1048576) . ' MB)</a></div>';
        echo '<div class="mini-grid">';
        foreach (q('SELECT * FROM miniatures ORDER BY sort_order') as $m)
            echo '<div class="mini-card"><a href="' . e($m['image']) . '" target="_blank" rel="noopener"><img src="' . e($m['image'])
               . '" alt="' . e($m['name']) . ' miniature" loading="lazy"></a><div class="mini-info"><h3>' . e($m['name'])
               . '</h3><div class="mini-role">' . $m['role'] . '</div></div></div>';
        echo '</div>';
        break;
    default:           echo $p['body_html'];
}
echo "</main>\n";
render_foot();
