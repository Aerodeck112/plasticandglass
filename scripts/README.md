# scripts/

Helper scripts for deployment. Nothing here is executed by the application at runtime.

| File | Purpose |
|---|---|
| `prepare-public-html.php` | Installation layout **B**: copies the contents of `public/` into the hosting account's `public_html` (or another document root) and writes `app-path.php` there, so the application itself stays outside the web root. Run from the cPanel *Terminal* if available (`php scripts/prepare-public-html.php /home/USER/public_html`) or follow the manual steps in `docs/INSTALLATION_CPANEL.md`. |

The scripts are plain PHP (no shell access is required by the application itself).
