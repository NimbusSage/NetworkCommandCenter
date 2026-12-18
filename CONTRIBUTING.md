# Contributing

Thanks for considering a contribution to [Network Command Center (NCC)](https://github.com/NimbusSage/NetworkCommandCenter). This guide covers the setup, tests, and pull request process so your first contribution can pass CI and review without surprises. NCC is licensed under Apache-2.0, and contributions are made under that license.

## Setup
Fork and clone the repository:

```bash
git clone https://github.com/NimbusSage/NetworkCommandCenter
cd NetworkCommandCenter
```

NCC requires PHP 8.1 or newer with the sqlite3, mbstring, openssl, curl and zip extensions.

Install PHP dependencies with Composer. The lockfile is committed, so you get the same versions CI tests against:

```bash
composer install
```

The collaborative editor and the collab service each have their own Node packages. Install both:

```bash
npm ci --prefix editor
npm ci --prefix collab
```

If your change touches anything in `editor/src/main.js`, rebuild the browser bundle and commit the result. CI rebuilds the bundle from source and fails if the committed file differs from a fresh build:

```bash
npm run build --prefix editor
```

The built file is `public/js/script-editor.bundle.js`. Include it in your commit.

A few paths are gitignored and must never be committed: `config/app.php` (contains real secrets), the `database/` directory, and `backups/`. If you see them in a diff, something is wrong.

Test your changes against your own disposable lab instance or a local copy. Never test against a production system or a system you do not own.

## Testing
Run the test suite with:

```bash
php tests/run.php
```

This is a plain PHP runner with no framework dependency.

CI runs the PHP tests on PHP 8.1, 8.2 and 8.3, checks `collab/server.js` with Node, rebuilds the editor bundle and fails if the committed bundle differs from a fresh build. Run the tests locally before pushing so you can catch failures early.

If your change touches shell scripts (`install.sh`, `update.sh`, or anything in `deploy/n8n/`), check them with shellcheck and keep them free of new errors.

## Pull requests
Open pull requests against the `main` branch.

Use conventional commit messages for your commits:

```
fix(api): handle missing CSRF token on logout
feat(ui): add per-host notes column to Command Pusher
```

The first line of your pull request description should say what the change does and why. A reviewer reading just that line should understand the purpose.

Before you open the PR, confirm:

- `php tests/run.php` passes.
- If you changed `editor/src/main.js`, the rebuilt bundle is committed.
- You have not committed `config/app.php`, database files, or backups.
- Shell script changes pass shellcheck.

CI will run the full matrix described above. If it fails on a PHP version you do not have locally, the logs will show which assertion or syntax check broke.

## Security note
If you find a security vulnerability, do not open a public issue or pull request. Report it privately through GitHub Security Advisories as described in SECURITY.md. This gives us time to investigate and ship a fix before the details are public.

