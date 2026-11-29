import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'

export default defineConfig({
  // Plesk runs this workspace build from apps/web, so use the current directory.
  base: '/frontend/',
  plugins: [vue()],
  server: { host: '0.0.0.0', port: 5173 },
  build: {
    // From apps/web, ../../public/frontend points to Laravel's public/frontend.
    outDir: '../../public/frontend',
    emptyOutDir: true,
  },
})
