<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { Plus, Copy, Trash2, RefreshCw } from 'lucide-vue-next'
import { commandCenterApi, type ReplyTemplate } from './lib/api'
const props=defineProps<{workspaceId:number|null}>()
const rows=ref<ReplyTemplate[]>([]), name=ref(''), body=ref(''), busy=ref(false), error=ref(''), notice=ref('')
const valid=computed(()=>!!name.value.trim()&&!!body.value.trim())
async function load(){if(!props.workspaceId){rows.value=[];return}busy.value=true;error.value='';try{rows.value=(await commandCenterApi.templates(props.workspaceId)).data}catch(e){error.value=e instanceof Error?e.message:'Gagal memuat template'}finally{busy.value=false}}
async function add(){if(!props.workspaceId||!valid.value)return;busy.value=true;error.value='';try{const row=(await commandCenterApi.createTemplate({workspace_id:props.workspaceId,name:name.value.trim(),body:body.value.trim()})).data;rows.value.push(row);name.value='';body.value='';notice.value='Template berhasil disimpan.'}catch(e){error.value=e instanceof Error?e.message:'Gagal menyimpan template'}finally{busy.value=false}}
async function remove(row:ReplyTemplate){if(!confirm('Hapus template '+row.name+'?'))return;busy.value=true;try{await commandCenterApi.deleteTemplate(row.id);rows.value=rows.value.filter(x=>x.id!==row.id)}catch(e){error.value=e instanceof Error?e.message:'Gagal menghapus template'}finally{busy.value=false}}
async function copy(row:ReplyTemplate){try{await navigator.clipboard.writeText(row.body);notice.value='Template disalin ke clipboard.'}catch{notice.value='Clipboard tidak tersedia di browser ini.'}}
watch(()=>props.workspaceId,()=>void load());onMounted(()=>void load())
</script>
<template>
<section class="template-manager">
<header><div><h2>Template Balasan Cepat</h2><p>Disimpan di database dan dapat digunakan tim workspace.</p></div><button @click="load" :disabled="busy"><RefreshCw :size="15"/> Segarkan</button></header>
<div v-if="!workspaceId" class="template-empty">Pilih workspace untuk mengelola template balasan.</div>
<div v-else class="template-create"><label>Nama template<input v-model="name" maxlength="100" placeholder="Contoh: Salam Masivers"/></label><label>Isi balasan<textarea v-model="body" maxlength="2000" placeholder="Tulis balasan yang akan digunakan tim..."/></label><button @click="add" :disabled="busy||!valid"><Plus :size="15"/> Simpan template</button></div>
<article v-for="row in rows" :key="row.id" class="template-row"><div><b>{{row.name}}</b><p>{{row.body}}</p></div><div><button @click="copy(row)"><Copy :size="14"/> Salin</button><button class="template-delete" @click="remove(row)"><Trash2 :size="14"/></button></div></article>
<p v-if="!rows.length&&workspaceId" class="template-empty">Belum ada template tersimpan.</p><p v-if="error" class="template-error">{{error}}</p><p v-if="notice" class="template-notice">{{notice}}</p>
</section>
</template>
<style scoped>
.template-manager{color:#e9eff5}.template-manager header{display:flex;justify-content:space-between;align-items:center;margin:18px 0}.template-manager h2{font-size:18px;margin:0}.template-manager header p{font-size:12px;color:#95a4b5;margin:5px 0}.template-manager button{display:inline-flex;align-items:center;gap:7px;border:1px solid #354657;background:#172330;color:#e5edf5;border-radius:8px;padding:9px 12px;cursor:pointer}.template-manager button:disabled{opacity:.5}.template-create,.template-row{background:#111923;border:1px solid #293746;border-radius:12px;padding:15px;margin:10px 0}.template-create{display:grid;gap:12px}.template-create label{display:grid;gap:7px;color:#aab8c8;font-size:12px}.template-create input,.template-create textarea{background:#0b1119;border:1px solid #344252;color:#fff;border-radius:8px;padding:11px}.template-create textarea{min-height:85px}.template-create>button{justify-self:start;background:#ff922e;color:#201407;border-color:#ff922e;font-weight:700}.template-row{display:flex;justify-content:space-between;gap:12px;align-items:center}.template-row>div:first-child{min-width:0}.template-row p{color:#bac5d1;white-space:pre-wrap;margin:7px 0 0}.template-row>div:last-child{display:flex;gap:6px}.template-delete{color:#ff9da8!important}.template-empty{padding:22px;text-align:center;color:#9aabba;border:1px dashed #354657;border-radius:10px}.template-error{color:#ff9aa6}.template-notice{color:#8ee5bb}@media(max-width:700px){.template-row{align-items:flex-start;flex-direction:column}}
</style>