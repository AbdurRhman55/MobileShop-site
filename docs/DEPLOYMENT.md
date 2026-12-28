# Deployment (GitHub Actions → Hostinger)

Push to `main` → GitHub Actions builds, verifies and deploys to **https://www.lalamobiles.pk** automatically. No manual File Manager uploads.

## How it works

`.github/workflows/deploy.yml` runs on every push to `main` (and manually via **Actions → Deploy to Hostinger → Run workflow**):

1. **PHP lint** — every PHP file under `app/`, `config/`, `database/`, `bin/` and `routes.php`.
2. **Tailwind build** — `npm ci` + `npm run build:css` (builds `public/assets/css/app.css`).
3. **Bundle** — `scripts/prepare-deploy.mjs` assembles `deploy-dist/`:
   - `app/`, `bin/`, `database/`, `routes.php`, `config/config.php`, `config/.env.example` → `public_html/`
   - `public/assets`, `public/img` → `public_html/assets`, `public_html/img`
   - `public/index.php` → `public_html/index.php` (bootstrap path adapted for merged root)
   - `public/.htaccess` → `public_html/.htaccess`
   - **Excluded:** `config/.env`, `storage/`, `public/uploads/` (uploads/payments), `node_modules`, `.git`, tests/docs not needed at runtime.
4. **Deploy** — `rsync` over SSH (additive, **no `--delete`**). Existing live-only files are never deleted: `.env`, `storage/*`, `uploads/payments/*`, server-managed `img/products/*.webp`, etc.
5. **Health check** — checks `/`, `/page/contact`, `/page/about`, `/repair/screen-replacement` return HTTP 200, contain "Lala Mobiles" and no staging-domain reference.

`ci.yml` runs the same lint/build/bundle checks on pull requests without deploying.

## One-time setup (GitHub Secrets)

Repo → **Settings → Secrets and variables → Actions → New repository secret**:

| Secret | Value (from Hostinger hPanel → SSH Access) |
|---|---|
| `HOSTINGER_SSH_HOST` | SSH host, e.g. `srv1154.hstgr.io` |
| `HOSTINGER_SSH_PORT` | SSH port, e.g. `65002` |
| `HOSTINGER_SSH_USER` | SSH username, e.g. `u456903053` |
| `HOSTINGER_SSH_PRIVATE_KEY` | Private key whose public key is added in hPanel → SSH Access → Add SSH key (recommended) |
| `HOSTINGER_SSH_PASSWORD` | Alternative to private key if using password auth (delete/ignore if using key) |
| `HOSTINGER_REMOTE_PATH` | Website root, e.g. `/home/u456903053/domains/lalamobiles.pk/public_html` |

Generate a deploy key locally (keep the private key out of the repo):

```bash
ssh-keygen -t ed25519 -C "github-actions-lalamobiles" -f lalamobiles_deploy -N ""
```

- Paste `lalamobiles_deploy.pub` into hPanel → websites → Manage → Advanced → SSH Access → Add SSH key.
- Paste the full contents of `lalamobiles_deploy` (including BEGIN/END lines) into `HOSTINGER_SSH_PRIVATE_KEY`.

After the secrets are saved, run the workflow once from the **Actions** tab (or push any commit to `main`).

## Every-day workflow

```bash
git add <changed files>
git commit -m "your message"
git push origin main
```

- Actions tab shows the deploy run (~1–2 minutes).
- Do **not** commit `config/.env`, `storage/backups/*`, `storage/logs/*` or payment proofs — they are ignored and excluded from the bundle.
- Database migrations are **not** run automatically. Run them manually over SSH when a release needs one:
  `php /home/u456903053/domains/lalamobiles.pk/public_html/bin/migrate.php`
- Rollback: `git revert <commit>` and push; the same pipeline re-deploys the previous state.
