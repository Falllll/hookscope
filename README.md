# HookScope

A webhook inspector. Create a bin, point any webhook sender at its capture URL, and watch every
request arrive **live** in the browser. Inspect it, check its signature, change what the endpoint
answers, and replay it to your own server through an SSRF guard.

![HookScope live request viewer](assets/screenshot-viewer.png)

## Screenshots

| Bin settings and signature check | Guarded replay (cloud metadata address refused) |
|---|---|
| ![Settings](assets/screenshot-settings.png) | ![Replay](assets/screenshot-replay.png) |

The requests in these screenshots are invented samples.

## Features

- **Anonymous bins** in one click (24 h), or **saved bins** with an account (7 days after the last request)
- **Capture** any method, path suffix, query, headers and raw body (up to 1 MB) at `/h/{token}/{path?}`
- **Live viewer** over WebSockets (Laravel Reverb), with automatic fallback to polling when the socket drops
- Pretty JSON, form and raw views; headers and query tables; binary bodies as a download
- **Custom responses** per bin: status code, headers and body the capture URL returns
- **Signature checks**: generic HMAC-SHA256, GitHub (`X-Hub-Signature-256`) and Stripe (with timestamp tolerance, "too old" reported separately from "invalid")
- **Replay** a captured request to a target URL and see the target's response
- **Copy as cURL** for any captured request
- Retention: 500 requests per bin, 20 bins per user, 5 anonymous bins per IP per day, hourly cleanup of expired bins

## Tech stack

| Part | Stack |
|---|---|
| API (`api/`) | Laravel 13, PHP 8.4, SQLite (Postgres-ready via `.env`), Sanctum SPA auth, database queue and cache |
| Realtime | Laravel Reverb (WebSockets), private channel per bin |
| Web (`web/`) | Next.js 16, React, Tailwind CSS 4, laravel-echo + pusher-js |
| Quality | Pest, PHPStan (level max), Pint, Deptrac module boundaries, Vitest, Playwright + axe, gitleaks, GitHub Actions |

The API is a modular monolith with five modules (`Identity`, `Bins`, `Capture`, `Replay`, `Signatures`). Deptrac enforces their boundaries in CI.

## How it works

![HookScope architecture: capture and replay](assets/architecture.png)

```mermaid
flowchart LR
    S[Webhook sender] -->|any method /h/token| C[Capture endpoint]
    C -->|insert| DB[(Database)]
    C -->|RequestCaptured job| Q[[Queue]]
    Q --> R[Reverb]
    R -->|live summary| W[Next.js viewer]
    W -->|REST + session| API[Laravel API]
    API -->|ReplayRequest job| Q
    Q -->|SSRF-guarded HTTP| T[Target server]
```

The capture endpoint stores the request and answers right away; broadcasting happens on the queue,
so a slow WebSocket never slows down the sender. The broadcast only carries a summary; the full
body is fetched when you open the request.

## Security notes

- **SSRF guard on replay:** the target host is resolved first; loopback, private, link-local (cloud metadata `169.254.169.254`), CGNAT and IPv6 private ranges are blocked, and the request is pinned to the checked IP so DNS rebinding can't swap it. No redirects are followed.
- **Signatures use the raw bytes** of the body, compared with `hash_equals`.
- **Captured content is untrusted:** it is always rendered as text, never as HTML. Custom responses always carry a sandbox CSP and `nosniff`.
- The capture route runs without session, cookies or CSRF; the viewer API uses Sanctum with CSRF.
- Two users can't see, list, delete, claim or subscribe to each other's bins (covered by tests).

## Run it locally (no Docker)

Needs PHP 8.4 (with `pdo_sqlite`, `curl`, `zip`, `sockets`), Composer and Node 22+.

```
# first time
cd api && composer setup                 # install, .env, key, SQLite file, migrate
cd web && npm ci && cp .env.example .env.local

# every time, one terminal each (from api/)
php artisan serve                        # API + capture URL   http://localhost:8000
php artisan queue:work                   # broadcasts, replays, retention
php artisan reverb:start                 # WebSockets          ws://localhost:8080
php artisan schedule:work                # hourly cleanup
# and from web/
npm run dev                              # viewer              http://localhost:3000
```

Quick test: open http://localhost:3000, click **New capture bin**, copy the capture URL and run:

```
curl -X POST "<capture-url>/orders?x=1" -H "Content-Type: application/json" -d "{\"hello\":\"hookscope\"}"
```

The request appears in the viewer without a reload.

## Tests and quality gate

```
cd api && composer test && composer analyse && composer lint && composer deptrac
cd web && npm run typecheck && npm run lint && npm test && npm run build
cd web && npx playwright install chromium && npm run e2e
```

The Playwright test creates a bin, sends a request, waits for it to appear live, replays it to a
local echo server and checks that a replay to `169.254.169.254` is blocked.

## Known limits

- The Playwright end-to-end test runs locally only, not in CI yet.
- No email verification, password reset or account deletion (no mail service in this build).
- `php artisan serve` handles one request at a time on Windows; fine for local use.
