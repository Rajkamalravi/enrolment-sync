# Enrolment Sync

Import SIS enrolment CSV exports into PostgreSQL 16 through three interfaces
that share one PHP import core:

- React + TypeScript web UI
- PHP 8.4 CLI
- Small HTTP API
- Optional stdio MCP server

The workflow is:

`Upload / select CSV → parse → normalize → validate → diff preview → apply → results / rejects`

Previewing never writes enrolment data. Applying is explicit, transactional and
safe to repeat.

## Repository layout

```text
enrolment-sync/
├── backend/        PHP import core, CLI, HTTP API, MCP server and tests
├── web/            React + TypeScript UI
├── docs/           Coding conventions
├── docker-compose.yml
└── README.md
```

Sample exports live in [`backend/sample/`](backend/sample/), which is mounted into
the API container at `/app/sample`.

## Prerequisites

- Docker Desktop with Docker Compose
- Node.js 22+ if you run the frontend outside Docker
- PHP 8.4 + Composer if you run the backend outside Docker

## Quick start

From the repository root:

```powershell
docker compose up --build
```

That is the only setup step. On first start the API container detects the
missing `backend/vendor/` directory, runs `composer install` from the locked
dependency set, creates the database schema, and then starts the HTTP server.
The web container installs its npm dependencies during the image build.

Then open <http://localhost:5173>.

The API is available at <http://localhost:8080>. Check it with:

```powershell
curl.exe http://localhost:8080/api/health
```

Expected response:

```json
{"status":"ok","database":"connected"}
```

If you ever need to install the PHP dependencies without starting the API:

```powershell
docker compose run --rm api composer install
```

### Load the sample data

```powershell
docker compose exec api php bin/sync import --file=/app/sample/enrolments_sample.csv --dry-run
docker compose exec api php bin/sync import --file=/app/sample/enrolments_sample.csv
```

### Verify a clean clone

Run this in a scratch directory to confirm a fresh checkout needs no host-side
PHP, Composer or npm setup. Stop any existing copy of the stack first if it
already uses ports 8080, 5173 or 5432.

```powershell
git clone https://github.com/Rajkamalravi/enrolment-sync.git enrolment-sync-verify
Set-Location enrolment-sync-verify
Copy-Item .env.example .env

docker compose up --build --detach

# Wait until the API reports a working database connection.
do {
    Start-Sleep -Seconds 2
    try { $health = Invoke-RestMethod http://localhost:8080/api/health } catch { $health = $null }
} until ($health.status -eq 'ok')

$health
curl.exe -fsS http://localhost:5173/ | Out-Null
docker compose exec api php bin/sync import --file=/app/sample/enrolments_sample.csv --dry-run

docker compose down --volumes
```

Each command must succeed without any manual install or schema step. If the
health check never becomes `ok`, inspect the first start with
`docker compose logs api`.

## Web UI

The UI provides:

- Drag-and-drop or browse for a CSV file
- Preview with per-row action and reason classifications
- Counts for create, update, unchanged, skip and conflict
- Filtering by action, reason or free-text search
- Pagination with configurable page size
- Explicit confirmation before applying
- Apply summary, row results and `rejects.csv` download
- Loading, empty and error states, including CSV data-row numbers
- API health indicator

See [`web/README.md`](web/README.md) for frontend-specific configuration.

## CLI

```powershell
php bin/sync create-schema
php bin/sync import --file <csv> [--dry-run] [--format=json|text]
```

Inside Docker:

```powershell
docker compose exec api php bin/sync create-schema
docker compose exec api php bin/sync import --file=/app/sample/enrolments_sample.csv --dry-run
docker compose exec api php bin/sync import --file=/app/sample/enrolments_sample.csv --format=json
```

JSON dry-run output has exactly this shape on stdout:

```json
{"rows":[{"line":1,"action":"create","reason":"ok"}]}
```

Diagnostics are written to stderr so JSON output stays machine-readable.

## HTTP API

| Method | Path | Purpose |
|---|---|---|
| `GET` | `/api/health` | Database connectivity check |
| `POST` | `/api/imports/preview` | Upload a CSV (`file` multipart field) and preview it |
| `POST` | `/api/imports/{token}/apply` | Apply a preview using its token |
| `GET` | `/api/imports/{token}/rejects` | Download rejected rows as CSV |

Preview responses contain `token`, `expires_at` and `rows` with `line`,
`action`, `reason`, `message` and the original `source` row values. Apply
responses contain `token`, `status` and the same rows. The rejects endpoint
returns a CSV with `line,action,reason,message` followed by the original source
row columns.

Preview tokens expire after one hour and can only be applied once. Applying the
same file again is idempotent.

## MCP server

The backend includes a stdio MCP server at
[`backend/bin/mcp`](backend/bin/mcp), backed by
[`EnrolmentSyncMcpHandlers`](backend/src/Mcp/EnrolmentSyncMcpHandlers.php).
It exposes three tools:

| Tool | Input | Purpose |
|---|---|---|
| `health_check` | none | Check whether the MCP server is running |
| `preview_import` | `csv_content` | Validate and diff a CSV without applying changes; returns a preview token |
| `apply_import` | `token` | Apply the import using a preview token |

Start the MCP server:

```powershell
docker compose exec api php bin/mcp
```

Inspect it with the MCP Inspector:

```powershell
npx -y @modelcontextprotocol/inspector
```

List available tools via the CLI:

```powershell
npx -y @modelcontextprotocol/inspector --cli docker compose exec -T api php /app/bin/mcp --method tools/list
```

Expected: `health_check` (along with `preview_import` and `apply_import`).

Execute the tool:

```powershell
npx -y @modelcontextprotocol/inspector --cli docker compose exec -T api php /app/bin/mcp --method tools/call --tool-name health_check
```

Expected: `Enrolment Sync MCP server is running.`

To call `preview_import` from the MCP Inspector, copy a JSON payload to the
clipboard:

```powershell
$csv = Get-Content .\backend\sample\enrolments_sample.csv -Raw
$payload = @{ csv_content = $csv } | ConvertTo-Json -Compress
Set-Clipboard -Value $payload
```

## Configuration

Database settings are read from environment variables:

| Variable | Default |
|---|---|
| `DB_HOST` | `db` |
| `DB_PORT` | `5432` |
| `DB_NAME` | `sync` |
| `DB_USER` | `sync` |
| `DB_PASSWORD` | `sync` |

Copy `.env.example` to `.env` to override them for Docker Compose. Compose
passes each value through to the API container.

API startup behaviour can also be overridden:

| Variable | Default | Purpose |
|---|---|---|
| `SYNC_INSTALL_DEPENDENCIES` | `1` | Run `composer install` when `vendor/` is missing |
| `SYNC_CREATE_SCHEMA` | `1` | Ensure the database schema exists before starting |

Set either to `0` to manage dependencies or migrations yourself.

Host ports default to `8080` (API), `5173` (web) and `5432` (PostgreSQL) and can
be overridden with `API_PORT`, `WEB_PORT` and `DB_PORT_HOST`.

Frontend settings live in `web/.env`:

| Variable | Default | Purpose |
|---|---|---|
| `VITE_API_BASE_URL` | `/api` | Browser-facing API base URL |
| `VITE_API_PROXY_TARGET` | `http://localhost:8080` | Vite dev proxy target |

Docker Compose sets the proxy target to `http://api:8080`.

The API service runs PHP with `upload_max_filesize=64M`,
`post_max_size=64M` and `memory_limit=128M` so realistic exports can be
uploaded and processed.

## Tests

Backend:

```powershell
cd backend
composer install
composer test
```

Or inside the running stack, where dependencies are already installed:

```powershell
docker compose exec api composer test
```

Frontend:

```powershell
cd web
npm install
npm run test
npm run lint
npm run build
```

## Troubleshooting

- **UI says “API offline”**: check `docker compose ps` and run
  `curl.exe http://localhost:5173/api/health`. If you run Vite outside Docker,
  make sure `VITE_API_PROXY_TARGET` points to the API.
- **Upload is rejected as too large**: the API is configured for 64 MB uploads.
  Check the PHP upload limits if you changed the Compose command.
- **Apply returns 409**: the preview token was already applied, expired, or is
  currently being applied. Upload the CSV again to get a new preview.
- **CSV returns 422**: the response includes a data-row number. Fix the header
  or record shape and try again.
- **Upload returns 400**: the file must have CSV content and be non-empty;
  confirm the content type is CSV rather than PDF, image or binary data.
- **Database connection fails**: confirm the `db` service is healthy and the
  `DB_*` variables match the Compose service.
- **API exits with `vendor/autoload.php` missing**: dependency auto-install was
  disabled. Run `docker compose run --rm api composer install` and start again.

## Documentation

- [`docs/DECISIONS.md`](docs/DECISIONS.md) — design decisions and trade-offs
- [`docs/AI_USAGE.md`](docs/AI_USAGE.md) — AI usage and prompts
- [`docs/CONVENTIONS.md`](docs/CONVENTIONS.md) — coding conventions
- [`web/README.md`](web/README.md) — frontend setup
