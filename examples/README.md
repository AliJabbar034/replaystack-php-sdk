# ReplayStack PHP SDK — Examples

| Folder | What it shows |
|---|---|
| `plain/`   | Pure PHP script: client, breadcrumbs, exception capture, process guards |
| `slim/`    | Slim 4 app with the PSR-15 middleware |
| `laravel/` | Step-by-step instructions for Laravel apps |
| `symfony/` | Step-by-step instructions for Symfony apps |

Each example expects a real API key:

```bash
export REPLAYSTACK_API_KEY=rs_live_xxxxxxxxxxxxxxxx
# optional self-hosted endpoint:
export REPLAYSTACK_ENDPOINT=https://api.your-host.com
```

## What to look for in the ReplayStack dashboard

After hitting a sample endpoint, the captured event should include:

- `traceId` (echoed back to the client via the `x-trace-id` response header)
- `requestUrl` as an absolute `https://…` URL
- `authMode` set to `bearer` / `api_key` / `cookie` / `none` when the request is authenticated
- Masked sensitive headers (e.g. `authorization`, `cookie`) and request payload fields
- Breadcrumbs in order: `HTTP request started` → user breadcrumbs → `HTTP request finished` (or `Unhandled exception captured`)
