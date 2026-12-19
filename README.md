# VibeChat API

Laravel 12 uses Sanctum guest accounts, PostgreSQL, Pusher Channels and database queues. Use the locked Composer dependencies with PHP 8.2 or later subject to composer check-platform-reqs. Enable pdo_pgsql, curl, mbstring, openssl and zip. SQLite tests use pdo_sqlite.

## Setup

1. Run composer install. For a fresh environment copy .env.example to .env and run php artisan key:generate. Preserve any existing APP_KEY. Configure APP_URL, database credentials, and FILESYSTEM_DISK. With public storage run php artisan storage:link. Allow at least 10 MB per upload and over 40 MB per request for four photos.
2. Set BROADCAST_CONNECTION=pusher, PUSHER_APP_ID, PUSHER_APP_KEY, PUSHER_APP_SECRET and PUSHER_APP_CLUSTER. Enable Pusher client events for typing and call signaling. Configure the matching web origin for CORS. Set QUEUE_CONNECTION=database. ADMIN_SECRET_KEY is optional and enables the admin promotion endpoint. Deployment helper routes require an authenticated admin.
3. Generate a separate Web Push key pair per deployment. In a private terminal run php artisan tinker and evaluate the following once. Keep the private key in the server environment only. Do not rotate it on restart.

    \Minishlink\WebPush\VAPID::createVapidKeys();

   Put publicKey in VAPID_PUBLIC_KEY and the web client's VITE_VAPID_PUBLIC_KEY. Put privateKey in VAPID_PRIVATE_KEY. Set VAPID_SUBJECT to a monitored mailto address or HTTPS contact URL. Keep the server environment and logs private.
4. Review php artisan migrate:status, run php artisan migrate, then php artisan route:clear and php artisan config:clear. The six social migrations add columns and tables without removing records. Their down methods deliberately refuse destructive rollback. Use a forward correction or restore a verified backup when needed.
5. Run php artisan serve and php artisan queue:work --tries=3 in separate terminals. Supervise the worker in production and run php artisan queue:restart after deploying changes. On XAMPP, set the OpenSSL configuration before launching PHP in each PowerShell session. For this workspace the following commands enable extensions per process.

    $env:OPENSSL_CONF='C:\xampp\php\extras\ssl\openssl.cnf'
    php -d extension=pdo_pgsql -d extension=zip C:\composer\composer.phar install
    php -d extension=pdo_pgsql artisan queue:work --tries=3

## Contracts

Send a Sanctum bearer token to /api. Use GET posts?stream=1 with meta.next_cursor for the next cursor. The original page-based listing remains available. POST posts/{id}/like accepts reaction as Like, Love, Care, Haha, Wow, Sad, Angry or null to remove. Omitting the field toggles Like. POST posts accepts content, anonymous, media and optional gallery[] photos. GET comments/{postId} pages top-level comments with replies. Only one reply level is accepted. POST posts/{id}/report records one report per guest in post_reports.

The public feed channel carries resource IDs and event IDs. Consumers refetch authorized resources. The private user.{id} channel carries inbox and direct action events. Presence uses online for global typing and availability, chat for global messages and group-chat.{id} for rooms. The authenticated broadcasting endpoint is /api/broadcasting/auth. Existing direct-chat.{id} carries new direct messages.

GET notifications returns next_cursor. GET notifications/unread-count, POST notifications/{id}/read and POST notifications/read-all operate only on the current account. GET and PUT notifications/settings use boolean reactions, comments, mentions, messages and mute_all. Muted categories skip inbox creation and push. Mentions use @username in new posts and comments. Direct and group messages notify recipients. The public global room does not fan out notifications to all accounts.

POST push/subscribe accepts a browser PushSubscription and visible. PATCH push/visibility takes endpoint and visible. DELETE push/unsubscribe takes endpoint. Only recognized HTTPS push provider hosts are accepted. Check the allowlist before supporting another provider. Expired subscriptions are removed on HTTP 404 and 410. On iOS, install the app on the Home Screen before opting in.

## Verification

Use php vendor/bin/phpunit with the in-memory SQLite settings in phpunit.xml. Keep the test database isolated from persistent data. The tests use mocked broadcast and push transports. For delivery testing use two accounts, a running worker and the browser checks in the frontend README. Inspect php artisan queue:failed and Laravel logs for provider failures.
