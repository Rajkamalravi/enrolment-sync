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
├── sample/         Example SIS export
├── docker-compose.yml
└── README.md
```

## Prerequisites

- Docker Desktop with Docker Compose
- Node.js 22+ if you run the frontend outside Docker
- PHP 8.4 + Composer if you run the backend outside Docker

## Quick start

From the repository root:

```powershell
docker compose up --build
docker compose exec api php bin/sync create-schema
```

Then open <http://localhost:5173>.

The API is available at <http://localhost:8080>. Check it with:

```powershell
curl.exe http://localhost:8080/api/health
```

Expected response:

```json
{"status":"ok","database":"connected"}
```

### Load the sample data

```powershell
docker compose exec api php bin/sync import --file=/app/sample/enrolments_sample.csv --dry-run
docker compose exec api php bin/sync import --file=/app/sample/enrolments_sample.csv
```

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

Preview responses contain `token`, `expires_at` and `rows` with `line`,
`action`, `reason` and `message`. Apply responses contain `token`, `status` and
the same rows.

Preview tokens expire after one hour and can only be applied once. Applying the
same file again is idempotent.

## Configuration

Database settings are read from environment variables:

| Variable | Default |
|---|---|
| `DB_HOST` | `db` in Compose |
| `DB_PORT` | `5432` |
| `DB_NAME` | `sync` |
| `DB_USER` | `sync` |
| `DB_PASSWORD` | `sync` |

Copy `.env.example` to `.env` to override them for Docker Compose.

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
composer test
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
- **Database connection fails**: confirm the `db` service is healthy and the
  `DB_*` variables match the Compose service.

## Documentation

- [`DECISIONS.md`](backend/DECISIONS.md) — design decisions and trade-offs
- [`docs/CONVENTIONS.md`](docs/CONVENTIONS.md) — coding conventions
- [`web/README.md`](web/README.md) — frontend setup
