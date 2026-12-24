# Riset B — Produk Omnichannel Chat / Helpdesk Global

Diakses: **24 Des 2026**. Dibaca: halaman milik vendor sendiri (kecuali ditandai lain).

**Cara membaca dokumen ini**
- Isi halaman diambil lewat alat pembaca web yang memakai *salinan tersimpan*. Tanggal salinan ditulis di baris harga ("salinan …"). Salinan tertua: Okt 2026 (respond.io, sebagian WATI). Sebagian salinan tidak bertanggal. **Cek ulang harga di situs asli sebelum dipakai di materi publik.**
- Tidak ada tanda khusus = tertulis di halaman yang dibaca. `(cuplikan pencarian)` = hanya terlihat sebagai judul/cuplikan hasil pencarian. `(klaim pesaing)` = ditulis oleh pesaing, bukan vendornya.
- Kelompok yang kosong ditulis "tidak disebut di halaman yang dibaca". Itu **bukan** bukti bahwa fiturnya tidak ada.
- Harga USD per bulan kecuali ditulis lain.

## Ringkasan harga cepat

| Produk | Model harga | Harga terendah berbayar → tertinggi yang tercantum |
|---|---|---|
| respond.io | per workspace + kontak aktif (MAC) | $79 → $279 (tahunan); $99 → $349 (bulanan) |
| WATI | per akun + user tambahan | $69 → $349 (klaim pesaing) |
| Chatwoot | per agen, plus gratis/open source | $19 → $99 |
| Zendesk | per agen + resolusi AI | $19 → $115 (tahunan) |
| Intercom | per seat + per hasil Fin | $19 (promo) → $132 (tahunan) |
| Freshdesk Omni / Freshchat | per agen + sesi AI | $29 → $119 / $19 → $79 (tahunan) |
| Zoho Desk | per user | ₹420 → ₹2.400 (tahunan) |
| Trengo | paket user + percakapan | €119 → €499 (tahunan) |
| Front | per seat | $25 → $105 (tahunan) |
| Crisp | per workspace (flat) | $45 → $295 |
| Tidio | per percakapan | $33 → $300+ |
| Gorgias | per tiket, bukan per agen | $10 → $900 |
| ManyChat | per kontak aktif | $14 → $139 (tahunan) |
| LiveChat (Text) | per user + resolusi AI | $19 → $79 (tahunan) |

---

# BAGIAN 1 — PEMBAHASAN MENDALAM

## 1. respond.io

**Positioning:** platform percakapan pelanggan (inbox omnichannel + AI Agent + CRM ringan) untuk bisnis B2C yang mengejar lead sampai jadi pelanggan.

**Harga** (24 Des 2026; salinan 26–27 Okt 2026) — https://respond.io/pricing , https://respond.io/blog/respondio-pricing
- Starter $79/bln (tahunan) / $99 (bulanan): MAC tak terbatas, 5.000 kredit AI/bln.
- Growth $159 / $199: 1.000 MAC bawaan (bisa dinaikkan), 10.000 kredit AI.
- Advanced $279 / $349: 1.000 MAC bawaan, 20.000 kredit AI.
- Enterprise: harga khusus, user tak terbatas, 40.000 kredit AI.
- Kelebihan MAC: $12 per 100 (Growth), $15 per 100 (Advanced). Kelebihan kredit AI: $15 per 1.000, maksimal 200% dari jatah paket.
- Biaya WhatsApp dari Meta diteruskan tanpa markup. Uji coba gratis 7 hari.
- User termasuk: 5 / 10 / 10; user tambahan $20 (Growth), $24 (Advanced) — https://respond.io/blog/wati-vs-respondio

**Kanal** — https://respond.io/blog/wati-vs-respondio , https://respond.io/blog/kommo-vs-manychat , https://respond.io/help/workspace-settings/growth-widgets
- WhatsApp Business API, Instagram, Facebook Messenger, TikTok, Telegram, Viber, LINE, WeChat, SMS, email, chat website: di semua paket.
- Panggilan WhatsApp, VoIP, dan panggilan Messenger: di semua paket.
- Kanal kustom lewat API: mulai paket Advanced.
- Growth Widget: widget website satu/multi kanal, tautan chat, dan kode QR; domain wildcard, teks isian awal untuk melacak sumber kontak, posisi/ukuran/warna, sembunyikan branding.
- Tidak mendukung RCS (diakui di halaman mereka sendiri).

**Inbox & kolaborasi tim** — https://respond.io/help/inbox , https://respond.io/help/quick-start/responding-to-messages , https://respond.io/help/workspace-settings
- Inbox tim dan *custom inbox* (filter tersimpan berdasarkan kondisi).
- Penugasan manual, otomatis lewat workflow, atau ke AI Agent; membalas kontak tanpa pemilik otomatis menugaskannya ke pembalas.
- Tombol *Takeover* untuk menghentikan AI dan mengambil alih percakapan.
- Kolaborator: menambah rekan ke percakapan tanpa mengubah penanggung jawab.
- Komentar internal, snooze kontak, blokir kontak.
- *Closing Notes*: kategori penutupan + ringkasan, bisa dibuat AI; penutupan otomatis setelah tidak aktif.
- Label sentimen pada percakapan yang sudah ditutup, dapat dipakai untuk filter, otomasi, dan laporan.
- Snippet (balasan tersimpan) dengan `/`, variabel dinamis dengan `$`, emoji dengan `:`; sampai 50 lampiran per pesan; voice note sampai 5 menit.
- Command palette (Ctrl/Cmd+K) untuk mencari percakapan dan menjalankan aksi.
- Shortcut: agen menjalankan workflow dari kotak balasan, dengan formulir yang harus diisi.

**Otomasi & chatbot/AI** — https://respond.io/blog/how-respondio-ai-agents-work , https://respond.io/help/workflows , https://respond.io/help/workflows/workflow-triggers , https://respond.io/help/ai-agents
- AI Agent dengan templat peran (resepsionis, sales, support); mulai paket Growth.
- Agen AI menerima teks, suara, gambar, PDF termasuk tabel, pin lokasi, kartu interaktif, dan pesanan katalog WhatsApp.
- Aksi agen AI: ubah field kontak dan lifecycle, tulis komentar internal, tugaskan ke orang/tim, tutup percakapan, jalankan workflow, kirim HTTP request, kirim tautan booking.
- Sumber pengetahuan: crawling website, PDF, gambar, presentasi (OCR).
- Simulator uji sebelum tayang; pemeriksa instruksi yang menandai aturan bertentangan dan kriteria handoff yang hilang.
- Pengaturan waktu tunggu agar AI menunggu kontak selesai mengetik.
- AI Voice Agent menjawab panggilan: paket Advanced.
- AI Assist (draf balasan dari basis pengetahuan) dan AI Prompts (terjemahan, nada, perbaikan ejaan).
- Workflow drag-and-drop. 11 pemicu: percakapan dibuka/ditutup, tag/field berubah, shortcut, webhook masuk, klik iklan Meta, iklan pesan TikTok, manual, lifecycle berubah, panggilan berakhir.
- Langkah workflow: kirim pesan, ajukan pertanyaan, percabangan, tugaskan, ubah tag/field/lifecycle, buka/tutup percakapan, komentar, tanggal & jam, tunggu, lompat, workflow lain, HTTP request, baris Google Sheets, event Conversions API Meta, event TikTok Lower Funnel.
- Tidak ada pemicu berbasis jadwal (dinyatakan di bantuan mereka).
- Server MCP untuk mengelola agen, kontak, tag, dan workflow dari Claude/ChatGPT.

**Broadcast & kampanye** — https://respond.io/help/broadcasts/sending-a-simple-broadcast , https://help.respond.io/l/en/broadcasts-module/broadcasts-overview
- Broadcast ke segmen, lewat kanal tertentu atau *kanal terakhir yang dipakai kontak*.
- Kanal broadcast: WhatsApp, Messenger, LINE, Viber, SMS, Telegram, Twitter, kanal kustom. Tidak untuk email, Instagram, WeChat, chat website.
- Pratinjau, kirim uji, jadwal, tampilan tabel dan **kalender**.
- Rincian audiens sebelum kirim (total, tak terjangkau, penerima akhir).
- Laju kirim kustom per detik/menit/jam (add-on).
- Alasan kegagalan per broadcast; lanjut otomatis setelah saldo diisi ulang.

**CRM/pipeline penjualan** — https://respond.io/help/contacts , https://respond.io/help/contacts/contact-details , https://respond.io/omnichannel-ai-crm-conversation-platform
- Lifecycle: tahap lead sampai pelanggan, dengan laporan konversi dan titik gugur.
- Profil kontak lintas kanal, field kustom, tag, segmen, impor CSV.
- Saran penggabungan kontak ganda berdasarkan telepon/email, dengan undo.
- Booking janji temu; kalender kontak dari Google Calendar di panel samping inbox.
- Dukungan multi-merek dan multi-lokasi.

**Tiket & layanan** — https://respond.io/team-inbox
- Survei CSAT dan NPS.
- SLA dan knowledge base publik: tidak disebut di halaman yang dibaca.

**Commerce** — https://respond.io/team-inbox , https://respond.io/blog/kommo-vs-manychat
- Katalog Meta: pelanggan melihat dan memesan di dalam chat.
- Event Shopify dan WooCommerce sebagai pemicu workflow.

**Telepon** — https://respond.io/help/inbox , https://respond.io/blog/twilio-alternative , https://respond.io/blog/kommo-vs-manychat
- WhatsApp Business Calling, VoIP, panggilan Messenger dari inbox.
- Rekaman, transkrip, dan ringkasan panggilan AI.
- Transfer panggilan aktif ke agen lain.

**Analitik** — https://respond.io/help/dashboard-reporting
- Dashboard langsung + laporan: panggilan, lifecycle, broadcast, user, leaderboard, penugasan, kontak, pesan, resolusi, respons, percakapan.
- Performa iklan Meta dan atribusi percakapan ke halaman/widget — https://respond.io/team-inbox

**Admin/keamanan/integrasi/mobile** — https://respond.io/blog/respondio-pricing , https://respond.io/team-inbox , https://respond.io/omnichannel-ai-crm-conversation-platform
- SSO, multi-workspace, dan penyamaran nomor telepon/email: paket Advanced. 2FA di semua paket.
- ISO 27001, GDPR, akses berbasis peran.
- HubSpot, Salesforce (Advanced), Zapier, Make, n8n, Google Sheets, Calendly, Cal.com, ChatGPT, Claude, webhook, API.
- Aplikasi iOS dan Android dengan panggilan dan workflow.

**Tidak bisa dicek:** tabel perbandingan lengkap di /pricing (tidak termuat di teks); respond.io/help/broadcasts-module hanya berisi ringkasan; batas pasti broadcast per paket.

---

## 2. WATI (termasuk Astra AI)

**Positioning:** platform WhatsApp Business API untuk UKM (inbox tim, broadcast, chatbot, commerce) yang kini meluas ke Instagram, Messenger, TikTok, RCS, dan agen AI "Astra".

**Harga** (24 Des 2026)
- Halaman resmi https://www.wati.io/pricing/ **tidak menampilkan angka** di teks yang terbaca.
- Menurut respond.io `(klaim pesaing)`: Growth $69 (3 user), Pro $149 (5 user, +$39/user), Business $349 (5 user, +$89/user); pemicu otomasi tambahan $40 per 1.000 — https://respond.io/blog/wati-vs-respondio (salinan 27 Okt 2026)
- Astra terpisah: Free $0; Business $399/bln atau $3.838/thn; Pro tidak tampil harganya; kredit tambahan $20 per 1.000 — https://www.wati.io/products/astra/pricing/
- Ada opsi sekali bayar untuk yang hanya butuh kirim massal; kredit tidak kedaluwarsa; uji coba 7 hari — https://www.wati.io/pricing/ , https://www.wati.io/
- Add-on Shopify $4,9/bln — https://www.wati.io/pricing-comparison/

**Kanal** — https://www.wati.io/pricing-comparison/ (salinan 3 Nov 2026), https://support.wati.io/en/articles/11375155-what-is-wati-platform-overview-and-key-features
- WhatsApp (chat + panggilan), Instagram (DM + komentar), Facebook Messenger, TikTok, RCS, chat website; SMS hanya paket Business.
- Banyak nomor WhatsApp dalam satu akun: add-on Business.
- Grup WhatsApp: buat grup, undang, keluarkan anggota, daftar grup aktif.

**Inbox & kolaborasi tim** — https://www.wati.io/pricing-comparison/
- Inbox bersama, tugaskan ke agen, balasan cepat, tag, filter, ekspor chat, catatan internal.
- Komentar Instagram dikelola di inbox yang sama.
- Terjemahan AI di inbox (beta), ringkasan percakapan, editor AI.
- Nama operator pada pesan (Pro+); operator hanya melihat chat miliknya (Business); round robin (Business).
- Penyamaran nomor telepon pelanggan dari agen (Business).

**Otomasi & chatbot/AI** — https://www.wati.io/pricing-comparison/ , https://support.wati.io/en/articles/17565154-understanding-wati-and-astra-bundle-plans-and-ai-credits , https://support.wati.io/en/articles/11463186-how-to-use-the-sequence-feature
- Pembuat chatbot tanpa kode, sampai 200 langkah per bot; 2 bot di Growth, tak terbatas di Pro+.
- Aksi kata kunci dan aturan atribut; jam kerja; sapaan dan pesan di luar jam.
- Bot memanggil webhook, membaca/menulis Google Sheets, dan saling menyerahkan ke bot lain (Pro+).
- Komentar Instagram → DM otomatis.
- Sequence: rangkaian pesan dengan jeda, jadwal jam/hari, berhenti otomatis saat pelanggan membalas.
- Astra: agen AI otonom untuk kualifikasi lead (BANT + skor), support, serah-terima ke manusia; agen dibuat dengan bahasa biasa.
- Agen suara multi-bahasa dan adaptasi aksen; rekaman dan transkrip panggilan (Business+).
- Connect Agents: pasang model AI milik sendiri di kanal WATI.
- CoPilot: tanya data workspace dengan bahasa alami; agen latar untuk alert, tag, dan laporan.
- Server MCP untuk Claude/ChatGPT — https://www.wati.io/

**Broadcast & kampanye** — https://www.wati.io/pricing-comparison/
- Growth sampai 15 ribu broadcast/bln, Pro+ tak terbatas; kecepatan 20/40/80 pesan per detik.
- Templat katalog, kupon, carousel, penawaran terbatas waktu; asisten templat AI.
- Penjadwalan, retargeting yang membaca/membalas atau memilih tombol tertentu, pelacakan klik (Pro+).
- Iklan Click-to-WhatsApp: inbox lead iklan, prioritas, atribusi, pelacakan konversi, laporan funnel & ROI, jendela gratis 72 jam, iklan Google Click to Message (umumnya Business).
- ROI kampanye untuk pengguna Shopify (Business).

**CRM/pipeline penjualan** — https://support.wati.io/en/articles/11375155-what-is-wati-platform-overview-and-key-features , https://www.wati.io/pricing-comparison/
- CRM WhatsApp bawaan dengan pipeline visual, tahap lead, pemilik kontak (Pro+).
- Segmen (Pro+), atribut kustom, impor/ekspor kontak.
- WhatsApp Flows: formulir multi-layar di dalam chat, dropdown sampai 200 opsi, pemilih tanggal; data masuk otomatis ke atribut kontak (2 form Pro, 10 form Business) — https://support.wati.io/en/articles/11463180-how-to-create-and-use-whatsapp-flows-in-wati

**Tiket & layanan** — https://www.wati.io/pricing-comparison/ , https://support.wati.io/en/articles/11375155-what-is-wati-platform-overview-and-key-features
- Status tiket per chat (dapat diubah lewat API), metrik efisiensi tiket.
- CX Score: skor kualitas percakapan oleh AI.
- SLA dan help center publik: tidak disebut di halaman yang dibaca.

**Commerce** — https://www.wati.io/pricing-comparison/
- Katalog WhatsApp, manajemen pesanan, checkout katalog.
- Pembayaran dalam chat (Shoflo, PayTabs, lainnya di Pro+; WhatsApp Pay API di Business).
- Shopify: sinkron katalog, otomasi commerce siap pakai, widget opt-in, sinkron segmen, sinkron profil dua arah, atribusi pendapatan.

**Telepon** — https://www.wati.io/pricing-comparison/ : WhatsApp Business Calling di semua paket, beserta analitik panggilan; integrasi Twilio (Business).

**Analitik** — https://www.wati.io/pricing-comparison/
- Dashboard inbox, ketersediaan operator, laporan terjadwal, ringkasan kampanye, analitik iklan CTWA, analitik penjualan, ekspor.

**Admin/keamanan/integrasi/mobile** — https://www.wati.io/pricing-comparison/ , https://www.wati.io/
- Peran dasar/granular, IP whitelist, hapus chat otomatis, hosting khusus (add-on tahunan).
- API dengan jatah 10 ribu / 200 ribu / 20 juta panggilan per bulan; webhook.
- Google Sheets, Zapier, Make, Pabbly, Zoho, HubSpot, Salesforce, LeadSquared, Shopify, WooCommerce, Klaviyo, Google Ads.
- SOC 2 dan ISO 27001; aplikasi mobile untuk inbox.

**Tidak bisa dicek:** harga resmi Growth/Pro/Business; koleksi bantuan "Wati AI" dan "Automation Essentials" (alat pembaca kena batas kunjungan, bukan ditolak situs). Tabel perbandingan menampilkan dua kolom "Growth" tanpa penjelasan beda keduanya.

---

## 3. Chatwoot

**Positioning:** platform customer support *open source* yang bisa dipasang di server sendiri atau dipakai di cloud, dengan AI bernama Captain.

**Harga** (24 Des 2026; salinan 23 Des 2026)
- Cloud, per agen/bulan: Hacker $0 (maks 2 agen, 500 percakapan/bln, live chat saja, data 30 hari); Startups $19; Business $39; Enterprise $99. Kredit Captain 300/500/800; tambahan $20 per 1.000 — https://www.chatwoot.com/pricing
- Self-hosted, per agen/bulan: Community $0; Premium Support $19; Enterprise Edition $99 — https://www.chatwoot.com/pricing/self-hosted-plans

**Kanal** — https://www.chatwoot.com/features , https://www.chatwoot.com/hc/user-guide/en/categories/whatsapp
- Live chat website, email (IMAP/SMTP), WhatsApp (Meta embedded signup, Cloud API manual, atau Twilio), Messenger, Instagram DM, TikTok, Telegram, LINE, SMS, telepon. X/Twitter: "segera hadir".
- Pemantauan kesehatan nomor WhatsApp: batas pesan, status nama tampilan.
- Tag *human agent* Messenger/Instagram untuk membalas sampai 7 hari — https://www.chatwoot.com/hc/user-guide/en/categories/advanced-features-explained

**Inbox & kolaborasi tim** — https://www.chatwoot.com/features , https://www.chatwoot.com/changelog , https://www.chatwoot.com/hc/user-guide/en/categories/features-explained
- Label, catatan privat, tim, prioritas (low–urgent), peserta percakapan, snooze.
- Deteksi tabrakan agen + indikator mengetik.
- Filter AND/OR yang bisa disimpan, urutan kustom, aksi massal, makro (juga massal).
- Balasan tersimpan dengan variabel; tanda tangan pesan lintas kanal.
- Command bar (Ctrl/Cmd+K) dan pintasan keyboard.
- Atribut wajib diisi sebelum percakapan bisa diselesaikan.
- Menjawab dari Slack.

**Otomasi & chatbot/AI** — https://www.chatwoot.com/features/automations , https://www.chatwoot.com/hc/user-guide/en/categories/captain , https://www.chatwoot.com/changelog
- Aturan otomasi: peristiwa + kondisi AND/OR + aksi berantai; bisa berjalan setelah jeda; kondisi berbasis AI.
- Penugasan otomatis round-robin/seimbang, batas kapasitas per agen (Enterprise).
- Captain Assistant: menjawab dari website/PDF/FAQ; guardrail, skenario, playground uji.
- Mengatur kapan dan kepada siapa AI membalas (audiens + jadwal).
- Tool kustom ke API sendiri, plus katalog tool siap pakai (Stripe, Cal.com, Attio).
- Copilot agen: ringkas, draf balasan, kerja lintas banyak percakapan dengan persetujuan.
- Memories: menyimpan detail pelanggan dari percakapan sebagai catatan kontak.
- Usulan FAQ otomatis dari percakapan yang sudah ditangani manusia.
- Triage: isi otomatis prioritas, label, dan tim. Monitors: melacak topik yang ditulis dengan bahasa biasa, dengan alert Slack.
- Terjemahan otomatis dua arah.
- Agent bot eksternal, Dialogflow, Rasa; CLI untuk agen koding.

**Broadcast & kampanye** — https://www.chatwoot.com/hc/user-guide/en/categories/advanced-features-explained , https://www.chatwoot.com/hc/user-guide/en/categories/whatsapp
- Kampanye live chat berkelanjutan (target URL dengan wildcard), SMS sekali kirim.
- Kampanye WhatsApp: satu templat ke kontak berlabel, terjadwal, lacak terkirim/dibaca.

**CRM/pipeline penjualan** — https://www.chatwoot.com/features
- Profil kontak, catatan, atribut kustom, segmen, riwayat, impor CSV, formulir pra-chat.
- Pipeline/deal penjualan: tidak disebut di halaman yang dibaca.

**Tiket & layanan** — https://www.chatwoot.com/hc/user-guide/en/categories/features-explained , https://www.chatwoot.com/hc/user-guide/en/categories/help-center
- SLA: respons pertama, respons berikutnya, penyelesaian; timer berhenti di luar jam kerja.
- CSAT per inbox termasuk lewat WhatsApp; catatan tinjauan internal pada hasil CSAT.
- Help center: domain sendiri, multi-bahasa, artikel unggulan, embed video, analitik GA4/GTM/Hotjar, atur kemunculan di mesin pencari.

**Commerce** — https://www.chatwoot.com/features , https://www.chatwoot.com/hc/user-guide/en/categories/apps-and-integrations
- Pesanan Shopify dan data tagihan Stripe di panel percakapan (koneksi Shopify app resmi sedang ditutup sementara; pakai app sendiri).

**Telepon** — https://www.chatwoot.com/changelog , https://www.chatwoot.com/hc/user-guide/en/categories/whatsapp
- Suara via Twilio: perutean, sapaan, panggilan tak terjawab, waktu wrap-up, hold, keypad.
- Panggilan WhatsApp di browser; panggilan suara di aplikasi mobile; panggilan video Cloudflare RealtimeKit.

**Analitik** — https://www.chatwoot.com/hc/user-guide/en/categories/reports
- Overview langsung dengan heatmap trafik/resolusi; laporan percakapan, agen, label, inbox, tim, CSAT, SLA, bot (resolusi vs handoff), Monitors; unduh CSV.

**Admin/keamanan/integrasi/mobile** — https://www.chatwoot.com/features , https://www.chatwoot.com/changelog
- Self-hosting, SOC 2 Type II, MFA, SSO/SAML, peran kustom, audit log.
- Slack, Linear, Shopify, Stripe, Dialogflow, Google Translate, OpenAI, webhook bertanda tangan, REST API.
- Dashboard Apps: menanam aplikasi web sendiri di panel percakapan.
- Impor dari Freshdesk dan Intercom di semua paket.
- Aplikasi mobile dengan panggilan, templat WhatsApp, mode gelap; 50+ bahasa dan RTL.

**Tidak bisa dicek:** changelog sebelum 28 Sep 2026 (halaman terpotong); isi tiap artikel (yang dibaca hanya ringkasan kategorinya). Catatan: di cloud, SLA mulai paket Business (https://www.chatwoot.com/use-cases/omnichannel-engagement); di self-hosted, SLA hanya di Enterprise.

---

## 4. Zendesk (Suite)

**Positioning:** platform layanan pelanggan enterprise berbasis tiket dengan semua kanal, AI agent, dan ekosistem 1.000+ aplikasi.

**Harga** (24 Des 2026; salinan 24 Des 2026) — https://www.zendesk.com/pricing/
- Per agen/bln tahunan (bulanan): Support Team $19 ($25); Suite Team $55 ($69); Suite Professional $115 ($149); Suite Enterprise + Copilot: hubungi sales.
- Copilot $50/agen; Workforce Engagement Bundle $50/agen; Contact Center: hubungi sales.
- Resolusi otomatis AI: jatah 5–10 per agen/bln, lalu $1,50 (komitmen) atau $2,00 (pakai-bayar).
- Nomor telepon, menit panggilan, SMS: add-on.

Kode paket di bawah: **T** = Suite Team, **P** = Suite Professional. "T/P tidak ada" = halaman menandai tidak termasuk di keduanya (diduga khusus Enterprise, tidak terkonfirmasi).

**Kanal** — https://www.zendesk.com/pricing/ , https://support.zendesk.com/hc/en-us/articles/4408846875034-About-the-Zendesk-Suite-plan-types
- Email, web widget, SDK iOS/Android/Unity, live chat, telepon, SMS, media sosial (contoh yang disebut: WhatsApp, WeChat, LINE, Messenger, X, Apple Messages), formulir web.
- Riwayat percakapan terlihat oleh pengunjung tanpa login; jenis pesan kaya (carousel, formulir, GIF).
- Sunshine Conversations API dan Switchboard untuk pindah antara bot dan sistem (P).

**Inbox & kolaborasi tim** — https://www.zendesk.com/pricing/
- Agent Workspace terpadu, tampilan (view) pribadi/grup, riwayat interaksi, kartu Essentials.
- Side conversations lewat email/Slack di dalam tiket (P); light agent sampai 100 (P).
- Whisper mode, transfer hangat, status agen kustom sampai 5 (P).
- Persetujuan (approvals) dan daftar tugas di tiket (P).
- Ruang kerja kontekstual dan tata letak kustom (T/P tidak ada).

**Otomasi & chatbot/AI** — https://support.zendesk.com/hc/en-us/articles/5524125586330-About-Zendesk-Copilot , https://support.zendesk.com/hc/en-us/articles/10018448457498-Overview-of-Zendesk-AI-offerings-in-the-Suite , https://support.zendesk.com/hc/en-us/articles/11068070409882-What-s-new-in-Zendesk-August-2026 , https://support.zendesk.com/hc/en-us/articles/4409149119514-About-omnichannel-routing
- AI agent di messaging, email, dan suara yang bisa mengambil aksi di sistem lain.
- Copilot: triase niat/sentimen/bahasa, auto assist (menyarankan langkah lalu menjalankannya setelah disetujui), draf balasan pertama, ringkasan, tiket serupa, saran penggabungan, saran penerima tugas, saran langsung saat panggilan.
- Admin copilot untuk rekomendasi konfigurasi.
- Trigger dan automation; Action Builder (alur lintas sistem, variabel, loop, retry); alur dibuat dari perintah teks (P).
- Perutean omnichannel: status terpadu, kapasitas per kanal, antrean kustom, keahlian dengan batas waktu, urut berdasarkan pelanggaran SLA terdekat, penugasan ulang bila tidak diterima.
- App Builder: membuat aplikasi agen dari perintah teks (P).

**Broadcast & kampanye** — https://www.zendesk.com/pricing/
- Pesan proaktif berdasarkan wilayah, IP, atau halaman; notifikasi lewat API (1.000/bln, P).
- Broadcast pemasaran: tidak disebut.

**CRM/pipeline penjualan**
- Field kustom user/organisasi, objek kustom (3 di T, 30 di P), event eksternal di profil — https://www.zendesk.com/pricing/
- Ada produk terpisah Zendesk Sell (sales CRM) `(cuplikan pencarian)`.

**Tiket & layanan** — https://www.zendesk.com/pricing/
- SLA, formulir tiket ganda, field bersyarat, survei CSAT (P); makro, berbagi tiket antarakun.
- Help center: 40+ bahasa, sampai 5 help center (P), pencarian generatif, izin lihat artikel, riwayat revisi, editor AI (perluas, sederhanakan, ubah nada, terjemahkan).
- Knowledge builder: AI menyusun knowledge base dari riwayat tiket.
- Konektor pengetahuan eksternal: Confluence, Notion, Dropbox, Jira, Freshdesk, Contentful — https://support.zendesk.com/hc/en-us/articles/11068070409882-What-s-new-in-Zendesk-August-2026
- Forum komunitas dengan moderasi, lencana, dan eskalasi postingan jadi tiket (P); katalog layanan (P).

**Commerce:** tidak disebut di halaman yang dibaca, selain lewat Marketplace.

**Telepon** — https://www.zendesk.com/pricing/
- Nomor di 75+ negara, tombol telepon di website, voicemail bertranskrip, rekaman, transfer hangat.
- IVR multi-level, permintaan callback, konferensi, nomor prioritas, blokir nomor, dengar/gabung panggilan, jeda rekaman (P).
- BYOC/SIP dan 90+ penyedia telepon (CTI).
- Contact Center (add-on): IVR lanjut, transkripsi langsung, rekam layar.

**Analitik** — https://www.zendesk.com/pricing/ , https://support.zendesk.com/hc/en-us/articles/10018448457498-Overview-of-Zendesk-AI-offerings-in-the-Suite
- Dashboard siap pakai; dashboard kustom, langsung, dan kirim terjadwal (P); ekspor CSV/Excel/PDF.
- Quality Assurance: AI meninjau 100% tiket, akar masalah bertingkat (add-on). Workforce management (bundel).

**Admin/keamanan/integrasi/mobile** — https://www.zendesk.com/pricing/
- SSO, 2FA, batas IP, enkripsi, manajemen perangkat agen.
- Redaksi kartu kredit, pilih lokasi data, HIPAA, ruang departemen (P).
- Audit log, access log, data masking, kunci enkripsi sendiri, kebijakan retensi (T/P tidak ada).
- Manajemen versi konfigurasi (P); sandbox (add-on P).
- 1.000+ aplikasi Marketplace; aplikasi mobile iOS/Android.

**Tidak bisa dicek:** harga dan fitur kolom Enterprise; artikel paket Zendesk Sell (alat kena batas kunjungan dua kali). Paket "Growth" masih ada di artikel bantuan tetapi tidak ada di halaman harga.

---

## 5. Intercom (termasuk Fin AI Agent)

**Positioning:** helpdesk yang dirancang untuk kerja bersama AI dan manusia; Fin adalah AI agent yang juga dijual terpisah untuk helpdesk lain.

**Harga** (24 Des 2026; tanggal salinan tidak tertera) — https://intercom.com/pricing
- Per seat/bln, tahunan: Essential $19 (dicoret dari $29, promo pelanggan baru), Advanced $85 (20 Lite seat gratis), Expert $132 (50 Lite seat gratis).
- Fin: $0,99 per hasil; Fin Voice $1,99 per hasil. Tidak ditagih bila Fin gagal atau pelanggan meminta manusia.
- Pro add-on mulai $100/workspace; Copilot $29/rekan; Proactive Support Plus mulai $99 (500 pesan).

**Kanal** — https://www.intercom.com/help/en/articles/9955432-channels-explained
- Messenger web/app, email, telepon, WhatsApp, SMS, Facebook, Instagram, Telegram, Slack, Discord, Microsoft Teams.
- *Switch*: memindahkan penelepon ke chat Messenger agar tidak menunggu.

**Inbox & kolaborasi tim** — https://www.intercom.com/helpdesk/inbox , https://www.intercom.com/help/en/articles/9061614-intercom-plans-explained
- Inbox bersama; banyak inbox tim (Advanced+).
- Makro multi-langkah, view dengan pencarian, menu Ctrl/Cmd+K, mode gelap.
- Side conversation (termasuk via Slack), tunda kirim dan **batal kirim**, status penerima email.
- Workload management, batas penugasan, lepas tugas otomatis saat away (Expert untuk workload).
- Terjemahan inbox 45+ bahasa.

**Otomasi & chatbot/AI** — https://fin.ai/capabilities , https://www.intercom.com/help/en/articles/7120684-fin-ai-agent-explained , https://www.intercom.com/helpdesk
- Fin menjawab dari help center, konten internal, PDF, URL; membaca gambar; 45+ bahasa.
- Procedures: tugas bertahap yang mencampur instruksi bahasa biasa dan kontrol pasti.
- Data connectors ke Shopify, Stripe, Salesforce.
- Simulations: percakapan uji penuh yang disimpan sebagai pustaka uji regresi.
- Guidance (nada, gaya, aturan per merek/segmen); target audiens.
- Human in the loop: Fin meminta persetujuan rekan saat ragu.
- Peran Fin untuk layanan dan e-commerce; Fin for Sales dengan booking lewat Calendly/HubSpot/Chili Piper `(cuplikan pencarian)`.
- Fin dapat dipasang di Zendesk, Salesforce, HubSpot, Freshdesk.
- Workflows visual (Advanced+), round robin (Advanced+), otomasi sederhana (semua).

**Broadcast & kampanye** — https://www.intercom.com/help/en/articles/9061648-proactive-support-plus-add-on
- Add-on: Series (kampanye multi-langkah), product tour, checklist, banner berita, survei, mobile push, mobile carousel, A/B test, pesan berbasis event.
- Outbound WhatsApp dan kampanye SMS — https://www.intercom.com/help/en/articles/9955432-channels-explained

**CRM/pipeline penjualan** — https://www.intercom.com/helpdesk/inbox
- Panel data pelanggan dan perusahaan; integrasi Salesforce dan Marketo (Advanced+). Pipeline deal: tidak disebut.

**Tiket & layanan** — https://www.intercom.com/helpdesk/inbox , https://www.intercom.com/help/en/articles/9061614-intercom-plans-explained
- Tiga jenis tiket: tiket pelanggan, tiket back-office, dan *tracker* untuk satu masalah yang menimpa banyak pelanggan.
- Portal tiket (Advanced+), SLA (Expert), jam kerja termasuk hari libur, atribut wajib saat menutup.
- Help center publik (semua), privat & multi-bahasa (Advanced+), multi-merek (Expert).

**Commerce** — https://www.intercom.com/help/en/articles/7120684-fin-ai-agent-explained
- Fin for Ecommerce: rekomendasi produk, upsell, panduan checkout; Shopify dan Stripe.

**Telepon** — https://www.intercom.com/help/en/articles/9955432-channels-explained , https://www.intercom.com/helpdesk/inbox
- Panggilan masuk/keluar, voicemail, callback, transfer hangat ke tim, nomor per merek, persetujuan rekaman, CSAT panggilan keluar, video dan berbagi layar.

**Analitik** — https://www.intercom.com/help/en/articles/13868265-pro-add-on , https://www.intercom.com/help/en/articles/9061614-intercom-plans-explained
- Laporan siap pakai (semua), laporan kustom (Advanced+), dashboard real-time (Expert).
- Pro add-on: CX Score untuk setiap percakapan tanpa survei, Topics Explorer, Trends mingguan, **deteksi insiden** saat volume melonjak, Monitors + scorecard QA, Operator (AI analis).

**Admin/keamanan/integrasi/mobile** — https://www.intercom.com/helpdesk , https://www.intercom.com/helpdesk/inbox
- SSO di semua paket, HIPAA (Expert), izin rinci (hapus, makro, inbox), log aktivitas API, hapus percakapan otomatis.
- 450+ aplikasi (Jira, Slack, Salesforce, Shopify, Stripe).

**Tidak bisa dicek:** harga bulanan; tabel lengkap di halaman harga; halaman produk Tickets (alat kena batas kunjungan). Status Fin Voice berbeda antarhalaman: satu artikel bantuan masih menulis "segera hadir", halaman harga dan fin.ai sudah mencantumkannya.

---

## 6. Freshworks (Freshdesk Omni & Freshchat)

**Positioning:** helpdesk omnichannel yang mudah dipakai dengan rangkaian AI "Freddy"; Freshchat untuk percakapan, Freshdesk Omni untuk tiket + percakapan.

**Harga** (24 Des 2026; salinan 23 Des 2026), per agen/bln, tahunan
- Freshdesk Omni: Growth $29, Pro $79, Enterprise $119 — https://www.freshworks.com/freshdesk/omni/pricing/
- Freshchat: Growth $19, Pro $49, Enterprise $79 — https://www.freshworks.com/live-chat-software/pricing/
- Freshdesk (tiket saja): $19 / $55 / $89 — https://www.freshworks.com/products/what-is-freshdesk/pricing/
- 500 sesi AI Agent pertama gratis (Omni/Freshdesk), lalu $49 per 100 sesi; Copilot $29/agen (Pro+); suara $15/$39/$69 per agen.
- *Day pass* untuk agen musiman $5/$10/$15 (Omni); aksi MCP $15 per 1.000.

**Kanal** — https://crmsupport.freshworks.com/support/solutions/articles/50000004431-freshchat-social-channels-and-widget-capabilities-comparison , https://crmsupport.freshworks.com/support/solutions/articles/50000011785-getting-started-with-freshdesk-omni
- Widget percakapan, widget layanan mandiri, SDK mobile, WhatsApp, Messenger + komentar Facebook, Instagram DM + komentar, Apple Messages for Business, SMS (Twilio), LINE; Telegram dan Viber lewat marketplace; email; telepon; portal.
- Bring Your Own Channel dan Bring Your Own Telephony (Pro+).

**Inbox & kolaborasi tim** — https://crmsupport.freshworks.com/support/solutions/articles/50000011785-getting-started-with-freshdesk-omni , https://www.freshworks.com/products/what-is-freshdesk-omni/
- Command Center: semua kanal dalam satu tampilan (kartu, tabel, inbox) dengan sentimen dan timer SLA per item.
- Catatan privat, @mention, thread dan tugas; kolaborator eksternal (5.000 di Pro/Enterprise).
- Dashboard ketersediaan tim (Pro+), shift agen.

**Otomasi & chatbot/AI** — https://www.freshworks.com/products/what-is-freshdesk-omni/ , https://www.freshworks.com/products/freshdesk-vs-freshdesk-omni/
- Freddy AI Agent untuk chat, messaging, dan email; aksi: ubah data, proses refund, ganti paket langganan.
- Agen vertikal siap pakai per industri; AI Agent Studio tanpa kode.
- Copilot: draf, ringkasan, terjemahan langsung, triase, sentimen, tiket serupa, pembuat artikel solusi.
- Perutean: round-robin, beban seimbang, keahlian (Enterprise), Omniroute lintas kanal.

**Broadcast & kampanye** — https://crmsupport.freshworks.com/support/solutions/articles/50000010206-what-is-freshdesk-omni-
- Journeys, email journey, kampanye SMS dan WhatsApp, analitik pemasaran.

**CRM/pipeline penjualan** — sumber sama
- Kontak, akun/perusahaan, segmen, objek kustom, impor CSV/XLSX. Pipeline deal: tidak disebut (produk terpisah Freshsales).

**Tiket & layanan** — https://www.freshworks.com/products/what-is-freshdesk-omni/ , https://www.freshworks.com/products/freshdesk-vs-freshdesk-omni/
- Tiket induk-anak dan tertaut, templat tiket (Pro+), SLA per kanal, survei CSAT.
- Portal pelanggan, knowledge base, forum komunitas, helpdesk multi-bahasa (Pro+).

**Commerce** — https://www.freshworks.com/products/what-is-freshdesk-omni/ : Shopify, Stripe, PayPal lewat agen AI vertikal.

**Telepon** — https://www.freshworks.com/products/freshdesk-vs-freshdesk-omni/ : Freshcaller (add-on), tiket otomatis, rekaman, transkrip dan sentimen panggilan.

**Analitik** — https://crmsupport.freshworks.com/support/solutions/articles/50000010206-what-is-freshdesk-omni- , https://www.freshworks.com/products/what-is-freshdesk-omni/
- Dashboard langsung, laporan lintas kanal, laporan kustom, tanya data dengan bahasa alami (beta).
- Freddy Insights (Enterprise): alert saat CSAT turun atau pelanggaran SLA melonjak, beserta akar masalah.

**Admin/keamanan/integrasi/mobile** — https://www.freshworks.com/live-chat-software/pricing/ , https://www.freshworks.com/products/what-is-freshdesk/pricing/
- SSO, audit log, sandbox, IP whitelist, JWT, domain yang diizinkan (Enterprise).
- Marketplace, connector app, MCP.

**Tidak bisa dicek:** halaman daftar fitur Freshchat (alat kena batas kunjungan dua kali); harga bulanan; pemetaan fitur AI/analitik/keamanan per paket (tanda centang hilang dari teks).

---

# BAGIAN 2 — PEMBAHASAN RINGKAS

## 7. Zoho Desk & Zoho SalesIQ

**Positioning:** Desk = helpdesk tiket terintegrasi ekosistem Zoho; SalesIQ = live chat, pelacakan pengunjung, dan chatbot untuk penjualan.

**Harga** (24 Des 2026; salinan 23 Des 2026) — https://www.zoho.com/desk/pricing.html
- Desk per user/bln tahunan (INR): Free (3 user), Express ₹420, Standard ₹800, Professional ₹1.400, Enterprise ₹2.400; light user ₹345.
- SalesIQ: paket Free, Basic, Professional, Enterprise; angka tidak terbaca — https://www.zoho.com/salesiq/pricing-comparison.html

- **Kanal:** email, formulir web, Instagram, Facebook, X, WhatsApp, Messenger, Telegram, WeChat, LINE, live chat, telepon (Desk). SalesIQ menambah widget tanda tangan email dan SDK mobile.
- **Inbox & kolaborasi:** mode kerja yang mengurutkan tiket menurut tenggat/prioritas/status/data CRM; workstation dengan 6 tata letak; banyak departemen. SalesIQ: transfer, antrean, dan obrolan grup.
- **Otomasi & AI:** Blueprint (proses drag-and-drop), Automation Studio (jalur paralel dan jeda), agen AI dengan kunci sendiri atau LLM Zoho (sampai 30 juta token gratis/bln), Zia, percakapan terpandu. SalesIQ: bot tanpa kode dan bot hibrida, bawa AI sendiri, template, log eksekusi bot.
- **Broadcast:** SalesIQ pemicu chat proaktif dan pesan proaktif kaya; Desk tidak menyebut.
- **CRM:** kontak dan akun, skor lead dan skor perusahaan, pengayaan profil perusahaan, integrasi Zoho CRM/Bigin.
- **Tiket & layanan:** eskalasi multi-level, tiket induk-anak, rating otomatis, knowledge base, forum, help center 40+ bahasa dan multi-merek, widget layanan mandiri ASAP.
- **Commerce:** Zoho Checkout, Shopify, WooCommerce (SalesIQ).
- **Telepon:** nomor bebas pulsa, IVR multi-level (Desk); panggilan dalam aplikasi, antrean, perutean (SalesIQ).
- **Analitik:** laporan dan dashboard kustom; SalesIQ: dashboard pengunjung langsung, laporan terjadwal, dashboard TV.
- **Admin:** audit log, beberapa sandbox, modul kustom, webhook; SalesIQ: penyamaran nomor kartu, filter kata kasar, blokir IP.
- **Tidak bisa dicek:** harga USD/IDR Desk, semua harga SalesIQ, harga bulanan.

## 8. Trengo

**Positioning:** inbox omnichannel Eropa untuk layanan dan penjualan, dengan AI Agent dan AI Journeys.

**Harga** (24 Des 2026; tanggal salinan tidak tertera) — https://trengo.com/lp/prices
- Tahunan: Base €119 (3 user, 1.200 percakapan/thn), Boost €299 (10 user, 6.000), Pro €499 (20 user, 18.000), Enterprise khusus. Bulanan menurut FAQ: €149/€349/€599.
- Biaya AI €0,25–0,30 per percakapan; suara, broadcast WhatsApp, AI Journeys masing-masing €59/bln sebagai add-on.

- **Kanal:** WhatsApp, email, website, Instagram, Facebook, TikTok, telepon; kanal kustom (Boost+) — https://trengo.com/blog/zendesk-pricing
- **Inbox & kolaborasi:** tugaskan/teruskan, label, @mention dan komentar internal, view tersimpan, chat internal tim, field kustom.
- **Otomasi & AI:** AI Agent dengan *playground*, AI Journeys, balasan otomatis, flowbot, aksi API pihak ketiga (Boost+), AI Agent untuk suara.
- **Broadcast:** WhatsApp (add-on).
- **CRM:** profil dan grup kontak, field kustom, *conversation outcomes* (hasil percakapan).
- **Tiket & layanan:** help center dengan domain sendiri, CSAT.
- **Commerce:** agen AI eCommerce "Dessa".
- **Telepon:** add-on; berbagi layar/co-browsing dengan pengunjung.
- **Analitik:** performa agen (semua), laporan AI (Boost+).
- **Admin:** 2FA, wajib 2FA (Pro), SSO (add-on Boost/Pro), izin kustom, API.
- **Tidak bisa dicek:** halaman produk inbox dan AI Agent tidak dibuka; batas user Boost tidak konsisten (kartu maks 100, FAQ 10).

## 9. Front

**Positioning:** inbox kolaboratif untuk tim B2B yang mengutamakan email, kini dengan AI dan ticketing.

**Harga** (24 Des 2026; salinan 23 Des 2026) — https://front.com/pricing
- Per seat/bln, tahunan: Starter $25 (maks 10 seat, satu jenis kanal), Professional $65 (maks 50), Enterprise $105.
- Autopilot mulai $0,39 per percakapan; Copilot $20/seat; WhatsApp native: biaya Meta + 20%.

- **Kanal:** email, SMS, Slack, sosial, WhatsApp, widget Resolve, portal pelanggan, telepon dan chat pihak ketiga lewat integrasi.
- **Inbox & kolaborasi:** inbox bersama dan pribadi, **draf bersama**, komentar internal, akun tamu tanpa lisensi, jadwal kirim, snooze, kalender, tawaran jadwal rapat sekali klik, ketersediaan rekan real-time.
- **Otomasi & AI:** aturan (10/20/tak terbatas), makro, Autopilot, Compose/Translate/Summarize, Topics, perutean dan tag AI (Enterprise), Compass (menilai kinerja agen AI), agen AI eksternal.
- **Broadcast / Commerce:** tidak disebut di halaman yang dibaca.
- **CRM:** ada sebagai kategori di tabel, rinciannya tidak terbaca.
- **Tiket & layanan:** ticketing, formulir tiket di portal, knowledge base publik; multi-bahasa (Enterprise); Smart CSAT (perkiraan kepuasan tanpa survei).
- **Telepon:** panggilan dan voicemail lewat integrasi.
- **Analitik:** dasar / lanjut / kustom; Smart QA (penilaian otomatis).
- **Admin:** SSO dan SCIM (Professional+), peran kustom (Enterprise), workspace 1/5/tak terbatas, server MCP.
- **Tidak bisa dicek:** baris rinci kategori ticketing, workflow, CRM, laporan, integrasi, keamanan.

## 10. Crisp

**Positioning:** platform pesan pelanggan untuk UKM dengan harga flat per workspace, bukan per agen.

**Harga** (24 Des 2026; salinan 23 Des 2026) — https://crisp.chat/en/pricing/
- Free $0 (2 agen), Mini $45 (4 agen), Essentials $95 (10 agen), Plus $295 (20+ agen, $10 per agen tambahan), Enterprise khusus. Kredit AI $5/$25/$75.

- **Kanal:** widget, formulir, email, WhatsApp, Messenger, Instagram (DM + story), Telegram, X, SMS, Viber, LINE, telepon.
- **Inbox & kolaborasi:** sub-inbox, catatan internal, pengingat tindak lanjut, round-robin, blokir pengunjung lintas kanal, peta lokasi pengunjung langsung.
- **Otomasi & AI:** AI Agent, latih model dari data sendiri, copilot internal, auto-tag, filter spam AI, voice-to-text, pembuat bot tanpa kode, draf skenario, iframe di chat, server MCP.
- **Broadcast:** pesan chat proaktif berdasarkan perilaku.
- **CRM:** profil, atribut kustom, segmentasi, lini masa aktivitas, pelacakan lifecycle.
- **Tiket & layanan:** portal pelanggan untuk melacak tiket, rating, help center multi-bahasa, **halaman status layanan** dengan pemantauan node.
- **Commerce:** Shopify, WooCommerce, PrestaShop, Adobe Commerce, Stripe.
- **Telepon:** terima/buat panggilan, audio/video di chat.
- **Analitik:** siap pakai, dashboard kustom, API analitik.
- **Admin:** 2FA, hosting UE, SSO (Enterprise), peran "segera hadir", white label; HubSpot, Pipedrive, Zoho, Salesforce, Zapier, Make, n8n; aplikasi mobile dan desktop.
- **Tidak bisa dicek:** centang fitur per paket (hilang dari teks).

## 11. Tidio

**Positioning:** live chat + AI agent "Lyro" untuk toko online dan usaha kecil.

**Harga** (24 Des 2026; salinan 23 Des 2026) — https://www.tidio.com/pricing/
- Starter $33/bln (50 percakapan AI+manusia), Growth mulai $63 (100–1.000 percakapan, 10 seat), Plus mulai $300 + pemakaian, Premium khusus. Free: 50 percakapan manusia/bln.
- Add-on: Flows $24, Inbox AI $8, Help Center $10, Voice $16, hapus branding $20.

- **Kanal:** live chat, email, Messenger, Instagram, WhatsApp, halaman chat mandiri, suara (AS, Kanada, Australia, Inggris).
- **Inbox & kolaborasi:** daftar pengunjung langsung, pratinjau ketikan, riwayat halaman yang dilihat, catatan, makro, departemen (Plus).
- **Otomasi & AI:** Lyro (Smart Actions, Guidance, tool MCP, rekomendasi produk, serah-terima ke manusia), scraper FAQ/website, impor artikel Zendesk, Flows visual.
- **Broadcast:** Flows dihitung dari pengunjung yang dijangkau.
- **CRM:** info dan catatan pengunjung.
- **Tiket & layanan:** ticketing dan otomasinya, survei kepuasan otomatis, help center.
- **Commerce:** aksi Shopify native (Growth).
- **Telepon:** Voice add-on, video call langsung.
- **Analitik:** dasar, lanjut, kustom (Premium), wawasan AI dan CSAT AI (Premium).
- **Admin:** izin, SSO dan super admin (Premium), OpenAPI, webhook, SDK mobile (Premium), aplikasi desktop dan mobile. Premium menawarkan jaminan resolusi 50% lewat perjanjian.
- **Tidak bisa dicek:** isi rinci Flows (halaman fitur tidak dibuka).

## 12. Gorgias

**Positioning:** helpdesk + AI agent khusus e-commerce, terutama Shopify.

**Harga** (24 Des 2026)
- Halaman harga tidak menampilkan angka di teks — https://www.gorgias.com/pricing
- Blog Gorgias sendiri (tanggal salinan tidak tertera): Starter $10 (50 tiket), Basic $60 (300), Pro $360 (2.000), Advanced $900 (5.000), Enterprise khusus — https://www.gorgias.com/blog/gorgias-plan
- AI Agent $1,00 per interaksi otomatis ($0,90 tahunan), kelebihan $1,50 — https://www.gorgias.com/llm-info (salinan 23 Des 2026). Blog menyebut skema lain (mulai $250/bln); pakai angka llm-info.

Sumber fitur: https://www.gorgias.com/llm-info
- **Kanal:** email, live chat, sosial, SMS/MMS, suara; AI Agent juga di Instagram DM, Messenger, WhatsApp.
- **Inbox & kolaborasi:** pesanan Shopify di samping percakapan, aksi massal, view kustom.
- **Otomasi & AI:** AI Agent bisa refund penuh/parsial, batalkan atau ubah pesanan, perbaiki alamat, lacak kurir, mulai retur dan kirim label, beri diskon, tambah ke keranjang, jeda langganan; uji di sandbox memakai tiket lama; ambang keyakinan; lihat alasan AI.
- **Gaia:** rekan AI yang mengatur kanal/workflow, mengaudit knowledge base, menandai kontradiksi, dan menjalankan laporan rutin.
- **Broadcast:** lewat integrasi Klaviyo, Attentive, Postscript.
- **CRM:** lini masa pelanggan lintas kanal; pipeline tidak disebut.
- **Tiket & layanan:** Rules, makro, help center, CSAT. SLA tidak disebut.
- **Commerce:** sinkron dua arah Shopify; BigCommerce, Magento, WooCommerce untuk helpdesk saja; 100+ aplikasi.
- **Telepon:** IVR dengan opsi pindah ke SMS, buat pesanan saat menelepon, transkrip dan ringkasan AI.
- **Analitik:** laporan per niat, dampak pendapatan, statistik pendapatan (Pro).
- **Admin:** MCP di semua paket (perubahan ke pelanggan disimpan sebagai draf), API.
- **Tidak bisa dicek:** tabel harga resmi terkini.

## 13. ManyChat

**Positioning:** otomasi DM dan komentar untuk kreator, pemasar, dan toko di Instagram, Messenger, WhatsApp, TikTok.

**Harga** (24 Des 2026)
- Model baru untuk akun sejak 2 Mar 2026, tahunan: Free (25 kontak aktif), Essential $14 (250), Pro $29 (2.500), Business $69 (7.500), Advanced $139 (25.000) — https://help.manychat.com/hc/en-us/articles/25800347122716-Manychat-subscription-How-to-choose-the-right-one-for-you
- Halaman harga (salinan tanpa tanggal, tampak model lama): Free 1.000 kontak, Pro mulai $15, Premium khusus — https://manychat.com/pricing ; AI add-on $29 — https://manychat.com/product/ai

- **Kanal:** Instagram, Messenger, WhatsApp, TikTok (tidak tersedia di UE dan Inggris), SMS, email — https://community.manychat.com/general-q-a-43/manychat-faq-everything-you-need-to-get-started-in-2026-8982
- **Inbox & kolaborasi:** Manychat Inbox multi-kanal, perutean lead (Business).
- **Otomasi & AI:** komentar → DM, **follow → DM**, share → DM, kata kunci, sequence, kondisi, jeda cerdas; AI Replies, AI Comments (disetujui dulu, meniru gaya balasan lama), AI Step dengan tujuan, pengenalan niat, asisten pembuat flow — https://manychat.com/product/ai
- **Broadcast:** templat kampanye cepat, A/B test, Marketing Messages Messenger (beta).
- **CRM:** tag, field kustom, segmen, tangkap lead.
- **Tiket & layanan / Telepon:** tidak disebut.
- **Commerce:** tidak disebut di halaman yang dibaca.
- **Analitik:** Analytics & Insights (Pro+).
- **Admin/integrasi:** Google Sheets dan CRM, ChatGPT, External Request, API (Advanced); aplikasi mobile.
- **Tidak bisa dicek:** halaman bantuan paket Pro (gagal di situsnya); harga bulanan model baru; jumlah seat per paket.

## 14. LiveChat (Text)

**Positioning:** live chat untuk penjualan dan support, kini di bawah merek Text dengan AI agent dan tiket.

**Harga** (24 Des 2026; salinan 23 Des 2026) — https://www.livechat.com/pricing/
- Per user/bln tahunan (bulanan): Essential $19 ($25), Growth $79 ($99), Enterprise khusus. 50 resolusi AI tambahan $49,50.

- **Kanal:** widget, dalam aplikasi, halaman chat, Messenger, Instagram, WhatsApp, Telegram, SMS (Twilio).
- **Inbox & kolaborasi:** penugasan cerdas, aturan perutean, transfer, supervisi chat, ambil alih chat rekan, balasan tersimpan pribadi/bersama, batas waktu tidak aktif.
- **Otomasi & AI:** AI Agent dengan skill kustom dan nada suara, saran balasan, ringkasan, topik chat, tag otomatis, workflow (3/10 aturan).
- **Broadcast:** kampanye proaktif (3/30) dengan batas tayangan.
- **CRM:** segmen pelanggan kustom "segera hadir"; integrasi CRM.
- **Tiket & layanan:** tiket dengan status, prioritas, field kustom, aturan, templat email; rating.
- **Commerce:** katalog Shopify langsung, pratinjau keranjang di chat, widget di halaman checkout, pemulihan keranjang, deteksi niat beli, laporan penjualan per chat.
- **Telepon:** tidak disebut.
- **Analitik:** funnel pengunjung, aktivitas dan performa agen, penjualan AI Agent, laporan sesuai permintaan.
- **Admin:** 2FA, blokir pengguna, audit log/SSO/white-label (Enterprise), server MCP, aplikasi desktop; HIPAA dan multi-merek "segera hadir".
- **Tidak bisa dicek:** centang per paket (hanya disimpulkan dari tanda strip di teks).

---

# Fitur khas yang jarang (layak dipertimbangkan)

**AI yang aman dipakai**
1. Pustaka simulasi percakapan + "jalankan semua" sebagai uji regresi bot — Intercom Fin.
2. Uji AI memakai tiket lama di sandbox, lalu lihat alasan setiap jawaban — Gorgias.
3. Pemeriksa instruksi bot: menandai aturan bertentangan dan kriteria handoff yang hilang — respond.io.
4. Human in the loop: AI minta persetujuan rekan bila keyakinannya di bawah ambang — Intercom.
5. Atur siapa yang dibalas AI dan jam berapa (audiens + jadwal) — Chatwoot.
6. AI yang benar-benar bertindak: refund, ubah alamat, retur, beri diskon — Gorgias, Freshworks.
7. Usulan FAQ otomatis dari percakapan yang sudah ditangani manusia — Chatwoot; knowledge base disusun dari riwayat tiket — Zendesk.
8. Memori pelanggan otomatis dari percakapan lama — Chatwoot.
9. Bawa model/agen AI sendiri ke kanal — WATI, Zoho, Front.
10. Server MCP agar data CRM bisa dikelola dari Claude/ChatGPT — respond.io, WATI, Gorgias, Crisp, Front, LiveChat.

**Kualitas dan wawasan**
11. Skor pengalaman untuk 100% percakapan tanpa survei — Intercom CX Score, WATI CX Score, Front Smart CSAT.
12. Deteksi insiden saat volume keluhan melonjak, dengan alert — Intercom; alert CSAT/SLA + akar masalah — Freshworks.
13. Monitor topik dengan bahasa biasa ("keluhan ongkir") + otomasi — Chatwoot.
14. QA otomatis dengan scorecard sendiri, untuk agen manusia dan AI — Intercom, Zendesk, Front.
15. Tanya data laporan dengan bahasa alami — WATI, Freshworks, Gorgias.

**Kanal dan penjualan**
16. Broadcast lewat *kanal terakhir yang dipakai kontak*, dengan kalender broadcast — respond.io.
17. Lingkaran penuh iklan: klik iklan WhatsApp/TikTok → lead → kirim balik event konversi ke Meta/TikTok — respond.io; atribusi dan ROI iklan — WATI.
18. Formulir multi-layar di dalam WhatsApp (Flows) yang mengisi data kontak — WATI.
19. Follow → DM dan komentar → DM — ManyChat (komentar → DM juga WATI).
20. Kelola Grup WhatsApp dari platform — WATI.
21. Pantau kesehatan nomor WhatsApp (batas pesan, status nama) — Chatwoot.
22. Pratinjau keranjang langsung di chat + deteksi niat beli + chat di checkout — LiveChat.
23. Pindahkan penelepon ke chat (Switch) — Intercom; IVR ke SMS — Gorgias.

**Kerja tim dan tata kelola**
24. Penyamaran nomor/email pelanggan dari agen — respond.io, WATI (Business).
25. Shortcut workflow dengan formulir dari kotak balasan — respond.io.
26. Atribut wajib sebelum percakapan ditutup — Chatwoot, Intercom.
27. Draf bersama dan akun tamu gratis — Front.
28. Tiket *tracker*: satu masalah untuk banyak pelanggan, dan tiket back-office — Intercom.
29. Batal kirim pesan — Intercom.
30. Day pass untuk agen musiman — Freshworks.
31. Tanam aplikasi web sendiri di panel percakapan — Chatwoot Dashboard Apps.
32. Impor langsung dari pesaing (Freshdesk, Intercom) — Chatwoot.
33. Halaman status layanan bawaan — Crisp; co-browsing — Crisp, Trengo.
34. Self-hosting / open source — Chatwoot.

**Celah yang tampak dari halaman yang dibaca** (kesimpulan peneliti, bukan klaim vendor)
- Pipeline deal visual di dalam produk yang sama hanya jelas disebut oleh WATI; respond.io memakai tahap lifecycle. Produk lain mengandalkan integrasi CRM atau produk terpisah.
- SLA, tiket, dan knowledge base kuat di Zendesk/Freshworks/Intercom/Chatwoot, tetapi tidak disebut oleh respond.io, WATI, dan ManyChat.
- Broadcast + pipeline + SLA/tiket + help center + telepon + commerce dalam satu paket tidak ditemukan lengkap pada satu produk pun di halaman yang dibaca.
- Harga per agen, per kontak aktif, dan per resolusi AI sering ditumpuk; harga flat per workspace (Crisp) jarang.
- Pembayaran lokal Indonesia (QRIS, VA, Midtrans/Xendit) dan marketplace Indonesia tidak disebut di halaman mana pun yang dibaca.
