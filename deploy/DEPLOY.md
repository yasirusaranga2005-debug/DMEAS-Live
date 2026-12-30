# DMEAS – Cloud Hosting Guide (Database + OSRM Road Routing + All Services)

This `deploy/` folder lets you host the **full DMEAS system** — including **your local MySQL database & uploaded evidence media** and the **OSRM Docker real-time road-routing engine (`127.0.0.1:15000`)** — in two free ways:

1. **Option A (Recommended – No Credit Card, No Oracle Cloud Errors): GitHub Codespaces**
2. **Option B (24/7 Ubuntu VPS): Azure for Students / Any Linux VPS**

---

## Step 0 — Export Your Local Database & Uploaded Media (on Windows PC)

Run this on your Windows PC whenever you want to bundle your local `dmeas_db` MySQL data + profile photos + incident evidence photos/videos into `deploy/local-data-bundle.tar.gz` (**gitignored**, so private passwords/accounts are never pushed to GitHub):

```powershell
powershell -ExecutionPolicy Bypass -File .\deploy\export-local-data.ps1
```

---

## Option A — Host Free on GitHub Codespaces (5 Minutes, No Card Needed)

Every GitHub account includes **60 hours/month free** on a 2-core / 8 GB RAM Ubuntu VM with Docker and public **HTTPS** URLs (`https://...-8080.app.github.dev`).

1. Open https://github.com/yasirusaranga2005-debug/DMEAS-Live in your browser.
2. Click the green **`<> Code`** button → **`Codespaces`** tab → **`Create codespace on main`**.
3. Once VS Code opens in your browser:
   - In the left file explorer, open the `deploy` folder.
   - Drag and drop **`local-data-bundle.tar.gz`** from your Windows PC (`F:\ASE bk\Disaster-Management-Emergency-Alert-System\deploy\local-data-bundle.tar.gz`) into the `deploy/` folder in Codespaces.
4. In the Codespaces terminal at the bottom, run **one command**:
   ```bash
   chmod +x deploy/*.sh && ./deploy/codespace-start.sh
   ```
   What this single script does automatically:
   - Downloads the Sri Lanka OSM road map and builds the **OSRM Docker routing graph** (`prepare-osrm.sh`)
   - Builds and starts **MySQL 8.4**, **PHP 8.4-FPM (`app`)**, **OSRM road router (`127.0.0.1:15000`)**, **Nginx (`:8080`)**, **Laravel Reverb**, **Queue worker (`dmeas-live`)**, and **Scheduler**
   - Imports your `local-data-bundle.tar.gz` (all local users, incidents, verifications, resources, teams, and evidence media!)
   - Generates `APP_KEY` and Web Push VAPID keys (`www-data`)
5. Make the HTTPS link public so anyone (lecturer / team members / mobile phone) can open it:
   - Click the **`PORTS`** tab next to `TERMINAL` at the bottom of Codespaces.
   - Right-click port **`8080`** → **`Port Visibility`** → **`Public`**.
   - Copy the **`Forwarded Address`** (`https://<codespace-name>-8080.app.github.dev`) and share it!

*(If you ever upload a newer `local-data-bundle.tar.gz` later, just run `./deploy/import-data.sh`.)*

---

## Option B — Host 24/7 on an Ubuntu 24.04 VPS (Azure for Students / Any Linux VPS)

If you use **Microsoft Azure for Students** (https://azure.microsoft.com/en-us/free/students — \$100 credit, **no credit card**, verified with student email) or another Ubuntu 24.04 VM (4+ GB RAM, ports **80** and **443** open):

### 1. Install Docker on the VM
```bash
curl -fsSL https://get.docker.com | sh
sudo usermod -aG docker $USER
newgrp docker
```
*(If using Oracle Cloud Ubuntu, also allow 80/443 in `iptables`: `sudo iptables -I INPUT 6 -m state --state NEW -p tcp --dport 80 -j ACCEPT && sudo iptables -I INPUT 6 -m state --state NEW -p tcp --dport 443 -j ACCEPT && sudo iptables -I INPUT 6 -p udp --dport 443 -j ACCEPT && sudo netfilter-persistent save`.)*

### 2. Clone & Configure `.env`
```bash
git clone https://github.com/yasirusaranga2005-debug/DMEAS-Live.git
cd DMEAS-Live/deploy
cp env.production.example .env
nano .env
```
Set:
- `APP_DOMAIN` & `REVERB_HOST`: `dmeas.<VM-PUBLIC-IP-WITH-DASHES>.nip.io` (e.g. `dmeas.20-198-10-25.nip.io`)
- `APP_URL`: `https://dmeas.<VM-PUBLIC-IP-WITH-DASHES>.nip.io`
- `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`: random hex strings (`openssl rand -hex 16`)
- `MAIL_*`: your Gmail SMTP credentials

### 3. Build OSRM Map & Deploy
```bash
chmod +x *.sh
./prepare-osrm.sh
./deploy.sh
```

### 4. Import Your Local Database & Media Bundle
From Windows PowerShell, copy `local-data-bundle.tar.gz` to the VM:
```powershell
scp .\deploy\local-data-bundle.tar.gz azureuser@<VM-IP>:~/DMEAS-Live/deploy/
```
Then on the VM:
```bash
cd ~/DMEAS-Live/deploy
./import-data.sh
```
*(Or if starting fresh without importing local users, run: `docker compose exec -u www-data app php artisan dmeas:first-admin`.)*

---

## Notes on Real-Time Routing & Live Updates on Hosted HTTPS
- **OSRM Real-Time Road Routing (`Local roads` mode):** `osrm` runs inside Docker sharing `app`'s network namespace (`network_mode: "service:app"`), so [LocalRoadRouter.php](../web/app/Services/LocalRoadRouter.php) calls `http://127.0.0.1:15000/route/v1/driving/...` directly and checks all active verified disaster zones before returning the safest road route on the Leaflet map.
- **Resources visible in production:** Real facilities (`District General Hospital Matara`, `Karapitiya Hospital`, police & fire stations, plus any real shelters/hospitals added in `/emergency-resources/manage`) are always shown. Synthetic `Demo ...` items are intentionally hidden when `APP_ENV=production`.
- **Live dashboard & page updates:** On non-localhost HTTPS hosts, the app automatically uses its built-in 5-second `/live/summary` and page `/updates` refreshers cleanly while keeping Web Push (`dmeas-push-sw.js`) active over HTTPS.
