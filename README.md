# Al Sudais Ready-Mix — website

موقع شركة عبدالله عبدالعزيز السديس المحدودة (surmx.co).

- `site/` — the website files (`index.html` is the home page).
- Every push to `main` that changes `site/` is uploaded to the hosting automatically by GitHub Actions (`.github/workflows/deploy.yml`).

## Repository secrets (Settings → Secrets and variables → Actions)

| Name | Value |
|---|---|
| `FTP_SERVER` | `ftp.surmx.co` (or the cPanel server host name) |
| `FTP_USERNAME` | the full FTP user, e.g. `user@surmx.co` |
| `FTP_PASSWORD` | the FTP account password |
| `FTP_SERVER_DIR` | optional — folder on the server, relative to the FTP account's home. Leave unset if the FTP account opens straight into `public_html`. Example: `./public_html/` when using the main cPanel user. |

To redeploy without changes: Actions → *Deploy to GoDaddy (FTP)* → **Run workflow**.
