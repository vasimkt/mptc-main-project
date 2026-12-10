# Installation & Web Server Configuration Guide

Model Polytechnic College, Vadakara — Website + College Management System

This guide explains how to run the project on a college PC or any web server
(Windows / Linux / macOS), how to connect the MySQL database, and how to solve
the usual problems.

---

## 1. What you need

| Component | Minimum | Recommended / tested |
|-----------|---------|----------------------|
| PHP | **8.0** (the code uses `match` and `str_contains`) | 8.2–8.5 (tested on 8.5) |
| PHP extensions | `pdo_mysql`, `fileinfo`, `json`, `session` | + `mbstring`, `openssl` |
| MySQL | MySQL 5.7.8+ or MariaDB 10.2+ (the schema uses a `JSON` column) | MySQL 8.x / MariaDB 10.4+ (tested on MySQL 8.4) |
| Apache | 2.4 with `mod_rewrite` | XAMPP Apache |
| Node.js | only for rebuilding the main page: 18+ (20 LTS recommended) | 22 (tested) |
| Browser | Any modern browser | Chrome / Edge / Firefox |

> The website itself does **not** need Node.js. The main page (`index.html`) is
> already built. Node is only needed if you edit `frontend/src`.

The system works **even when MySQL is down** (it falls back to the protected
JSON data files in `data/`), but database features, reports and exports need
MySQL. On a college PC you normally want MySQL running.

---

## 2. Quick start on Windows (XAMPP)

1. **Install XAMPP** and open the XAMPP Control Panel. Start **Apache** and
   **MySQL** (both must turn green).
2. **Copy the project** into the web root, for example:
   `C:\xampp\htdocs\mptc-project`
3. **Database login (only if your MySQL root has a password):**
   - copy `admin\includes\config.example.php` to `admin\includes\config.php`
   - edit it and set `DB_USER`, `DB_PASS` (and `DB_HOST` / `DB_PORT` if needed)
   - if you skip this step the app uses `root` with an empty password, which
     is the XAMPP default.
4. Open a browser:
   `http://localhost/mptc-project/index.html`
   The first request automatically creates the database `mptc_vadakara`,
   every table from `database/schema.sql`, and imports the starter data.

That's it. Admin panel: `http://localhost/mptc-project/admin/login.php`.

### Quick test without Apache (PHP built-in server)

You can also run the project with only PHP (no Apache needed):

```bash
cd mptc-project
php -S 127.0.0.1:8000
```

Then open `http://127.0.0.1:8000/index.html`.

Notes:
- PHP 8.0+ with `pdo_mysql` is still required for database features.
- The built-in server ignores `.htaccess`, so **pretty deep links** like
  `/portals` or `/department/ct` return 404 - open `index.html` and navigate
  inside the page instead. Normal PHP pages (`admin/login.php`, portals) work.
- `data/*.json.php` files are still protected (they return 403 through their
  own PHP guard), but `uploads/.htaccess` is not applied - only use this server
  for local testing, not on the college network.
- For a production/college deployment use Apache (or Nginx) as described above.

---

## 3. Quick start on Linux (Apache + MySQL)

```bash
# 1. Packages (Debian/Ubuntu example)
sudo apt install apache2 mysql-server php php-mysql php-mbstring unzip

# 2. Copy the project
sudo cp -r mptc-main-project /var/www/html/mptc-project

# 3. Web server user must be able to write data/ and uploads/
cd /var/www/html/mptc-project
sudo chown -R www-data:www-data data uploads
sudo find data uploads -type d -exec chmod 755 {} \;
sudo find data uploads -type f -exec chmod 644 {} \;

# 4. Allow .htaccess overrides (needed for pretty SPA routes and data/ protection)
sudo sed -i 's/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf
sudo a2enmod rewrite
sudo systemctl restart apache2
```

Then open `http://localhost/mptc-project/index.html`.

If your MySQL root uses socket authentication (common on Linux), either:
- create a dedicated MySQL user (recommended):

```sql
CREATE USER 'mptc'@'localhost' IDENTIFIED BY 'StrongPasswordHere';
GRANT ALL PRIVILEGES ON mptc_vadakara.* TO 'mptc'@'localhost';
-- only needed for the very first auto-create:
GRANT CREATE ON *.* TO 'mptc'@'localhost';
FLUSH PRIVILEGES;
```

  and put those credentials in `admin/includes/config.php`, or
- set `DB_SOCKET` in `config.php` to your socket file
  (`/run/mysqld/mysqld.sock` on Ubuntu/Debian, `/var/lib/mysql/mysql.sock`
  on Fedora/RHEL). The connector uses the socket when it is configured and
  the file exists.

---

## 4. Database configuration explained

The connector is `admin/includes/db.php`. It resolves credentials in this order:

1. `admin/includes/config.php` (if present) — **per-PC file, not in git**
2. Environment variables: `MPTC_DB_HOST`, `MPTC_DB_PORT`, `MPTC_DB_NAME`,
   `MPTC_DB_USER`, `MPTC_DB_PASS`, `MPTC_DB_CHARSET`, `MPTC_DB_SOCKET`
   (also accepts `DB_HOST`, `DB_NAME`, ... )
3. Built-in defaults: `127.0.0.1:3306`, database `mptc_vadakara`,
   user `root`, empty password.

Defaults are:

```
Host     127.0.0.1        (use "localhost" only via DB_SOCKET if MySQL has no TCP)
Port     3306
Database mptc_vadakara
Charset  utf8mb4
User     root
Pass     (empty)
Socket   (empty on Windows; optional on Linux)
```

### What happens on first run
- If the database does not exist, the app creates it (when the MySQL user
  has the `CREATE` privilege).
- It then applies `database/schema.sql` (all statements are
  `CREATE TABLE IF NOT EXISTS`).
- Missing columns on an old database are added automatically.
- A `schema_meta` table stores the schema version so upgrades happen once.
- Existing data is never dropped.

### Manual import (optional)
If you prefer phpMyAdmin/Workbench:

1. Create/select the database (e.g. `mptc_vadakara`).
2. Import `database/schema.sql` **while that database is selected**
   (the file intentionally has no `CREATE DATABASE` / `USE`).
3. Open the site once so starter data is synced from `data/`.

`database/seed_faculty.sql`, `seed_ct_s5.sql` and
`seed_dept_test_students.sql` are optional demo/test data. Import them only
if you want sample rows.

---

## 5. Folder permissions

The PHP process must be able to **write** to:

- `data/` — all application data (JSON-over-PHP files)
- `uploads/` — student/teacher photos

On Windows/XAMPP this is normally already the case.
On Linux:

```bash
sudo chown -R www-data:www-data data uploads
```

Symptoms when this is wrong: pages load, but nothing you add/edit/save is kept
(the app now writes an error to the PHP/Apache log instead of failing
silently). Check `data/` ownership first.

---

## 6. Web server details

- The project is **portable**: it works in any folder name and any sub-path,
  because links and the built main page use relative paths.
- `.htaccess` (root) needs `mod_rewrite` and `AllowOverride All`. It makes
  direct links like `.../portals` or `.../department/ct` load the main page.
  Opening `index.html` directly always works even without it.
- `data/.htaccess` blocks direct web access to the data files. Even if
  `.htaccess` is ignored (e.g. PHP built-in server), every data file starts
  with a PHP guard that returns **403 Forbidden**.
- `uploads/.htaccess` disables script execution inside uploads.

### Virtual host example (Linux)

```apache
<VirtualHost *:80>
    ServerName mptc.local
    DocumentRoot /var/www/html/mptc-project
    <Directory /var/www/html/mptc-project>
        AllowOverride All
        Require all granted
    </Directory>
    ErrorLog  ${APACHE_LOG_DIR}/mptc-error.log
    CustomLog ${APACHE_LOG_DIR}/mptc-access.log combined
</VirtualHost>
```

---

## 7. First login and account safety

- Admin portal: `/admin/login.php`
  The starter admin account is `admin`; its initial password is listed in
  `README.txt` section 7. **Change it immediately** — the panel now forces
  the Security tab until the starter password is replaced.
- Student / Faculty / Parent portals: IDs and passwords are issued by the
  college office. Students, teachers and parents can change their own
  password from their Profile / Account page.

**Before going live**, change every starter password and, if the project was
shared publicly, reset all of them.

---

## 8. Updating an existing installation

1. **Back up `data/` first** (it is the source of truth), plus the database:

   ```bash
   mysqldump -u root -p mptc_vadakara > backup_mptc_vadakara.sql
   tar czf backup_data.tar.gz data/ uploads/
   ```

2. Replace the project files but **keep** `data/`, `uploads/` and
   `admin/includes/config.php`.
3. Open any page once. The app detects the new schema version and adds missing
   tables/columns automatically.
4. Admin → Security & Audit shows the database connection and row counts, and
   has a **"Sync All Website Data → MySQL Now"** button.

For very old databases you can also import
`database/migrations_timetable_exam.sql` manually after selecting the
database (it is now compatible with both MySQL 8 and MariaDB).

---

## 9. Rebuilding the main page (frontend) - optional

Only needed after editing `frontend/src/**`:

```bash
cd frontend
npm ci          # first time (uses package-lock.json)
npm run build   # writes ../index.html and ../assets/spa/*
```

The build output goes to the project root. Old hashed files accumulate in
`assets/spa/` (they are harmless); you may delete files that `index.html` no
longer references.

Dev server (optional): `npm run dev`. The API proxy target defaults to
`http://127.0.0.1/mptc-project`; override it with
`VITE_API_TARGET=http://localhost/your-folder-name`.

---

## 10. Troubleshooting

| Symptom | Cause | Fix |
|---------|-------|-----|
| `SQLSTATE[HY000] [1045] Access denied for user 'root'@'localhost'` | Wrong DB user/password | Create `admin/includes/config.php` with the correct credentials |
| `SQLSTATE[HY000] [2002] Connection refused` | MySQL not running, wrong host/port, or socket-only server | Start MySQL; check `DB_HOST`/`DB_PORT`; on Linux set `DB_SOCKET` |
| `could not find driver` | `pdo_mysql` not enabled | Enable `extension=pdo_mysql` in `php.ini`, restart Apache |
| `Unknown database` (1049) | Database missing | It is auto-created on first request if the user has `CREATE`; otherwise create it in phpMyAdmin |
| Tables exist in phpMyAdmin but the app says "Unavailable" | Wrong `DB_NAME` or user has no access | Check `config.php`; the Admin → Security tab shows the exact error |
| Saved changes disappear | `data/` not writable | Fix permissions (section 5) |
| Photos won't upload | `uploads/` not writable or > 2 MB / not JPG-PNG-WEBP | Fix permissions, resize image |
| Direct links like `/portals` give 404 | `mod_rewrite` off or `AllowOverride None` | Enable rewrite, set `AllowOverride All` |
| HTTP 500 on every page after copying `.htaccess` files | Apache does not allow some `.htaccess` directives | Set `AllowOverride All` (or `FileInfo Options`) |
| Login page shows "Security token mismatch" | Cookies blocked or session folder not writable | Allow cookies; check `session.save_path` |
| Old design/JS still visible | Browser cache | Ctrl+F5 (hard refresh) |
| Admin locked out after 5 wrong passwords | 15-minute lockout | Wait 15 minutes, or another admin clears it in Security & Audit |
| Timetable/exam pages show no MySQL rows | Old database without the newer columns | Open the site once (auto-upgrade) or import the migration; confirm `schema_meta.schema_version` = 2 |

Logs to check: XAMPP `apache/logs/error.log` (Windows) or
`/var/log/apache2/error.log` (Linux). Database messages are written there with
the prefix `[MPTC DB]`, storage problems with `[MPTC Store]`.

---

## 11. Backup & restore

`data/` is the source of truth; MySQL is a synced mirror.

```bash
# backup
tar czf mptc_backup_$(date +%F).tar.gz data/ uploads/ admin/includes/config.php
mysqldump -u root -p mptc_vadakara > mptc_db_$(date +%F).sql

# restore
tar xzf mptc_backup_YYYY-MM-DD.tar.gz
mysql -u root -p mptc_vadakara < mptc_db_YYYY-MM-DD.sql
```

Back up `data/` regularly (cron job or Task Scheduler). Never edit the MySQL
mirror directly for records the app also stores in `data/` — the next sync will
overwrite them.

---

## 12. Security checklist before going live

- [ ] Change the starter admin password (enforced) and every default portal password.
- [ ] Delete/ignore starter demo/seed data you do not need.
- [ ] Serve over HTTPS (set a real certificate; cookies become `Secure` automatically).
- [ ] Keep `admin/includes/config.php` out of git (it already is).
- [ ] Do not commit `data/` with real student records/password hashes to a public repository.
- [ ] Protect phpMyAdmin / MySQL with a strong password and do not expose port 3306.
- [ ] Take a backup of `data/` before every upgrade.
