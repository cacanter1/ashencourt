<?php
require_once __DIR__ . '/db.php';

function render_head(string $title): void { ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $title ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="style.css?v=12">
<link rel="icon" type="image/svg+xml" href="favicon.svg?v=5">
<link rel="icon" href="favicon.ico?v=5" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="favicon-32x32.png?v=5">
<link rel="icon" type="image/png" sizes="16x16" href="favicon-16x16.png?v=5">
<link rel="icon" type="image/png" sizes="192x192" href="favicon-192x192.png?v=5">
<link rel="apple-touch-icon" href="apple-touch-icon.png?v=5">
</head>
<body>
<?php }

/** Sidebar nav, built from the nav_items table. */
function render_nav(string $current): void {
    $items = q('SELECT * FROM nav_items ORDER BY sort_order');
    echo '<button class="sidebar-toggle" id="sidebarToggle" aria-label="Toggle menu" aria-expanded="false" aria-controls="sidenav"><span></span><span></span><span></span></button>', "\n";
    echo '<div class="sidenav-overlay" id="sidenavOverlay"></div>', "\n";
    echo '<nav class="sidenav" id="sidenav">', "\n";
    echo '  <a class="brand" href="index.html"><svg class="brand-star" viewBox="-12 -12 24 24" aria-hidden="true" focusable="false"><polygon points="0.00,-11.00 1.76,-4.25 7.78,-7.78 4.25,-1.76 11.00,0.00 4.25,1.76 7.78,7.78 1.76,4.25 0.00,11.00 -1.76,4.25 -7.78,7.78 -4.25,1.76 -11.00,0.00 -4.25,-1.76 -7.78,-7.78 -1.76,-4.25"/><circle r="1.9"/></svg><span>Ellowyn<br>Chronicles</span></a>', "\n";
    $open = null;
    foreach ($items as $it) {
        $href = $it['slug'] . '.html';
        $active = $it['slug'] === $current;
        if ($it['group_label'] !== '') {
            if ($open !== $it['group_label']) {
                if ($open !== null) echo "  </div>\n";
                echo '  <div class="navgroup"><div class="navgroup-label">' . e($it['group_label']) . "</div>\n";
                $open = $it['group_label'];
            }
            echo '    <a href="' . e($href) . '"' . ($active ? ' class="active"' : '') . '>' . e($it['label']) . "</a>\n";
        } else {
            if ($open !== null) { echo "  </div>\n"; $open = null; }
            $cls = trim($it['css_class'] . ($active ? ' active' : ''));
            echo '  <a class="' . e($cls) . '" href="' . e($href) . '">' . e($it['label']) . "</a>\n";
        }
    }
    if ($open !== null) echo "  </div>\n";
    echo "</nav>\n";
}

function render_foot(bool $footer = true): void { if ($footer) echo '<footer>Ellowyn Chronicles: Realms of Ruin</footer>'; ?>
</div><!-- /.page-content -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="js/site.js"></script>
</body>
</html>
<?php }
