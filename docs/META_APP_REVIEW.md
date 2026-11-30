# Paket Meta App Review — Sosmed Command Center

Dokumen ini berisi semua bahan untuk mengajukan **App Review / Advanced Access** di Meta:
teks penjelasan per izin (bahasa Inggris, siap tempel), naskah rekaman layar per izin,
dan checklist sebelum submit.

> **Penting:** rekaman harus memakai **akun asli** (akun Instagram Professional milik Anda
> atau akun penguji yang terdaftar di aplikasi) dan **data asli dari Meta**. Jangan memakai
> data contoh/dummy, karena reviewer harus melihat izin benar-benar dipakai.

---

## 1. Checklist sebelum submit

- [ ] **Business Verification** di Meta Business Manager sudah selesai (wajib untuk Advanced Access).
- [ ] Di *App Settings → Basic* terisi:
  - App Domain: `sosmed.garudaserver.cloud`
  - Privacy Policy URL: `https://sosmed.garudaserver.cloud/privacy-policy`
  - Terms of Service URL: `https://sosmed.garudaserver.cloud/terms`
  - User Data Deletion: `https://sosmed.garudaserver.cloud/data-deletion`
  - App icon 1024×1024 dan kategori aplikasi.
- [ ] *Facebook Login for Business → Settings*: Valid OAuth Redirect URI =
  `https://sosmed.garudaserver.cloud/api/v1/integrations/instagram/callback`
- [ ] *Login Configuration* (`META_LOGIN_CONFIG_ID`) berisi semua izin di bagian 3.
- [ ] Webhook Instagram terverifikasi: callback `https://sosmed.garudaserver.cloud/api/v1/webhooks/instagram`,
  field `comments` dan `messages` sudah di-subscribe.
- [ ] Aplikasi di produksi sudah memakai versi terbaru (branch ini sudah di-merge dan di-deploy),
  dan sinkronisasi sudah dijalankan sekali agar dashboard berisi data asli.
- [ ] **Akun reviewer untuk login ke Command Center** sudah dibuat (lihat bagian 2).
- [ ] Akun Instagram yang dipakai di rekaman adalah akun Professional (Business/Creator)
  dan terhubung ke Facebook Page / Business Manager yang sama dengan aplikasi.

## 2. Akses untuk reviewer

Reviewer Meta perlu bisa masuk ke aplikasi. Buat user khusus (jangan pakai akun admin pribadi):

1. Login ke server, jalankan seeder admin atau aktifkan sementara `ALLOW_REGISTRATION=true`
   lalu daftar lewat halaman login dengan username mis. `meta_reviewer`.
2. Undang user tersebut ke workspace yang berisi akun Instagram yang sudah terhubung.
3. Matikan kembali `ALLOW_REGISTRATION` setelah selesai.

Teks untuk kolom *"Instructions for reviewers"* (isi username/password di formulir Meta, bukan di repo):

```
1. Open https://sosmed.garudaserver.cloud and sign in with the test credentials provided in this submission.
2. The workspace "<NAMA WORKSPACE>" is already connected to the Instagram professional account @<USERNAME>.
3. To see the login flow, click "Hubungkan Instagram" (Connect Instagram) in the top bar and complete Facebook Login for Business.
4. Dashboard: account insights, follower growth and post performance (instagram_manage_insights).
5. Inbox: comments and direct messages received through webhooks; reply from the reply box (instagram_manage_comments, instagram_manage_messages).
6. Kompetitor: public metrics of other professional accounts via Business Discovery (instagram_basic).
The app UI is in Indonesian; the screencast includes English captions describing each step.
```

## 3. Penjelasan per izin (tempel ke formulir Meta)

Daftar ini mengikuti fitur yang ada di kode. Ajukan hanya izin yang memang ada di Login
Configuration Anda; jika Meta menampilkan nama izin sedikit berbeda untuk use case Anda,
pakai deskripsi fitur yang sama.

### `instagram_basic`
**How the app uses it:**
```
Sosmed Command Center is a social media dashboard for businesses that manage their own Instagram professional accounts. We use instagram_basic to read the connected account's profile (username, name, profile picture, follower, following and media counts) and its list of posts (media type, caption, permalink, timestamp, like and comment counts). This data is shown in the Dashboard, the content calendar and the post performance list so the business can see how its own content performs. We also use Business Discovery (via instagram_basic) to show public metrics (followers, average likes and comments) of other professional accounts that the user explicitly adds as competitors for benchmarking. We never post, follow or interact on behalf of the user with this permission, and we do not sell or share the data.
```

### `instagram_manage_insights`
**How the app uses it:**
```
We use instagram_manage_insights to read account-level insights (reach, views, profile views, accounts engaged, total interactions, website clicks, follower count changes and follower demographics) and media/story insights (reach, views, saves, shares, replies, navigation) for the connected Instagram professional account. The app stores daily snapshots so the business owner can see trends over time, compare periods, find the best posting times and formats, set KPI goals and receive alerts (for example when reach drops). Insights are only shown to members of the business's own workspace and in reports the business chooses to share.
```

### `instagram_manage_comments`
**How the app uses it:**
```
We use instagram_manage_comments to receive new comments on the business's own posts (via webhooks) in a shared Inbox, and to let the business's team reply to those comments from the app. Every reply is written or approved by a human team member and is only sent when they click "Kirim balasan" (Send reply); the app never replies automatically. Comment data is used only to show the inbox, track which comments are answered, and calculate the team's response rate.
```

### `instagram_manage_messages`
**How the app uses it:**
```
We use instagram_manage_messages so the business can read and answer direct messages sent to its Instagram professional account from the shared Inbox. Messages arrive through webhooks and are shown in conversation threads; a team member types (or edits an AI suggestion) and clicks Send to reply within Meta's 24-hour messaging window. Nothing is sent automatically, and message content is never shown in shared reports.
```

### `pages_show_list`, `pages_read_engagement`, `business_management` (jika diminta oleh Login Configuration)
```
These permissions are required by Facebook Login for Business to find the Instagram professional account that the business assigns to our app (the Page and business asset linked to the Instagram account). We only read which assets were assigned to the app; we do not publish to Pages or manage the business's assets.
```

### Catatan untuk kolom "Data handling"
```
Access tokens are encrypted at rest and never sent to the browser. Webhook requests are verified with the X-Hub-Signature-256 signature. Data is isolated per workspace. Users can disconnect an account at any time from the app, and can request deletion through the data deletion URL. AI summaries (optional) receive only aggregated metrics and public comment text without usernames; direct messages are never sent to the AI provider.
```

## 4. Naskah rekaman layar

Saran umum:
- Rekam layar penuh dengan resolusi minimal 1280×720, tanpa memotong address bar
  (reviewer perlu melihat URL `sosmed.garudaserver.cloud` dan `facebook.com`).
- Tampilkan **teks penjelasan berbahasa Inggris** di video (caption, atau ketik di catatan
  yang terlihat), karena UI aplikasi berbahasa Indonesia.
- Satu video per izin lebih mudah disetujui. Durasi 1–3 menit per video sudah cukup.
- Mulai dari kondisi **belum login**, supaya alur login terlihat.

### Video A — Login & koneksi akun (dipakai untuk semua izin)
1. Buka `https://sosmed.garudaserver.cloud`, login ke Command Center.
   *Caption: "User signs in to Sosmed Command Center."*
2. Klik **Hubungkan Instagram** di kanan atas, lalu klik tombol hubungkan di dialog.
   *Caption: "User connects their Instagram professional account with Facebook Login for Business."*
3. Tunjukkan dialog Meta yang menampilkan **daftar izin**, pilih akun Instagram/Page, klik lanjut/izinkan.
   *Caption: "The user grants the requested permissions."*
4. Kembali ke aplikasi; tunjukkan akun muncul di panel **Akun Instagram** (kiri bawah) dengan status *Terhubung*.
   *Caption: "The connected account appears in the app."*

### Video B — `instagram_basic`
1. Dashboard: tunjukkan nama akun, foto profil, jumlah pengikut di kartu **Ringkasan Performa**.
   *Caption: "Profile data and follower count from instagram_basic."*
2. Buka **Konten & Performa**: tunjukkan **Kalender Konten** dan daftar postingan (caption, tanggal, jumlah like/komentar). Klik satu tautan "Buka ↗" untuk membuktikan itu postingan asli.
   *Caption: "The business's own posts listed with caption, date, likes and comments."*
3. Buka **Kompetitor**, tambahkan satu akun bisnis publik (mis. akun brand terkenal), tunjukkan baris yang muncul.
   *Caption: "Business Discovery shows public metrics of a competitor the user added."*

### Video C — `instagram_manage_insights`
1. Dashboard: klik **↻ Sinkronkan sekarang**, tunggu selesai.
   *Caption: "The app requests account insights from the Instagram Graph API."*
2. Tunjukkan KPI (Jangkauan, Tayangan, Interaksi, Kunjungan Profil) dan grafik harian; pindah-pindah tab metrik.
   *Caption: "Reach, views, interactions and profile views per day."*
3. Buka **Audiens**: demografi pengikut (umur, gender, kota). Buka **Pertumbuhan**: grafik pengikut.
   *Caption: "Follower demographics and follower growth."*
4. Buka **Insight & AI**: performa per format, waktu posting terbaik, Stories.
   *Caption: "Media and story insights are used to find the best formats and posting times."*

### Video D — `instagram_manage_comments`
1. Dari HP lain/akun lain, tulis komentar di salah satu postingan akun bisnis (lakukan sebelum/selama rekaman).
2. Buka **Inbox**, tunjukkan komentar baru muncul (filter Komentar).
   *Caption: "A new comment arrives through the comments webhook."*
3. Pilih komentar, ketik balasan, klik **Kirim balasan**. Tunjukkan notifikasi berhasil.
   *Caption: "A team member replies to the comment from the app. Replies are always sent manually."*
4. Buka postingan di Instagram (aplikasi/web) dan tunjukkan balasan sudah tampil.
   *Caption: "The reply is visible on Instagram."*

### Video E — `instagram_manage_messages`
1. Dari akun Instagram lain, kirim DM ke akun bisnis.
2. Buka **Inbox → DM/percakapan**, tunjukkan pesan masuk dan riwayat percakapan.
   *Caption: "A direct message arrives through the messaging webhook."*
3. (Opsional) klik **✦ Saran balasan AI**, pilih satu saran, edit sedikit.
   *Caption: "Optional AI suggestion fills the reply box; a human reviews and edits it."*
4. Klik **Kirim balasan**, lalu tunjukkan balasan diterima di akun pengirim.
   *Caption: "The reply is sent only when the user clicks Send, within the 24-hour window."*

### Video F — Putuskan koneksi (opsional tapi disarankan)
1. Di panel **Akun Instagram**, klik ikon putuskan koneksi; tunjukkan status berubah.
   *Caption: "Users can disconnect their account at any time."*

## 5. Jika ditolak

Alasan penolakan yang paling umum dan cara memperbaikinya:
- *"Screencast doesn't show the permission being used"* → pastikan video izin itu menampilkan data
  yang berasal dari izin tersebut, bukan hanya halaman kosong.
- *"Unable to log in"* → cek kredensial reviewer dan bahwa akun reviewer adalah anggota workspace.
- *"Login flow not shown"* → sertakan Video A di setiap pengajuan izin.
- *"App not live/accessible"* → pastikan domain produksi bisa diakses publik dengan HTTPS.
