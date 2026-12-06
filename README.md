# Ellowyn Chronicles: Realms of Ruin — website

The PHP/MySQL site for ashencourt.com. **Everything on `main` goes live automatically**: a push runs the Deploy workflow, which copies the files to Hostinger over SSH, and the site then loads any changed `database/seed.sql` into its database by itself.

Nothing in here is edited by hand. The site, PDFs and `seed.sql` are generated from the game's source scripts and pushed with `publish_site.py`.

## One-time setup

1. **Secrets.** Repo Settings > Secrets and variables > Actions > New repository secret:
   `SSH_HOST`, `SSH_PORT`, `SSH_USER`, `SSH_KEY` (the same values as the evcon.pro repo), `SSH_PATH` (this site's `public_html`, e.g. `/home/USER/domains/ashencourt.com/public_html`) and, optionally, `SITE_URL` (`https://ashencourt.com`).
2. **Config on the server.** `_ADMIN/_config/config.php` lives only on the server and is never deployed or committed. Copy `_ADMIN/_config/config.sample.php` there and fill in the database and admin login (see the comments in the file).
3. **Database tables.** Import `database/schema.sql` once in phpMyAdmin. After that, content loads by itself.
4. Push to `main` (or run the workflow by hand: Actions > Deploy > Run workflow).

## What happens on every push

- Changed files are copied (`rsync --checksum`: only differences travel). Files are only added or updated, never deleted on the server.
- If `database/seed.sql` changed, the first page view afterwards replaces the cards and pages with the new content. A backup of the old content is saved first, the replace is one all-or-nothing step, and a bad file leaves the site on its old content. Turn it off with `'auto_sync' => false` in the config.
- Edits made in `admin.php` are overwritten by the next content change, but every load saves a backup you can restore from the admin's Update tab.
