# Enrolment Sync web UI

React + TypeScript frontend for the enrolment import workflow:

`Upload CSV → Preview → Review classifications → Apply → Results / rejects.csv`

The UI talks to the PHP HTTP API and never contains import business rules. All
validation, diffing and application happen in the shared backend import core.

## Requirements

- Node.js 22+
- The HTTP API running on port `8080` (or another URL you configure below)

## Development

From the repository root, Docker Compose starts the database, API and web UI:

```powershell
docker compose up
```

Then open <http://localhost:5173>.

To run only the frontend locally:

```powershell
cd web
npm install
npm run dev
```

The Vite dev server proxies `/api` to `http://localhost:8080` by default.

## Configuration

Copy `.env.example` to `.env` if you need to change the defaults:

| Variable | Default | Purpose |
|---|---|---|
| `VITE_API_BASE_URL` | `/api` | Browser-facing API base URL. |
| `VITE_API_PROXY_TARGET` | `http://localhost:8080` | Vite dev-server proxy target for `/api`. Docker Compose sets this to `http://api:8080`. |

For a production build, set `VITE_API_BASE_URL` to the API origin before
running `npm run build`.

## Scripts

```powershell
npm run dev      # Start the Vite dev server
npm run build    # Type-check and build for production
npm run lint     # Run ESLint
npm run preview  # Preview the production build
```

## Features

- Drag-and-drop or browse for a CSV file.
- Preview every row with action and reason classifications.
- Counts for create, update, unchanged, skip and conflict rows.
- Filter by action, reason or free-text search.
- Client-side pagination with configurable page size.
- Explicit confirmation before applying an import.
- Apply summary, row results and `rejects.csv` download.
- Loading, empty and error states, including CSV data-row numbers.
- API health indicator.
- Responsive light/dark interface.
