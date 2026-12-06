# Ellowyn Chronicles — PHP + MySQL site (Hostinger deploy)

Stack: PHP 8 (PDO), MySQL/MariaDB, Bootstrap 5.3.3 + jQuery 3.7.1 (CDN). Same URLs as the old static
site (`heroes.html`, `items.html`, …) — `.htaccess` rewrites them to `page.php`.

## First-time setup (about 10 minutes)
1. **hPanel → Databases → MySQL Databases**: create a database + user; note the name, user, password.
2. **hPanel → phpMyAdmin → select the DB → Import**: import `database/schema.sql`, then `database/seed.sql`.
3. **File Manager** (or FTP): upload everything in this folder (except `database/ellowyn_test.sqlite`
   if present, and `dev-router.php`) into `public_html/`.
4. Copy `_ADMIN/_config/config.sample.php` to `_ADMIN/_config/config.php` (inside `public_html/`) and enter the DB host/name/user/password
   from hPanel (host is normally `localhost`). The PHP zip already ships a filled-in `_ADMIN/_config/config.php`.
5. Visit the site. If you see "Site temporarily unavailable", the DB credentials are wrong.

`.htaccess` blocks web access to `inc/`, `database/` and `_ADMIN/_config/`. Site images are served from `_ADMIN/images/`. Requires `mod_rewrite` (on by default).

## Updating content (the normal workflow)
Game text lives in the Python scripts (`item_cards.py`, `spell_cards.py`, …) so the PDFs and the
website never disagree. After any change run `python3 publish_site.py "message"`: it regenerates everything,
pushes to GitHub and the Deploy workflow copies it to Hostinger. The site then loads the new `seed.sql`
by itself (auto-sync), or use the **Update** tab in `admin.php` to load it by hand. Manual route:

    python3 gen_*_page.py        # (loop) — refreshes website/*.html, needed for prose pages
    python3 export_site_data.py  # rebuilds php_site/database/schema.sql + seed.sql

then upload and click Update (or re-import `seed.sql` in phpMyAdmin after `schema.sql`). New images/PDFs go in
`_ADMIN/images/`, `pdfs/`, `downloads/`.

## Local preview
    php -S 127.0.0.1:8080 dev-router.php      # uses the bundled SQLite copy; no MySQL needed

## What is database-driven
| Table | Drives |
|---|---|
| `cards` (189 rows, JSON payload) | heroes, monsters, items, spells, quests, encounters, ultimates, dark pacts, fate tokens, realm tiles, stories |
| `pages` | titles, headers, download buttons, home page, Blight Track, Merchant, Design Guide prose |
| `nav_items` | sidebar menu (reorder or add links by editing rows) |
| `downloads`, `miniatures` | Downloads and Miniatures pages |

Home-page counts are live `COUNT(*)` queries, so they can no longer go stale.
jQuery adds a live search box (and a type/tier filter) to every card page. `api.php?cat=items&q=shield&tag=Weapon`
returns the same data as JSON (read-only, prepared statements).

Note: content fields hold trusted, author-written HTML (entities such as `&mdash;`, `<b>`); there is
no public write path, so edit through the Python sources / phpMyAdmin only.

## Admin page (edit content without re-importing seed.sql)

Open `https://YOUR-SITE/admin.php`, log in, and edit cards or pages. Each save writes straight to the
MySQL tables the public site reads, so the change is live immediately.

- Cards: pick a type, click a card, edit any field (live character counts shown), Save. You can also Duplicate or Delete a card.
- Pages: edit titles, taglines and the page body HTML.
- History: every save/duplicate/delete is recorded; "Restore" puts an older version back.
- Account: change the user name and password (stored hashed in the database, overriding the config).
- Export JSON: downloads cards as a backup / to carry edits back into the game scripts.
- The first login comes from `'admin' => ['user' => ..., 'pass_hash' => ...]` in `_ADMIN/_config/config.php`.
  Make a new hash with: `php -r "echo password_hash('YOUR-PASSWORD', PASSWORD_DEFAULT);"`
- The admin creates three small tables (`admin_auth`, `card_history`, `page_history`) the first time it runs.
- Important: importing `database/seed.sql` again resets the cards and pages to the generated version and overwrites admin edits.
  Edits made in the admin do NOT change the PDFs or the Python source files.

## Updating content from the generated SQL (no phpMyAdmin)

1. Upload the new site files (including `database/seed.sql`) to Hostinger, replacing the old ones.
2. Open `admin.php` — a blue banner appears when a new `seed.sql` is waiting. Click **Review & update** (or the **Update** tab), then **Update site content from seed.sql**.
3. The page saves a backup of the current cards and pages, then replaces them with the new content in a single step (all or nothing). **Restore** on the same page puts any backup back.

Tick "Also rebuild the tables from schema.sql" only if a new version changes the table columns. Admin login, history and backups are never touched by an update.
