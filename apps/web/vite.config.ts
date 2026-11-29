import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'

export default defineConfig({
  root: 'apps/web',
  base: '/frontend/',
  plugins: [vue()],
  server: { host: '0.0.0.0', port: 5173 },
  build: {
    outDir: '../../public/frontend',
    emptyOutDir: true,
  },
})
