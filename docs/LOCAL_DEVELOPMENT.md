# Local Development

## Prerequisites
- PHP 8.3+
- Composer 2
- Node.js LTS and npm
- MySQL 8+
- Redis 7+
- Git

## Planned local endpoints
- API: http://127.0.0.1:8000
- Web: http://127.0.0.1:5173
- MySQL and Redis: local development services

## Scaffold applications
From the repository root:

```bash
mkdir -p apps
cd apps
composer create-project laravel/laravel api
npm create vite@latest web -- --template vue-ts
cd web
npm install
```

Configure the API environment with a dedicated database and Redis connection. Never commit real credentials. Use separate local credentials and production secrets.

## Current state
This repository currently contains project documentation and the initial foundation. The Laravel and Vue runtimes have not yet been scaffolded or tested. That is the next implementation stage.
