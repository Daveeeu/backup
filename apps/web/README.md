# Web

Angular 21 standalone frontend for the backup SaaS platform.

## Included foundation

- Public landing, login, and register flows
- Protected app shell with sidebar, topbar, workspace switcher, and user menu
- Signal-based auth session state with Laravel Sanctum bearer token integration
- HTTP interceptor for API token forwarding and session expiry handling
- Lazy-loaded route structure for public, auth, and app areas
- Dark-first glassmorphism design system with reusable shared UI primitives
- Toast notifications and loading states for auth and workspace context actions

## Main routes

- `/` landing page
- `/auth/login` sign in
- `/auth/register` workspace bootstrap
- `/app/dashboard` protected console home

## Useful commands

```bash
npm install
npm start
npm run build
npm test
```

## Runtime config

`.env.example` documents the expected runtime values. Local development uses `public/runtime-config.js`, which can be swapped during deployment to point the UI at the correct API base URL and agent relay endpoint.
