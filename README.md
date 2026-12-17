# improveme

A drop-in **feedback & bug-report widget** for Laravel. It adds a floating 🐞
icon to your site; clicking it lets a user write a bug report or a suggestion,
visually **pick the related block on the page** (with a drill-down picker that
lets you "see through" to the element behind), and ships the report — its
text, a CSS selector, the element's HTML and a **screenshot of the area** — to
**Telegram** and/or a **log file**.

- Zero front-end build step — the widget is plain JS served by a route.
- Works out of the box: with no Telegram config it just logs to a file.
- Auto-injects into your pages, or place it manually with `@improveme`.
- Fully publishable config; rename the env vars; override the route/controller.

## Requirements

- PHP 8.2+
- Laravel 10, 11, 12 or 13

## Install

```bash
composer require arhx/improveme
```

That's it. The service provider is auto-discovered and, by default, the widget
**auto-injects** before `</body>` on every HTML page. Open any page and you'll
see the floating icon in the bottom-right corner.

> Reports are written to `storage/logs/improveme.log` immediately, even before
> you configure Telegram.

## Configure Telegram (optional)

Add to your `.env`:

```dotenv
IMPROVEME_TELEGRAM_TOKEN=123456:ABC-your-bot-token
IMPROVEME_TELEGRAM_CHAT_ID=-1001234567890
```

Now every report is sent to that chat (screenshot as a photo with the report
as caption). Leave them unset and only the log channel runs.

To send into a forum topic: `IMPROVEME_TELEGRAM_THREAD_ID=42`.

Delivery goes straight to the Bot API through Laravel's HTTP client — no
Telegram SDK, so the package adds no Guzzle constraint of its own (works with
Guzzle 7 and 8). A self-hosted Bot API server can be set with
`IMPROVEME_TELEGRAM_API_URL`.

## File GitHub issues (optional)

Turn each report into a GitHub issue in your repo's tracker — handy when you
want feedback to land somewhere an AI coding agent (or a human) can read and act
on directly:

```dotenv
IMPROVEME_GITHUB_ENABLED=true
IMPROVEME_GITHUB_TOKEN=ghp_your_token        # PAT with issues:write
IMPROVEME_GITHUB_REPO=owner/repo
```

Use a classic PAT with the `repo` scope, or a fine-grained PAT scoped to
**Issues: Read and write** on the target repo. Each issue gets the report's
message as title, the page URL, picked selector/HTML, browser console errors and
a screenshot reference in the body, labelled `improveme` + `bug`/`enhancement`
(missing labels are created automatically). Channels stack — Telegram and GitHub
can both be on at once. Configure labels/endpoint in the published config.

## Background delivery (queue)

Telegram and GitHub are HTTP round-trips to third-party APIs; inline they keep
the widget waiting (up to the 15–20 s client timeouts when an API hangs). Turn on
queued delivery and the request answers at once:

```env
IMPROVEME_QUEUE=true
# optional: IMPROVEME_QUEUE_CONNECTION=redis, IMPROVEME_QUEUE_NAME=feedback
```

Each enabled remote channel gets its own `Arhx\Improveme\Jobs\DeliverReport`
job, so one failing API does not hold up the other. The log channel still writes
inline — a report is never lost, even with no worker running. The job carries
only the channel key and the report (the base64 screenshot is dropped; the file
is already on disk); tokens are read from config when the job runs. Requires a
queue worker unless the connection is `sync`.

## Inertia (Vue / React) projects

improveme works out of the box in Laravel + Inertia apps — no Inertia dependency
is added to your project. A few notes on how it fits an SPA:

- **One injection, survives navigation.** The snippet is injected once into the
  initial full-page HTML (your root template, e.g. `app.blade.php`, which contains
  `</body>`) and attaches to `<html>` — outside Inertia's app root — so the widget
  stays put across client-side visits. Inertia's partial XHR responses (carrying
  the `X-Inertia` header) and any AJAX/JSON responses are never touched.
- **Fresh CSRF token.** In an SPA the page never reloads, so a token captured at
  first paint can go stale once the server-side session regenerates (a login via
  Fortify/Sanctum, say). The widget therefore reads Laravel's `XSRF-TOKEN` cookie
  at send-time — the same approach axios uses — and only falls back to the inline
  token when no cookie is present. This avoids spurious `419 TokenMismatch` errors
  on long-lived sessions. Override the cookie name with `IMPROVEME_XSRF_COOKIE` if
  you have customised it.
- **JSON in, JSON out.** The report endpoint always responds with JSON (a `200
  {ok:true}`, or `422 {ok:false, errors}` on validation failure) — never a redirect
  or a flash message — so it composes cleanly with `HandleInertiaRequests` and your
  shared props without interfering with them.

Nothing extra to configure: `composer require arhx/improveme` and the widget shows
up. Restrict it to staging/authenticated users with the env switches below.

## Manual placement

Prefer to control exactly where the snippet renders? Turn off auto-injection
and drop the directive in your layout:

```dotenv
IMPROVEME_INJECT=false
```

```blade
<body>
  ...
  @improveme
</body>
```

## Common env switches

| Env | Default | Meaning |
| --- | --- | --- |
| `IMPROVEME_ENABLED` | `true` | Master on/off switch. |
| `IMPROVEME_INJECT` | `true` | Auto-inject before `</body>`. |
| `IMPROVEME_AUDIENCE` | `all` | `all` \| `auth` \| `guest`. |
| `IMPROVEME_POSITION` | `bottom-right` | Icon corner. |
| `IMPROVEME_ACCENT` | `#ff5a36` | Icon / primary button colour. |
| `IMPROVEME_HOVER_COLOR` | `#3b82f6` | Element hover outline. |
| `IMPROVEME_SELECTED_COLOR` | `#22c55e` | Picked element outline. |
| `IMPROVEME_SCREENSHOT_PADDING` | `15` | Px captured around the selection. |
| `IMPROVEME_XSRF_COOKIE` | `XSRF-TOKEN` | Cookie read for a fresh CSRF token (SPA/Inertia). |
| `IMPROVEME_QUEUE` | `false` | Deliver Telegram/GitHub via a queued job. |
| `IMPROVEME_QUEUE_CONNECTION` | — | Queue connection for those jobs. |
| `IMPROVEME_QUEUE_NAME` | — | Queue name for those jobs. |
| `IMPROVEME_TELEGRAM_TOKEN` | — | Bot token (enables Telegram). |
| `IMPROVEME_TELEGRAM_CHAT_ID` | — | Target chat id. |
| `IMPROVEME_TELEGRAM_THREAD_ID` | — | Forum topic id (optional). |
| `IMPROVEME_TELEGRAM_API_URL` | `https://api.telegram.org` | Bot API endpoint. |
| `IMPROVEME_GITHUB_ENABLED` | `false` | File a GitHub issue per report. |
| `IMPROVEME_GITHUB_TOKEN` | — | PAT with `issues:write`. |
| `IMPROVEME_GITHUB_REPO` | — | Target repo as `owner/repo`. |

## Labels & error messages

Every string the widget shows lives in `improveme.widget.labels` and can be
overridden from the config (missing keys fall back to the English defaults
built into the JS). When a send fails, the widget tells the user *why* and
always keeps their text in the box:

| Key | When |
| --- | --- |
| `error_session` | HTTP 401 / 419 — session or CSRF token expired; retrying won't help. |
| `error_too_large` | HTTP 413 — report (screenshot/HTML) too large for the server. |
| `error_rate_limit` | HTTP 429 — throttled. |
| `error_network` | The request never reached the server (offline, DNS, reset). |
| *(none)* | HTTP 422 — the first validation message from the JSON response (`errors` → `message`); `error` if there is none. |
| `error` | Anything else (5xx, unknown status). |

Ukrainian, for example:

```php
'labels' => [
    'title' => 'Надіслати відгук',
    'placeholder' => 'Опишіть помилку або ідею…',
    'type_bug' => 'Помилка',
    'type_idea' => 'Ідея',
    'pick' => 'Вибрати елемент',
    'picking' => 'Клікніть блок · клік ще раз — глибше · Esc — завершити',
    'send' => 'Надіслати',
    'sent' => 'Дякуємо! Відгук надіслано.',
    'error' => 'Не вдалося надіслати — спробуйте ще раз.',
    'error_session' => 'Сесія завершилась — скопіюйте текст, оновіть сторінку й увійдіть знову. Повтор не допоможе.',
    'error_too_large' => 'Занадто великий звіт (знімок/HTML) — спробуйте без знімка.',
    'error_rate_limit' => 'Забагато спроб, зачекайте хвилину.',
    'error_network' => "Немає з'єднання з сервером — перевірте інтернет і спробуйте ще раз.",
],
```

## Publish & customise

Publish the config to tweak anything (and to rename the env vars — just edit the
`env('…')` calls in the published file):

```bash
php artisan vendor:publish --tag=improveme-config
```

Publish the Blade snippet (e.g. to restyle the bootstrap):

```bash
php artisan vendor:publish --tag=improveme-views
```

Self-host the JS asset instead of serving it from a route:

```bash
php artisan vendor:publish --tag=improveme-assets
```

### Override the route or controller

Point the package at your own controller (extend the bundled one for the
easiest path):

```php
// config/improveme.php
'controller' => \App\Http\Controllers\MyReportController::class,
```

```php
use Arhx\Improveme\Http\Controllers\ReportController;

class MyReportController extends ReportController
{
    protected function rules(array $config): array
    {
        return array_merge(parent::rules($config), [
            'message' => ['required', 'string', 'min:10', 'max:5000'],
        ]);
    }
}
```

Or take over routing entirely:

```php
// config/improveme.php
'register_routes' => false,
```

```php
// routes/web.php
Route::post('feedback', \App\Http\Controllers\MyReportController::class);
```

## How the picker works

1. Click 🎯 **Pick an element** — the page enters picking mode.
2. Hovering outlines the block under the cursor (hover colour).
3. Click to select it (selected colour). The selection stays highlighted.
4. Hovering the selected block now **sees through it** — the outline previews
   the block *behind* it; clicking again drills to that containing block.
5. Press **Esc** (or **Done**) to finish. A screenshot of the selection
   (padded by 15px) is captured client-side via
   [html2canvas-pro](https://github.com/yorickshan/html2canvas-pro) — a
   maintained html2canvas fork that understands Tailwind 4's `oklch()` colours
   (lazy-loaded from a CDN; URL configurable via `IMPROVEME_HTML2CANVAS_URL`).

The report payload includes a unique CSS selector, the element's `outerHTML`
(truncated), its bounding rect, the page URL/title, viewport, user agent, the
request IP, the authenticated user id (just `Auth::id()` — no name/email), any
buffered browser **console errors**, and the screenshot.

Console/JS errors are captured from the moment the widget snippet is parsed:
`console.error(...)`, uncaught `error` events (including failed resource loads)
and `unhandledrejection` are buffered (last 50) and attached automatically — so
a bug report comes with the relevant console output already in it.

## What gets sent

```jsonc
{
  "type": "bug",                  // or "idea"
  "message": "…",
  "page":   { "url": "…", "title": "…", "referrer": "…" },
  "viewport": { "w": 1440, "h": 900, "dpr": 2 },
  "userAgent": "…",
  "element": { "selector": "…", "tag": "div", "html": "…", "rect": {…} },
  "consoleErrors": [ { "level": "error", "text": "TypeError: …" } ],
  "screenshot": "data:image/png;base64,…"
}
```

The server additionally records the request **IP** and the authenticated
**user id** (resolved from `Auth::id()`) — these are taken server-side, not from
the payload.

## License

MIT © arhx
