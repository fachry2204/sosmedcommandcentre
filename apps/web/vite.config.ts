import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'

// Production frontend assets are built directly into Laravel's public directory for Plesk.
export default defineConfig({
  base: '/frontend/',
  plugins: [vue()],
  server: { host: '0.0.0.0', port: 5173 },
  build: {
    outDir: '../../public/frontend',
    emptyOutDir: true,
  },
})
