<?php
// Card renderers. Each mirrors the markup the static generators produced, so
// style.css applies unchanged. Content fields hold trusted, admin-authored
// HTML (entities, <b>, etc.) and are output as-is; names/alt text are escaped.

function img(string $cls, string $src, string $alt): string {
    return $src === '' ? '' : '<img class="' . $cls . '" src="' . e($src) . '" alt="' . e($alt) . '">';
}
function attrs(array $c, string $extra = ''): string {
    return ' data-search="' . e($c['search_text']) . '" data-tag="' . e($c['tier'] ?: $c['rarity']) . '"' . $extra;
}

function card_hero(array $c): string {
    $d = $c['d']; $stats = '';
    foreach ($d['attrs'] as $k => $v) $stats .= "<div class=\"stat\"><b>$k</b> $v</div>";
    return '<div class="hero-full-card js-card"' . attrs($c) . '>'
      . img('hero-card-image', $d['image'], $c['name'] . ' — ' . $d['cls'] . ', full character card')
      . '<div class="ec-card"><div class="meta">' . $d['cls'] . '</div><h3>' . e($c['name']) . '</h3>'
      . '<div class="stat-row">' . $stats . "<div class=\"stat\"><b>HP</b> {$d['hp']}</div><div class=\"stat\"><b>MOV</b> {$d['mov']}</div></div>"
      . "<p><span class=\"tag\">{$d['ability']}</span> {$d['ability_desc']}</p>"
      . "<p class=\"muted\"><b>Starting item:</b> {$d['starting_item']} &middot; <b>Background:</b> {$d['background']}</p>"
      . "<p class=\"flavour\">{$d['play']}</p></div></div>";
}

function card_monster(array $c): string {
    $d = $c['d'];
    $cls = ['Common' => 'tier-common', 'Elite' => 'tier-elite', 'Boss' => 'tier-boss'][$d['tier']];
    return '<div class="ec-card ' . $cls . ' js-card"' . attrs($c) . '>'
      . img('monster-portrait', $d['image'], $c['name'])
      . "<div class=\"meta\">{$d['tier']} &middot; ACT {$d['act']} &middot; {$d['element']}</div><h3>" . e($c['name']) . '</h3>'
      . "<div class=\"stat-row\"><div class=\"stat\"><b>Toughness</b> {$d['tgh']} &rarr; {$d['tgh2']}</div>"
      . "<div class=\"stat\"><b>DMG</b> {$d['dmg']}</div><div class=\"stat\"><b>COR</b> {$d['cor']}</div>"
      . "<div class=\"stat\"><b>MOV</b> {$d['mov']}</div><div class=\"stat\"><b>Drop</b> {$d['drop']}</div></div>"
      . "<p class=\"muted\"><b>Hunter:</b> {$d['hunter']}</p><p><b>Healthy:</b> {$d['healthy']}</p><p><b>Wounded:</b> {$d['wounded']}</p></div>";
}

function card_item(array $c): string {
    $d = $c['d'];
    $cost = $d['cost'] !== null ? $d['cost'] . ' gold' : '&mdash;';
    $rarity = strtolower(preg_replace('/[^A-Za-z]/', '', $c['rarity']));
    return '<div class="col-md-6 js-card"' . attrs($c) . '><article class="ec-card art-card item-card rarity-' . $rarity . '">'
      . '<figure class="art-figure">' . img('art-image', $d['image'], $c['name'])
      . "<figcaption><span class=\"art-kicker\">{$d['meta_type']} &middot; $cost</span><h3>" . e($c['name']) . '</h3></figcaption></figure>'
      . "<div class=\"art-body\"><p class=\"art-note\">{$d['hero']}</p>"
      . ($d['passive'] ? "<p><b>Passive:</b> {$d['passive']}</p>" : '')
      . ($d['active'] ? "<p class=\"art-extra\"><b>{$d['action_label']}:</b> {$d['active']}</p>" : '')
      . "<p class=\"flavour\">{$d['flavour']}</p></div></article></div>";
}

function card_spell(array $c): string {
    $d = $c['d']; $school = strtolower(preg_replace('/[^A-Za-z]/', '', $d['school']));
    return '<div class="col-md-6 js-card"' . attrs($c) . '><article class="ec-card art-card spell-card school-' . $school . '">'
      . '<figure class="art-figure">' . img('art-image', $d['image'], $c['name'])
      . "<figcaption><span class=\"art-kicker\">{$d['school']} &middot; INT {$d['int_req']}+</span><h3>" . e($c['name']) . '</h3></figcaption></figure>'
      . "<div class=\"art-body\"><p class=\"art-note\"><b>Test:</b> {$d['test']}</p><p><b>Effect:</b> {$d['effect']}</p>"
      . "<p class=\"art-extra\"><b>Upcast:</b> {$d['upcast']}</p><p class=\"flavour\">{$d['flavour']}</p></div></article></div>";
}

function card_quest(array $c): string {
    $d = $c['d'];
    $lab = '<p class="muted" style="font-size:0.8em;letter-spacing:0.05em;text-transform:uppercase;margin-bottom:2px;"><b>%s</b></p>';
    return '<div class="ec-card js-card"' . attrs($c) . ($d['final'] ? ' style="border-left-color:#B8324A;"' : '') . '>'
      . img('quest-portrait', $d['image'], $c['name']) . '<h3>' . e($c['name']) . '</h3>' . sprintf($lab, 'When Revealed')
      . "<p class=\"flavour\">{$d['intro']}</p><p><b>Goal:</b> {$d['goal']}</p><p class=\"muted\"><b>Tracker:</b> {$d['tracker']}</p>"
      . "<p><b>Reward:</b> {$d['reward']}</p>" . sprintf($lab, 'Completion') . "<p class=\"flavour\">{$d['flavour']}</p></div>";
}

function card_encounter(array $c): string {
    $d = $c['d'];
    $st = fn(string $k): string => !empty($d[$k]) ? "<em>{$d[$k]}</em> " : '';
    return '<div class="col-md-6 js-card"' . attrs($c) . '><div class="ec-card">'
      . "<div class=\"meta\">{$d['type']} &middot; Test: {$d['test']}</div><h3>" . e($c['name']) . '</h3>'
      . "<p class=\"flavour\">{$d['narrative']}</p><p><b>Success:</b> " . $st('success_res') . "{$d['success']}</p>"
      . "<p><b>Failure:</b> " . $st('failure_res') . "{$d['failure']}</p>"
      . "<p class=\"muted\"><b>Glory Branch:</b> " . $st('clue_res') . "{$d['clue']}</p></div></div>";
}

function card_ultimate(array $c): string {
    $d = $c['d']; $li = '';
    foreach ($d['bullets'] as $b) $li .= "<li>$b</li>";
    return '<div class="ultimate-full-card js-card"' . attrs($c) . '>'
      . img('ultimate-card-image', $d['image'], $d['hero'] . ' using ' . $c['name'])
      . "<div class=\"ec-card\"><div class=\"meta\">{$d['hero']} &middot; {$d['cls']}</div><h3>" . e($c['name']) . '</h3>'
      . "<p class=\"muted\">{$d['trigger']} &middot; {$d['cost']}</p><p>{$d['effect']}</p><ul>$li</ul>"
      . "<p><b>Upside:</b> {$d['upside']}</p><p class=\"muted\"><b>Limit:</b> {$d['limit']}</p><p class=\"flavour\">{$d['flavour']}</p></div></div>";
}

function card_darkpact(array $c): string {
    $d = $c['d'];
    return '<div class="darkpact-full-card js-card"' . attrs($c) . '>' . img('darkpact-card-image', $d['image'], $c['name'] . ' Dark Pact card art')
      . '<div class="ec-card tier-boss"><h3>' . e($c['name']) . "</h3><p class=\"flavour\">{$d['flavour']}</p><p><b>Effect:</b> {$d['effect']}</p></div></div>";
}

function card_fate(array $c): string {
    return '<div class="ec-card fate-card js-card"' . attrs($c) . '>' . img('fate-icon-image', $c['d']['image'], $c['name'] . ' Fate token icon')
      . '<h3>' . e($c['name']) . "</h3><p>{$c['d']['short']}</p></div>";
}

function card_tile(array $c): string {
    $d = $c['d']; $locs = '';
    foreach ($d['locations'] as $l)
        $locs .= '<li><b>' . e($l['name']) . '</b> &mdash; ' . ($l['center'] ? 'Center' : 'Perimeter') . ', ' . e($l['icon']) . ' icon</li>';
    return '<div class="col-md-6 js-card"' . attrs($c) . '><div class="ec-card tile-card">' . img('tile-image', $d['image'], $c['name'])
      . "<div class=\"meta\">{$d['element']} Element</div><h3>" . e($c['name']) . "</h3><p class=\"muted\">{$d['subtitle']}</p>"
      . "<p class=\"flavour\">{$d['flavor']}</p><ul>$locs</ul></div></div>";
}

function card_story(array $c): string {
    $d = $c['d']; $ps = '';
    foreach ($d['paragraphs'] as $p) $ps .= "<p>$p</p>";
    return '<div class="ec-card js-card"' . attrs($c) . '>' . img('story-portrait', $d['image'], $c['name'])
      . '<h3>' . e($c['name']) . "</h3><div class=\"meta\">{$d['subtitle']}</div>"
      . "<div class=\"story-block\" style=\"margin:1rem 0 0;max-width:none;\">$ps</div></div>";
}

/**
 * Group cards by section and print: <h2>Section (n)</h2><p class="muted">desc</p> cards...
 * $row_wrap puts the cards of a section inside <div class="row g-3">.
 */
function render_sections(array $cards, callable $fn, bool $count = true, bool $row_wrap = false, bool $headings = true): void {
    $groups = [];
    foreach ($cards as $c) $groups[$c['section']][] = $c;
    foreach ($groups as $title => $list) {
        if ($headings) {
            $n = count($list);
            echo '<h2>' . e($title) . ($count ? " ($n)" : '') . '</h2>';
            $desc = $list[0]['d']['section_desc'] ?? '';
            if ($desc !== '') echo '<p class="muted">' . $desc . '</p>';
        }
        echo $row_wrap ? '<div class="row g-3">' : '';
        foreach ($list as $c) echo $fn($c), "\n";
        echo $row_wrap ? '</div>' : '';
    }
}
