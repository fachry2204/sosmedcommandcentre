# Web preview deployment

This project keeps the dashboard preview isolated from any existing production application. It deploys only the static Vue frontend in `apps/web`.

## Vercel project settings

- Repository: `fachry2204/sosmedcommandcentre`
- Framework preset: Vite
- Root directory: `apps/web`
- Build command: `npm run build`
- Output directory: `dist`
- Install command: `npm install`
- Production branch: `main`

The repository includes `apps/web/vercel.json` with the Vite build/output configuration.

## Important prototype limitations

- The dashboard currently uses sample inbox data.
- Instagram and WhatsApp are not connected.
- The reply composer changes only local prototype state; it does not send a message.
- Do not enter real customer data or production credentials.
- No DNS, existing hosting, or production application is modified by this preview setup.

## Publish the preview

A repository administrator must import the repository into a Vercel account and approve the GitHub repository access. After the first deployment, Vercel supplies the actual preview URL. No preview URL should be assumed before Vercel confirms deployment.
