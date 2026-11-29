import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'

// Keep the Plesk/Laravel asset path separate from Vercel's static output.
// Vercel serves the app from its domain root; Plesk serves it under /frontend/.
const isVercelBuild = process.env.VERCEL === '1'

export default defineConfig({
  base: isVercelBuild ? '/' : '/frontend/',
  plugins: [vue()],
  server: { host: '0.0.0.0', port: 5173 },
  build: {
    outDir: isVercelBuild ? 'dist' : '../../public/frontend',
    emptyOutDir: true,
  },
})
