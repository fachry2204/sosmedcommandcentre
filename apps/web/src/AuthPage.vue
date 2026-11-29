<script setup lang="ts">
import { ref } from 'vue'
import { Instagram, LockKeyhole } from 'lucide-vue-next'
import { commandCenterApi } from './lib/api'

const emit = defineEmits<{ (event: 'authenticated'): void }>()
const username = ref('')
const password = ref('')
const busy = ref(false)
const error = ref('')

async function submit() {
  busy.value = true
  error.value = ''
  try {
    await commandCenterApi.login(username.value.trim(), password.value)
    emit('authenticated')
  } catch (cause) {
    error.value = cause instanceof Error ? cause.message : 'Login gagal. Periksa username dan password.'
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <main class="auth-page">
    <div class="auth-glow auth-glow-one"></div><div class="auth-glow auth-glow-two"></div>
    <section class="auth-card">
      <div class="auth-brand"><div class="auth-logo"><Instagram :size="28"/></div><div><strong>SOSMED COMMAND CENTER</strong><small>Social Media Management Platform</small></div></div>
      <div class="auth-heading"><span>SELAMAT DATANG KEMBALI</span><h1>Masuk ke akun Anda</h1><p>Kelola akun media sosial dan pantau performa dalam satu dashboard.</p></div>
      <form @submit.prevent="submit">
        <label>Username<input v-model="username" type="text" autocomplete="username" placeholder="Masukkan username" required/></label>
        <label>Password<input v-model="password" type="password" autocomplete="current-password" placeholder="Masukkan password" required/></label>
        <p v-if="error" class="auth-error" role="alert">{{error}}</p>
        <button type="submit" :disabled="busy || !username || !password"><LockKeyhole :size="17"/>{{busy?'Memeriksa...':'Masuk'}}</button>
      </form>
      <footer class="auth-footer">
        <span>© 2026 Sosmed Command Center · Secure workspace access</span>
        <nav aria-label="Tautan kebijakan">
          <a href="/privacy-policy" target="_blank" rel="noopener noreferrer">Kebijakan Privasi</a>
          <a href="/terms" target="_blank" rel="noopener noreferrer">Ketentuan Layanan</a>
        </nav>
      </footer>
    </section>
  </main>
</template>

<style scoped>
.auth-page{min-height:100vh;display:grid;place-items:center;position:relative;overflow:hidden;padding:24px;background:#05070d;color:#eef3ff;font-family:'DM Sans',sans-serif}
.auth-glow{position:absolute;width:420px;height:420px;border-radius:50%;filter:blur(100px);opacity:.16;pointer-events:none}.auth-glow-one{background:#ff7a18;top:-190px;left:-120px}.auth-glow-two{background:#2563eb;bottom:-230px;right:-100px}
.auth-card{position:relative;width:min(100%,460px);padding:38px;border:1px solid #26344d;border-radius:22px;background:linear-gradient(145deg,#101827f5,#090e18f5);box-shadow:0 24px 90px #0009,0 0 35px #2563eb12}
.auth-brand{display:flex;align-items:center;gap:13px}.auth-logo{width:48px;height:48px;border:1px solid #a85c27;border-radius:14px;display:grid;place-items:center;color:#ff9b42;background:#ff8a2414;box-shadow:0 0 22px #ff8a2420}.auth-brand strong{display:block;font-size:13px;letter-spacing:1px}.auth-brand small{display:block;margin-top:5px;color:#8290a5;font-size:11px}
.auth-heading{margin:38px 0 27px}.auth-heading span{color:#ff9b42;font-size:10px;font-weight:800;letter-spacing:1.8px}.auth-heading h1{font-size:27px;letter-spacing:-.8px;margin:9px 0}.auth-heading p{font-size:13px;line-height:1.6;color:#98a6ba;margin:0}
.auth-card form{display:grid;gap:18px}.auth-card label{display:grid;gap:8px;color:#cbd5e1;font-size:12px;font-weight:600}.auth-card input{width:100%;height:48px;border:1px solid #30415b;border-radius:10px;background:#080e18;color:#f8fafc;padding:0 14px;outline:none;font:inherit;font-weight:400}.auth-card input:focus{border-color:#e58a3a;box-shadow:0 0 0 3px #ff8a2418}.auth-card input::placeholder{color:#59677b}
.auth-card form button{height:49px;display:flex;align-items:center;justify-content:center;gap:9px;border:0;border-radius:10px;background:linear-gradient(100deg,#f59e42,#f97316);color:#1b1007;font-size:14px;font-weight:800;margin-top:3px}.auth-card form button:disabled{opacity:.55;cursor:not-allowed}.auth-error{margin:0;padding:11px;border:1px solid #783d48;border-radius:9px;background:#451c28;color:#ffb4bf;font-size:12px}
.auth-footer{border-top:1px solid #253248;margin-top:29px;padding-top:18px;color:#64748b;font-size:10px;text-align:center;display:grid;gap:12px}
.auth-footer nav{display:flex;justify-content:center;gap:18px;flex-wrap:wrap}
.auth-footer a{color:#9aa9bf;text-decoration:none;transition:color .2s}
.auth-footer a:hover{color:#ff9b42;text-decoration:underline}
@media(max-width:520px){.auth-card{padding:27px 22px}.auth-heading h1{font-size:24px}}
</style>
