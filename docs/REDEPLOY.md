# Poster Printer - Redeploy Guide (Docker + real DB)

This covers standing the app up on a fresh host with Docker and a real MariaDB,
plus the things that bite on every migration. Read the **Critical** section
before you take orders on the new server.

---

## 1. Quick start

```bash
cp .env.example .env         # edit secrets (DB password, LDAP, admin email, CFOP key)
docker compose up -d --build
# app on http://localhost:8080  (put TLS in front of it - see §7)
```

What the stack does:

- **app** - PHP 8.3 + Apache. Serves `html/`; `conf/ libs/ vendor/ templates/
  posters/ log/` sit one level above the web root, the way the bootstrap
  expects. On first boot the entrypoint writes `conf/settings.inc.php` from the
  `PP_*` environment (no secrets in the image). Mount your own
  `conf/settings.inc.php` to override.
- **db** - MariaDB 11.4. On an **empty** data volume it loads `sql/` in order
  (`01-posterprinter.sql`, then `02-update-2.0.sql`).
- Named volumes persist uploads (`posters`), the log (`logs`), and the database
  (`dbdata`).

---

## 2. Critical: verify the hardcoded IDs in `libs/rules.class.inc.php`

`sql/posterprinter.sql` creates **empty** tables - it seeds no paper types or
finish options. You add those through the admin UI (Service Options), and the
database assigns their IDs by auto-increment. **They will not match the IDs from
the old server.**

`libs/rules.class.inc.php` still identifies "which papers reject lamination",
"which finish rows are laminate", and "which finish row is None" by **hardcoded
ID**, with the IDs from the old box:

```php
const NO_LAMINATE_PAPER_IDS = [1, 7, 17, 18];
const LAMINATE_FINISH_IDS   = [2, 3, 4, 6, 7, 9, 10, 11, 12, 14, 15, 16, 17, 18, 19, 22];
const NO_FINISH_IDS         = [1, 8];
```

After seeding paper types and finish options on the new server, check the real
IDs and update that file:

```sql
SELECT paperTypes_id,  paperTypes_name  FROM paperTypes;
SELECT finishOptions_id, finishOptions_name FROM finishOptions;
```

```bash
docker compose exec db mariadb -u root -p posterprinter \
  -e "SELECT paperTypes_id,paperTypes_name FROM paperTypes; \
      SELECT finishOptions_id,finishOptions_name FROM finishOptions;"
```

Then set:
- `NO_FINISH_IDS` -> the id(s) of the **None** finish row(s). This is what every
  user order defaults to now that the finish selector is hidden - if it is
  wrong, orders get the wrong finish or fail validation.
- `NO_LAMINATE_PAPER_IDS` -> canvas / fine-art paper ids (laminate doesn't bond).
- `LAMINATE_FINISH_IDS` -> any laminate finish rows (dormant while the finish UI
  is hidden, but needed when it returns).

> This whole class is temporary. The lasting fix is to store available finish
> options per paper type in the database and drop the ID lists.

---

## 3. Migrating existing data

If you are carrying data over from the current server rather than starting clean:

```bash
# On the OLD host:
mysqldump -u root -p posterprinter > dump.sql

# On the NEW host - load into the db container BEFORE the app serves traffic:
docker compose up -d db
docker compose exec -T db mariadb -u root -p posterprinter < dump.sql
```

Loading a dump means the `sql/` init scripts are skipped (data dir isn't empty).
If the dump predates the 2.0 schema, apply the delta:

```bash
docker compose exec -T db mariadb -u root -p posterprinter < sql/update-2.0.sql
```

Copy the uploaded posters too - they are **not** in the database:

```bash
docker compose cp old-posters/. app:/var/www/posterprinter/posters/
docker compose exec app chown -R www-data:www-data /var/www/posterprinter/posters
```

---

## 4. Persistent data & backups

| Data | Lives in | Back up |
|------|----------|---------|
| Database | `dbdata` volume | `docker compose exec db mariadb-dump -u root -p posterprinter` |
| Uploaded posters | `posters` volume | archive `/var/www/posterprinter/posters` |
| App log | `logs` volume | archive `/var/www/posterprinter/log` |

Posters are **not** in the database - back up both, or a DB restore leaves
orders pointing at missing files.

---

## 5. Image tooling (already handled in the Dockerfile)

Poster previews depend on external tools; the image installs and configures them:

- **Imagick + Ghostscript** for PDF/TIFF/JPG. Debian disables ImageMagick's PDF
  coder by default; the Dockerfile re-enables PDF/PS/LABEL in `policy.xml`.
- **LibreOffice** (headless) for PPT/PPTX, per `VALID_FILETYPES`. If you drop
  `ppt,pptx` from `PP_VALID_FILETYPES`, you can remove LibreOffice from the
  Dockerfile to slim the image substantially.

---

## 6. Dependencies / build notes

- `vendor/` and `html/vendor/` are gitignored; the build runs `composer install`
  and copies the front-end assets into `html/vendor/` (composer's asset copy is
  in `post-update-cmd`, which does **not** fire on `install`, so the Dockerfile
  does it explicitly).
- `igbillinois/igbillinois-php` is pulled from GitHub (VCS repo in
  `composer.json`). The build host needs network access to GitHub; if you hit
  API rate limits, pass a token via `COMPOSER_AUTH`.
- **Commit a `composer.lock`.** There isn't one in the repo, so builds resolve
  dependencies fresh and aren't reproducible. `composer update` once, commit the
  lock, and rebuilds become deterministic.

---

## 7. Security / hardening checklist

- [ ] **TLS**: terminate HTTPS at a reverse proxy (nginx / Traefik / load
      balancer) in front of the app. Session cookies are already
      `Secure + HttpOnly + SameSite=Lax`, so cookies **require** HTTPS to be
      sent - the app is not usable over plain HTTP in a browser.
- [ ] `conf/settings.inc.php` is generated from env and is gitignored +
      dockerignored. Keep real secrets in `.env` (also gitignored), never in the
      image.
- [ ] Uploads (`posters/`) sit outside the web root and are served only via
      `download.php` / `image.php` (admin session or per-order key). Don't move
      them under `html/`.
- [ ] Uploads are validated by extension whitelist; the temp upload gets a
      random name, and the saved file lands at `posters/<order_id>/<order_id>.<ext>`
      outside the web root (reachable only through `download.php` / `image.php`).
      Consider adding a MIME/content check (finfo) as defense in depth.
- [ ] Change `MYSQL_ROOT_PASSWORD` and the app DB password from the examples.
- [ ] Don't publish the `db` port to the host unless you need it; the app
      reaches it over the compose network.

---

## 8. Bare-metal / current Rocky host notes (non-Docker)

If you stay on the current php-fpm + Apache + SELinux host instead of Docker:

- Give Apache/php-fpm read-write SELinux context on the writable dirs:
  ```bash
  sudo semanage fcontext -a -t httpd_sys_rw_content_t "/var/www/posterprinter/(posters|log)(/.*)?"
  sudo restorecon -Rv /var/www/posterprinter/posters /var/www/posterprinter/log
  ```
- Ensure `php-fpm` has `pdo_mysql`, `ldap`, and `imagick`, and that
  ImageMagick's `policy.xml` allows PDF (same change the Dockerfile makes).
- `posters/` and `log/` owned by the php-fpm user; `conf/settings.inc.php`
  readable by it and not world-readable.

---

## 9. Post-deploy smoke test

1. `docker compose ps` - both services healthy.
2. Browse the order page - paper types load, dimensions detect from an uploaded
   PDF (confirms Imagick + Ghostscript), a PPTX preview renders (confirms
   LibreOffice).
3. Submit a test order end to end; confirm the confirmation email sends.
4. Admin: sign in (confirms LDAP), open an order, download the file (confirms
   `posters/` perms), check Statistics / Order Trends render.
5. Confirm the **None** finish is applied to the test order (ties back to §2).
