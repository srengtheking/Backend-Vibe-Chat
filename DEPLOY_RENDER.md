## Neon migration connections

Render runs php artisan migrate --force before Apache starts. For PostgreSQL, the migrate and migrate:status commands resolve DB_URL or DB_HOST and automatically remove the -pooler suffix on standard Neon endpoints. The web process and queue workers keep their pooled connection. Set DB_MIGRATION_HOST to the direct hostname from the same Neon branch if using a custom endpoint. Keep DB_SSLMODE=require.

If startup reports SQLSTATE 25P02, check Neon's PostgreSQL logs for the first error in the transaction. Verify the direct endpoint, database, role and schema permissions. Retry the normal deploy. Do not run migrate:fresh, reset the schema or delete migration records on a live database.

# Deploying to Render with a Free-Forever Database (Neon / Supabase)

Render's free database expires after **90 days**. To host your database **free forever**, you should use **Neon.tech** or **Supabase.com** (both offer free-forever PostgreSQL plans) and connect it to your Render web app.

---

## Step 1: Create Your Free Database (Choose One)

### Option A: Use Neon (Recommended & Easiest)
1. Go to **[Neon.tech](https://neon.tech/)** and sign up for a free account.
2. Create a new project named `vibe-chat`.
3. In your Neon Dashboard, copy the connection details. Click the **Connection Details** box and copy:
   * **Host**: (e.g., `ep-cool-snowflake-123456.us-east-2.aws.neon.tech`)
   * **Database**: `neondb` (or what you named it)
   * **Username**: `neondb_owner` (or similar)
   * **Password**: `YourNeonPassword`

### Option B: Use Supabase
1. Go to **[Supabase.com](https://supabase.com/)** and sign up for a free account.
2. Create a new project named `vibe-chat`.
3. Go to **Project Settings** -> **Database** and copy your connection info under **Connection Parameters**:
   * **Host**: `aws-0-us-east-1.pooler.supabase.com` (use the Transaction Pooler or Session Pooler host)
   * **Database**: `postgres`
   * **Username**: `postgres`
   * **Password**: `YourSupabasePassword`

---

## Step 2: Push the Code to GitHub
Ensure all configuration files (`Dockerfile`, `.dockerignore`, `render.yaml`) are committed and pushed to your GitHub repository:
```bash
git add .
git commit -m "Configure Render for external free-forever database"
git push origin main
```

---

## Step 3: Deploy on Render
1. Go to **[Render.com](https://dashboard.render.com/)**.
2. Click **New** (top-right) -> **Blueprint**.
3. Connect your GitHub repository.
4. Render will read the [render.yaml](file:///d:/VibeChat/Backend-Vibe-Chat/render.yaml) file.
5. In the **Environment Variables** configuration section that appears, Render will ask you to enter:
   * `DB_HOST`: Paste your Neon or Supabase Host
   * `DB_DATABASE`: Paste your Database name (`neondb` or `postgres`)
   * `DB_USERNAME`: Paste your Username
   * `DB_PASSWORD`: Paste your Database password
   * `PUSHER_APP_SECRET`: Enter the app secret from your Pusher dashboard
6. Click **Apply**. Render will build and deploy your app.

---

## Step 4: Run Database Migrations on Render
Once the deployment is complete, visit the secure migration route in your browser to build the database tables:
👉 **`https://your-render-url.onrender.com/api/deploy/migrate?key=deploy123`**

---

## Step 5: Storage Link (For media and voice uploads)
To make your uploads work:
👉 Visit: **`https://your-render-url.onrender.com/api/deploy/storage-link?key=deploy123`**

---

## Step 6: Auto-Sleep Prevention

On Render's Free tier, the web service spins down after 15 minutes of inactivity. To prevent this, the app includes a built-in self-pinging service (`ping.php`) that runs in the background of the Docker container and pings `/api/health` every 10 minutes.

### 1. Internal Pinger (Built-in)
The `ping.php` script is run automatically on startup. It detects your app's URL from the environment variable `RENDER_EXTERNAL_URL` (automatically injected by Render) or `APP_URL`.
* Check your Render service logs. You should see logs like:
  `[Self-Ping] Ping successful! Response time: 45ms`

### 2. External Pinger (Recommended for 100% Reliability)
If the container goes to sleep for any reason (e.g. after an update or if the internal loop stops), the internal script cannot wake it up because the container is not running. 

To ensure it never sleeps and starts up immediately even after system maintenance, we highly recommend setting up an external ping:
1. Go to a free monitoring service like **[cron-job.org](https://cron-job.org/)** or **[UptimeRobot](https://uptimerobot.com/)**.
2. Create a new monitor pointing to:
   👉 **`https://your-render-url.onrender.com/api/health`** (the Laravel API health check route)
3. Set the interval to every **10 minutes**.

## Realtime messages, browser push and calls

The Docker entrypoint migrates the database, starts a supervised database queue worker and launches Apache. Leave the Docker command override empty. Use QUEUE_CONNECTION=database and BROADCAST_CONNECTION=pusher. Confirm the frontend Pusher key and cluster match the service. Check Render logs for worker errors and inspect failed jobs with php artisan queue:failed. A sleeping service cannot process jobs until it wakes up.

Keep APP_KEY, DB_PASSWORD, CLOUDINARY_URL, CLOUDINARY_API_KEY, CLOUDINARY_API_SECRET and PUSHER_APP_SECRET in Render environment settings. Rotate previously committed secrets. Coordinate Laravel key rotation with any existing encrypted data and sessions. Set CLOUDINARY_CLOUD_NAME to the account used by CLOUDINARY_URL.

Configure a persistent matching VAPID_PUBLIC_KEY and VAPID_PRIVATE_KEY plus VAPID_SUBJECT (a monitored mailto address or HTTPS URL). The authenticated push/key endpoint returns only the public key. Enable push once per browser in Settings. On iOS install the site on the Home Screen first. Visible tabs receive in-app alerts and hidden or closed tabs use Web Push. Allow notifications and enable messages in Settings.

Use HTTPS for microphone and camera access. Calls use authenticated POST requests and Pusher private user channels. For networks that block direct WebRTC connections configure TURN_URL and TURN_SECRET on the server using a coturn shared authentication secret. Each authenticated client receives temporary relay credentials. Leave both unset to use STUN only.

After deploying the backend and frontend, sign into separate browsers as two users. Send a direct message with the second tab open, then hidden. Verify the bell and the system notification separately. Record and play a voice note after reopening the thread. Answer a call, verify two-way audio, then hang up and verify camera and microphone access stop.
