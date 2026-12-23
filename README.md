# RebbaStudio

Marketplace for visual effects talent, studios, and the productions that hire them.

| Path | What it is |
|---|---|
| `frontend/` | Vue 3 application. Do not treat it as the API. |
| `backend/` | Laravel API and Filament admin. Not initialized yet. See `backend/README.md`. |
| `docs/` | Architecture, database design, API structure, and setup. |

The Vue app talks to the Laravel API. Signed-in users manage marketplace work at `/dashboard`. Public team pages are `/teams` and `/teams/{slug}`. Administration stays in Filament at `/admin`. Production still needs the environment values listed in `backend/README.md`. Dashboard routes and remaining external-service limits are listed in `docs/marketplace-dashboards.md`.
