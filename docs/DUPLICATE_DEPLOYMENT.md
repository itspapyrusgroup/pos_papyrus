# Duplikasi Deployment ke Website Baru

Panduan ini untuk skenario:
- Project `pos_papyrus` diduplikasi menjadi **repo/website baru yang terpisah**.
- Deployment otomatis via GitHub Actions saat push ke **branch khusus**.
- Server target: shared hosting Hostinger (SSH + rsync), sama seperti deployment existing.

Referensi workflow existing:
- `.github/workflows/deploy-production.yml` (trigger manual, secrets prefix `PRD_`)
- `.github/workflows/deploy-staging.yml` (trigger push ke branch `staging`, secrets prefix `STG_`)

## 1. Placeholder

Isi semua placeholder di panduan ini dengan nilai website baru:

| Placeholder       | Arti                                | Contoh                          |
|-------------------|-------------------------------------|---------------------------------|
| `<NAMA_SITE>`     | Identitas site baru                 | `cabang2`, `tenantX`            |
| `<PREFIX>`        | Prefix secrets GitHub (HURUF BESAR) | `C2_`                           |
| `<DOMAIN_BARU>`   | Domain lengkap site baru            | `https://cabang2.domain.com`    |
| `<BRANCH_DEPLOY>` | Branch pemicu deploy                | `main`                          |
| `<DEPLOY_PATH>`   | Path absolut deploy di server       | `~/domains/cabang2.domain.com/app` |
| `<ENV_NAME>`      | Nama GitHub environment             | `production-cabang2`            |

## 2. Duplikasi Repo

1. Salin project ke folder baru (JANGAN ikutkan):
   - `.git/`
   - `.env*` asli (semua file env berisi kredensial)
   - `vendor/`, `node_modules/`
   - `storage/logs/*`, `storage/framework/cache/*`, `storage/framework/sessions/*`, `storage/framework/views/*`
   - `bootstrap/cache/*`
   - `public/storage` (symlink)
2. Inisialisasi repo baru:
   ```bash
   git init
   git add .
   git commit -m "Initial commit <NAMA_SITE>"
   git remote add origin <URL_REPO_BARU>
   git push -u origin <BRANCH_DEPLOY>
   ```
3. Pastikan `.gitignore` tetap menutup `.env` dan file runtime.

## 3. Buat Workflow Baru

Buat file `.github/workflows/deploy-<NAMA_SITE>.yml` dengan struktur sama persis seperti `deploy-staging.yml` (2 job: `test` → `deploy`), dengan perubahan:

```yaml
name: CI/CD <NAMA_SITE> (Hostinger)

on:
  push:
    branches: [<BRANCH_DEPLOY>]
  workflow_dispatch:

concurrency:
  group: deploy-<NAMA_SITE>
  cancel-in-progress: false
```

- `environment: <ENV_NAME>` di job `deploy`.
- GANTI SEMUA secret dari `STG_` → `<PREFIX>_`:
  - `<PREFIX>_SSH_HOST`
  - `<PREFIX>_SSH_PORT`
  - `<PREFIX>_SSH_USER`
  - `<PREFIX>_SSH_PRIVATE_KEY`
  - `<PREFIX>_SSH_HOST_KEY`
  - `<PREFIX>_DEPLOY_PATH`
  - `<PREFIX>_URL`

Perilaku penting yang WAJIB dipertahankan (JANGAN diubah):

- Job `deploy` melakukan `checkout` → `composer install --no-dev` → rsync langsung ke server. TIDAK memakai `actions/upload-artifact`/`download-artifact` (rawan kuota storage GitHub Actions untuk repo + `vendor/`).
- rsync `--delete` dengan exclude:
  ```text
  --exclude '/.env'
  --exclude '/.env.*'
  --exclude '/storage/app/'
  --exclude '/storage/framework/'
  --exclude '/storage/logs/'
  --exclude '/storage/*.key'
  --exclude '/bootstrap/cache/'
  --exclude '/public/storage'
  --exclude '/public/build/'
  --exclude '/public/hot'
  --exclude '/.git/'
  --exclude '/.github/'
  --exclude '/tests/'
  --exclude '/docs/'
  --exclude '/phpunit.xml'
  --exclude '/node_modules/'
  ```
- Pre-deploy backup `.env` + `storage` ke `~/backups/` (seperti versi production).
- Post-deploy: buat direktori storage, symlink `public/storage`, copy logo branding jika belum ada, `php artisan migrate --force`, `config:cache`, `view:cache`, (production juga `queue:restart`).
- **JANGAN pakai `php artisan route:cache`** — memicu bug 405 pada deploy subdirektori.
- Health check cek HTTP 200 untuk:
  - `login`
  - `assets/vendor/bootstrap-icons/bootstrap-icons.css`
  - `assets/ltr/assets/css/main.css`
  - `assets/vendor/sweetalert2/sweetalert2.all.min.js`
  - `storage/logo/logo-papyrus-bulat.png`
  (pakai `<PREFIX>_URL`)

## 4. Setup GitHub

1. Buat GitHub **Environment** `<ENV_NAME>` di repo baru.
2. Buat secrets berikut (scope environment):
   - `<PREFIX>_SSH_HOST` = IP/hosting server baru
   - `<PREFIX>_SSH_PORT` = port SSH (Hostinger biasanya `65002`)
   - `<PREFIX>_SSH_USER` = user SSH
   - `<PREFIX>_SSH_PRIVATE_KEY` = private key ed25519 (baris lengkap termasuk header/footer)
   - `<PREFIX>_SSH_HOST_KEY` = output `ssh-keyscan -p <PORT> <HOST>` (fallback jika keyscan gagal saat deploy)
   - `<PREFIX>_DEPLOY_PATH` = path absolut folder deploy di server
   - `<PREFIX>_URL` = `<DOMAIN_BARU>/` (dengan trailing slash)
3. Generate keypair:
   ```bash
   ssh-keygen -t ed25519 -C "deploy-<NAMA_SITE>"
   ```
   Lalu daftarkan public key di Hostinger → SSH Keys (authorized).
4. Catatan: jika mau deploy otomatis tanpa approval, environment `<ENV_NAME>` JANGAN diberi protection rule "required reviewers".

## 5. Setup Server (sekali saja, manual/SSH)

1. Buat subdomain/website baru di hPanel, arahkan document root.
2. Buat database MySQL + user baru.
3. Buat `.env` di `<DEPLOY_PATH>` berdasarkan `.env.cloud.example` (jika site ini jadi cloud center) atau `.env.example` — sesuaikan:
   - `APP_NAME`
   - `APP_URL=<DOMAIN_BARU>`
   - kredensial DB
   - SMTP
   - Jika site ini cabang yang sync ke cloud, ikuti `docs/SYNC_DEPLOYMENT.md`:
     - `APP_MODE=local_branch`
     - `SYNC_ROLE=sender`
     - `SYNC_CLOUD_PUSH_URL`
     - `SYNC_API_KEY` (harus sama dengan cloud)
4. Jalankan sekali:
   ```bash
   php artisan key:generate
   php artisan migrate --force
   ```
5. Pastikan PHP version 8.3 aktif di subdomain tersebut.

## 6. Verifikasi

1. Push commit kecil ke branch `<BRANCH_DEPLOY>` → workflow harus jalan otomatis.
2. Semua job hijau (`test`, `deploy`), log menampilkan:
   - `SSH_CONN_OK`
   - `BACKUP_OK`
   - `DEPLOY_OK`
   - `Health check OK`
3. Buka `<DOMAIN_BARU>/login` — halaman login tampil normal.
4. Jika site sync: jalankan `Tarik Master Dari Cloud` / `sync:bootstrap-pull` dan verifikasi data master masuk.

## 7. Acceptance Criteria

- [ ] Repo baru terpisah, history bersih, tanpa `.env` asli / secrets lama ter-commit.
- [ ] Workflow baru trigger otomatis saat push ke `<BRANCH_DEPLOY>` dan manual via `workflow_dispatch`.
- [ ] Semua secrets `<PREFIX>_*` terpasang dan tidak ada referensi `STG_`/`PRD_` tersisa di workflow baru.
- [ ] Deploy sukses end-to-end + health check lolos.
- [ ] `.env` di server TIDAK tertimpa oleh rsync (data storage juga aman).

## 8. Troubleshooting

### A. `SSH_CONN_OK` tidak muncul / Permission denied
- Penyebab: private key salah format, public key belum terdaftar, user/port salah.
- Solusi:
  - cek `<PREFIX>_SSH_PRIVATE_KEY` (harus lengkap dengan `-----BEGIN ... KEY-----`)
  - cek `<PREFIX>_SSH_PORT` (Hostinger biasanya `65002`)
  - tes manual: `ssh -p <PORT> <USER>@<HOST>`

### B. `Health check gagal` (404/500)
- Penyebab umum: document root salah, `.env` belum dibuat, PHP version bukan 8.3.
- Solusi:
  - cek `APP_URL` di `.env` server
  - cek `storage/logo/logo-papyrus-bulat.png` ada (post-deploy seharusnya membuat)
  - cek log `storage/logs/laravel.log`

### C. Error 405 setelah deploy
- Penyebab: `route:cache` dijalankan di deploy subdirektori.
- Solusi: hapus `route:cache` dari workflow (lihat catatan di bagian 3), lalu `php artisan route:clear` di server.

### D. Deploy error `Secret ... kosong / belum diisi`
- Penyebab: secrets `<PREFIX>_*` belum dibuat atau salah nama.
- Solusi: cek nama secrets persis seperti bagian 4, scope environment-nya benar.

### E. `.env` tertimpa / storage hilang setelah deploy
- Penyebab: exclude rsync tidak lengkap.
- Solusi: pastikan semua exclude di bagian 3 ada, terutama `/.env`, `/.env.*`, `/storage/app/`, `/storage/framework/`, `/storage/logs/`.
