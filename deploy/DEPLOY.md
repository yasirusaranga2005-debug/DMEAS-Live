# DMEAS – Oracle Cloud Always Free VPS (Docker) Deployment Guide

This `deploy/` folder runs the **entire DMEAS system** on one Linux VPS with free automatic HTTPS:

- **Caddy** – free Let's Encrypt HTTPS reverse proxy (ports 80 & 443)
- **Nginx + PHP 8.4-FPM** – Laravel 13 web app (with `gd`, `fileinfo`, `gmp`, `pdo_mysql`, `pcntl`, `opcache`)
- **MySQL 8.4** – persistent database (`dmeas_db`)
- **Laravel Reverb** – real-time WebSockets (proxied over HTTPS port 443 via `/app*` & `/apps*`)
- **Queue worker** – background jobs & Web Push delivery (`dmeas-live`)
- **Scheduler** – expires old alert locations and team tracking points every minute
- **OSRM Docker container** – shares `app`'s network namespace so [LocalRoadRouter.php](../web/app/Services/LocalRoadRouter.php) reaches `http://127.0.0.1:15000` with no code changes

> **Note about `trustProxies`:** Behind Caddy, Laravel needs to trust proxy headers (`X-Forwarded-Proto: https`) so redirects and signed email links use `https://`. In `web/bootstrap/app.php`, add `$middleware->trustProxies(at: '*');` inside `withMiddleware(...)` before deploying.

---

## 1. Create a free Oracle Cloud VPS
1. Create an **Oracle Cloud Always Free** account (card required for verification only).
2. Create an **Ubuntu 24.04** VM:
   - **Recommended:** **VM.Standard.A1.Flex** (ARM64, up to 4 OCPU / 24 GB RAM — free). Note: `osrm-backend` runs with `platform: linux/amd64` (QEMU emulation works, or use an x86 VPS if you prefer native speed for OSRM).
3. Open **Ingress Rules** in Oracle VCN Security List for TCP ports **80** and **443** (and UDP **443** for HTTP/3). Also open Oracle's built-in Ubuntu `iptables` rules on the VM:
   ```bash
   sudo iptables -I INPUT 6 -m state --state NEW -p tcp --dport 80 -j ACCEPT
   sudo iptables -I INPUT 6 -m state --state NEW -p tcp --dport 443 -j ACCEPT
   sudo iptables -I INPUT 6 -p udp --dport 443 -j ACCEPT
   sudo netfilter-persistent save
   ```
4. SSH into the server and install Docker + Compose plugin:
   ```bash
   curl -fsSL https://get.docker.com | sh
   sudo usermod -aG docker $USER
   newgrp docker
   ```

## 2. Clone the repo & configure `.env`
```bash
git clone https://github.com/yasirusaranga2005-debug/DMEAS-Live.git
cd DMEAS-Live/deploy
cp env.production.example .env
nano .env
```
Important values to set in `deploy/.env`:
- `APP_DOMAIN` & `APP_URL`: your domain, or a **free domain from your server IP** like `dmeas.<SERVER-IP-WITH-DASHES>.nip.io` (e.g. `dmeas.129-154-12-34.nip.io` — Caddy gives free HTTPS for this automatically!).
- `DB_PASSWORD`, `DB_ROOT_PASSWORD`: strong random passwords.
- `REVERB_APP_KEY`, `REVERB_APP_SECRET`: strong random strings.
- `REVERB_HOST`: same value as `APP_DOMAIN`.
- `MAIL_*`: your SMTP details.

## 3. Prepare OSRM road-routing data (once)
```bash
chmod +x prepare-osrm.sh deploy.sh
./prepare-osrm.sh
```
This downloads the Sri Lanka OSM extract and builds the `.osrm` files inside `deploy/osrm-data/`.

## 4. Deploy!
```bash
./deploy.sh
```

## 5. First-time setup (after first deploy)
`deploy.sh` automatically creates the Web Push VAPID keys as `www-data`. Create the administrator account (note: password must be at least **15 characters**):
```bash
docker compose exec -u www-data app php artisan dmeas:first-admin
```
Check status & logs:
```bash
docker compose ps
docker compose logs -f caddy app reverb queue osrm
```

## 6. Updating later
```bash
cd ~/DMEAS-Live
git pull
cd deploy
./deploy.sh
```

## Notes
- **Never commit `deploy/.env` or `deploy/osrm-data/`** to Git (we added them to note; add them to `.gitignore` if needed).
- When `deploy.sh` updates `app`, the `app_public` named volume holds `public/`. If you add new CSS/JS assets inside `web/public` in a later update, run `docker compose down -v` **NO** (that deletes MySQL data!). Instead, remove only `app_public` volume: `docker compose rm -sf nginx app && docker volume rm deploy_app_public && ./deploy.sh`.
