import { createApp } from 'vue'
import App from './App.vue'
import PublicReport from './PublicReport.vue'
import './style.css'

// Public, login-free report links: /laporan/{token}
const shared = /^\/laporan\/([A-Za-z0-9]{40})\/?$/.exec(window.location.pathname)

if (shared) createApp(PublicReport, { token: shared[1] }).mount('#app')
else createApp(App).mount('#app')
