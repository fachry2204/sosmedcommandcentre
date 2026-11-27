# Sosmed Command Center — Web

Vue 3 + Vite + TypeScript dashboard prototype.

## Run locally

Requirements: Node.js 20.19+ or 22.12+.

```bash
npm install
npm run dev
```

Open the URL printed by Vite (normally http://localhost:5173).

## Build

```bash
npm run build
npm run preview
```

## Free preview deployment

1. Import `fachry2204/sosmedcommandcentre` into Vercel.
2. Set the project **Root Directory** to `apps/web`.
3. Keep the framework as **Vite** (or let Vercel detect it).
4. Deploy the `main` branch to create a preview URL.

The current UI uses illustrative sample conversations only. It does not connect to Instagram, WhatsApp, or the Laravel API, and the reply composer does not send real messages. Do not enter real customer data into this prototype.
