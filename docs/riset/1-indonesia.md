# Inventaris fitur pesaing: produk Indonesia / Asia Tenggara

Tanggal cek: 24 Des 2026.

**Cara membaca**
- Isi diambil dari halaman resmi tiap produk, dibaca lewat alat pengambil halaman yang meringkas teks; sebagian halaman adalah salinan tersimpan berumur beberapa hari hingga ±2 bulan. Harga perlu dicek ulang sebelum dikutip ke publik.
- "Klaim" = pernyataan pemasaran vendor, tidak diverifikasi.
- Alamat singkat seperti `/ctwa/` mengikuti alamat dasar produk itu: Qontak `https://qontak.com/en/features/…` (kecuali `/pricing`), Qiscus `https://www.qiscus.com/id/…`, Barantum `https://www.barantum.com/…`, Kommo `https://www.kommo.com/…`, Cekat `https://cekat.ai/…`, Halosis `https://www.halosis.co.id/…`, OCA `https://ocaindonesia.co.id/…`.
- Tanda centang per paket di beberapa tabel harga berupa gambar dan tidak terbaca; hal itu ditulis di baris "Tidak bisa dicek".
- Tidak ada butir yang hanya bersumber dari cuplikan pencarian, kecuali yang ditandai "(cuplikan pencarian)".

## Matriks singkat

"Ya" = disebut di halaman yang dibaca. "–" = tidak ditemukan di halaman yang dibaca (bukan bukti bahwa fitur itu tidak ada).

| Kemampuan | Qontak | Qiscus | Barantum | SleekFlow | Kommo | Cekat.ai | Halosis | Kirim.chat | OCA | Pancake |
|---|---|---|---|---|---|---|---|---|---|---|
| WhatsApp API resmi | Ya | Ya | Ya | Ya | Ya | Ya | Ya | Ya | Ya | Ya |
| Instagram + Messenger | Ya | Ya | Ya | Ya | Ya | Ya | Ya | Ya | Ya | Ya |
| TikTok | Ya (TikTok Shop) | Ya | Ya | Ya | Ya | Ya | Ya | – | Ya (Seller) | "Segera" |
| Shopee / Tokopedia chat | Ya | Ya | Ya | – | – | – | – | – | Tokopedia | Shopee |
| Agen AI yang menjalankan aksi | Ya | Ya | Sebagian | Ya | Ya | Ya | – | Chatbot AI | Ya | Botcake (skenario) |
| Pipeline CRM | Ya | Ya | Ya | Ya (lifecycle) | Ya | Ya | – | – | – | CRM terpisah |
| Tiket + SLA | Ya | Ya | Ya | Ya | – | Tiket | – | – | Tiket | – |
| Katalog, checkout, ongkir | Ya | Ya | Katalog | Ya (Stripe/Shopify) | Link bayar | Ya (QR, ongkir) | Ya (QRIS, VA) | – | – | Ya (POS) |
| Telepon / PBX | Ya | Ya | Ya, terlengkap | Ya (VoIP Twilio) | Log & rekam | Panggilan WA | – | – | Cloud call | Integrasi |
| Loyalti poin/tier | Ya | – | – | Templat flow | – | – | – | – | – | – |
| GPS sales lapangan | Ya | – | Ya | – | – | – | – | – | – | – |
| QA agen otomatis (AI) | Ya | – | – | Ya | – | Evaluasi AI | – | – | – | – |
| Booking online | Lewat AI | – | – | Lewat flow | Ya, modul | Lewat AI | – | – | – | – |

---

## 1. Mekari Qontak

**Posisi:** satu platform omnichannel + CRM + tiket + AI untuk bisnis menengah–besar Indonesia, terhubung ekosistem Mekari.

**Harga (24 Des 2026, https://qontak.com/en/pricing)**
- Broadcast: mulai Rp750.000/bulan.
- Service Suite (Plus, Ultimate) dan Sales Suite (Plus, Ultimate): mulai Rp2.000.000/bulan (angka dari FAQ halaman harga).
- Qontak 360: harga tidak dicantumkan.
- Semua paket mulai dari 5 pengguna.
- Kuota (pemetaan kolom disimpulkan dari urutan): agen AI aktif 1 (Plus) / tak terbatas (Ultimate, 360); dialog AI 100 / 1.000 per bulan; segmentasi CDP 10 / tak terbatas; rekaman panggilan WA 80 / 200 / 300 menit.
- Add-on tanpa harga: Commerce, Loyalty, Agentic AI tak terbatas, AI Summarization, AI Paraphrase, Scorecard manual/otomatis, SLA chat, SLA tiket, Workflow, agen tambahan, dialog AI tambahan, eksekusi workflow tambahan.

**Kanal** (sumber: /en/pricing, /en/features/conversational-commerce-platform/)
- WhatsApp Business API resmi: chat, panggilan, grup, Flow, katalog, centang biru, penyamaran nomor ("masking").
- Instagram, Facebook, LINE, X, Telegram, Google Business, live chat tersemat di web/aplikasi, email (broadcast).
- Tokopedia dan Shopee (sampai 2 toko di paket dasar); add-on Commerce menyatukan 5 marketplace: Tokopedia, Shopee, Lazada, TikTok Shop, Blibli.
- MUV (pelanggan unik bulanan) tak terbatas di semua paket.

**Inbox & kolaborasi tim** (https://qontak.com/en/features/omnichannel-software/, /airene-integration/, /ctwa/)
- Semua percakapan dalam satu panel, notifikasi real-time, riwayat lintas kanal.
- Penugasan agen dan pengelolaan beban kerja (disebut di halaman harga).
- Catatan bersama dan kolaborasi internal.
- Banyak nomor WhatsApp dalam satu akun.
- Chat dari iklan menampilkan kampanye, ad set, dan iklan asalnya.
- Airene (asisten agen): ringkasan percakapan, parafrase sesuai nada merek, ringkasan otomatis saat serah terima, terjemahan chat, deteksi bahasa Indonesia/Inggris termasuk bahasa informal.
- Artikel knowledge base bisa dicari langsung dari panel chat.

**Otomasi & chatbot/AI** (https://qontak.com/en/features/agentic-ai/, /chatbot/, /workflow-automation/)
- Agentic AI: mengecek ketersediaan, booking, verifikasi bukti transfer, ubah status pesanan, buat deal, buat/ubah tiket, picu workflow di aplikasi luar.
- Orkestrasi beberapa agen AI; log setiap aksi bisa diaudit.
- Guardrail dan eskalasi ke manusia (sentimen negatif, aksi tak diizinkan, di luar kemampuan, perlu otorisasi).
- Pengaturan tanpa kode: nama, persona, nada, cakupan aksi, aturan bisnis (mis. batalkan otomatis booking yang belum dibayar).
- Simulasi sebelum rilis dan peluncuran bertahap per kanal/segmen.
- Chatbot: alur diagram pohon, pratinjau sebelum publikasi, aksi otomatis saat chat menganggur, syarat serah terima, mode "listen".
- Latih AI dari PDF, situs web, teks, atau API real-time; pengaturan "temperature"; batas jumlah pesan yang ditangani AI; status "resolved by AI".
- Daftar pertanyaan yang tidak terjawab AI.
- Workflow seret-lepas: pemicu dari deal/tiket, persetujuan berjenjang, sinkron data, skrip dan plugin untuk TI.

**Broadcast & kampanye** (https://qontak.com/en/features/broadcast-whatsapp-software/, /ctwa/, /pricing)
- Broadcast WhatsApp dan email; terjadwal; personalisasi; pelacakan status real-time.
- Perencana kampanye harian/mingguan/bulanan dan penjadwalan khusus.
- Customer Data Platform (CDP) dengan segmentasi.
- Click-to-WhatsApp Ads: balasan AI, deal otomatis, pembelian dilaporkan ke Meta lewat Conversion API, laporan ROAS CTWA.
- Pengiriman OTP lewat WhatsApp.

**CRM/pipeline penjualan** (/crm-software/, /deal-management/, /contact-management/, /goal-management/, /sales-gps-tracking/)
- Pipeline dan tahap deal kustom, unggah serta ubah deal massal, aturan persetujuan lanjutan (halaman harga).
- Pengingat tindak lanjut, segmentasi kontak, lead scoring, penugasan tugas.
- Target (goal) per tim/individu dengan kriteria sendiri, progres real-time, pencatatan capaian otomatis.
- Pelacakan GPS sales lapangan: posisi dan rute, tetap jalan saat offline, geofence, jadwal kunjungan harian, peringatan kunjungan terlewat, petunjuk arah, catatan, tanda tangan pelanggan, input pesanan, papan peringkat.

**Tiket & layanan** (/ticketing-management-system/, /sla-management/, /agent-scorecard/, /knowledge-base/)
- Tiket otomatis dari chat, kategori dan prioritas otomatis, penugasan berdasarkan keahlian dan beban kerja.
- Pemberitahuan perkembangan tiket ke pelanggan.
- SLA chat dan tiket: target respons pertama, respons, penyelesaian; tampilan daftar/papan; peringatan mendekati pelanggaran.
- Scorecard agen: parameter sendiri, penilaian manual dari panel chat, QA otomatis oleh AI (untuk percakapan ≥10 gelembung).
- Knowledge base: unggah massal sampai 1.000 artikel, draf, kategori/tag, artikel publik/privat, URL kustom.
- Survei CSAT/NPS/CES (laporannya disebut di halaman harga).

**Commerce/toko/pembayaran** (/conversational-commerce-platform/, /customer-loyalty-program-software/)
- Katalog, keranjang, pembayaran, dan pengiriman di dalam chat WhatsApp; sinkron ke WhatsApp Catalog lewat Mekari Desty.
- QRIS, e-wallet, virtual account, kartu debit/kredit.
- Kurir J&T, SiCepat, GoSend; ongkir otomatis; cetak label; nomor resi dibagikan ke chat.
- Widget produk/pesanan/voucher di samping chat marketplace; sampai 150 toko.
- Loyalti: daftar lewat WhatsApp/link/QR dengan OTP, aturan poin per aktivitas/produk/tier, katalog hadiah per tier, kode unik, impor transaksi dari POS, kampanye otomatis saat naik tier atau poin akan hangus.

**Telepon** (/call-center-software/)
- Call center cloud masuk/keluar, IVR, ACD, antrean, transfer, IP PBX/VoIP.
- Rekaman otomatis, pemantauan supervisor, analitik teks dan suara, papan pantau (wallboard) untuk layar besar.
- Panggilan WhatsApp dengan rekaman (halaman harga).

**Analitik** (/crm-report-customization/, /pricing)
- Laporan chat, agen, bot, broadcast, CSAT/NPS/CES, tiket, CRM (target, perbandingan, geografis, tren).
- Pembuat laporan sendiri; jadwal otomatis harian/mingguan/bulanan; ekspor PDF dan Excel.

**Admin/keamanan/integrasi/mobile** (/workflow-automation/, /crm-software/)
- Hak akses per peran/level, log audit, enkripsi, opsi private cloud.
- ISO/IEC 27001 dan 27701, terdaftar PSE Komdigi, Meta Business Partner.
- Open API, FTP/SFTP; contoh integrasi: Shopify, Jubelio, Accurate, Google Sheets, Slack, sistem hotel (VHP, Rhapsody, eZee).
- Aplikasi mobile (disebut untuk GPS sales dan chat marketplace).

**Tidak bisa dicek:** centang fitur per paket dan harga semua add-on; harga Qontak 360; detail tag, template, dan pencegah tabrakan agen di inbox tidak dijelaskan di halaman omnichannel.

---

## 2. Qiscus (Omnichannel Chat, AgentLabs/Robolabs, Qiscus CRM, Helpdesk)

**Posisi:** platform keterlibatan pelanggan omnichannel dengan agen AI, dijual modular untuk bisnis menengah–besar.

**Harga (24 Des 2026, https://qiscus.com/id/pricing dan https://qiscus.com/pricing)**
- Tidak ada angka. Penawaran dihitung dari produk, jumlah agen, pelanggan aktif bulanan, kanal, dan add-on.
- Add-on yang disebut: kanal kustom, Qiscus CRM, Meta Ads Tracker. Pesan WhatsApp ditagih terpisah mengikuti tarif Meta.

**Kanal** (https://www.qiscus.com/id/omnichannel-chat, /whatsapp-broadcast)
- WhatsApp Business API, Instagram (DM dan komentar), TikTok (DM, komentar, chat TikTok Shop), Messenger, Telegram, LINE.
- Marketplace: Tokopedia, Shopee, Lazada.
- Live chat web, panggilan suara/video termasuk WhatsApp Call, telepon cloud PBX. Klaim 20+ kanal.
- Chat SDK untuk menanam chat di aplikasi sendiri (https://apps.qiscus.com/en).

**Inbox & kolaborasi tim** (/omnichannel-chat, /agent-copilot)
- Alokasi agen berdasarkan divisi dan beban chat saat ini.
- Kelompok agen per divisi, hak akses, pembatasan kanal per agen.
- Agent Copilot: perbaiki tata bahasa/nada, saran jawaban dari knowledge base dengan sumbernya, balasan mengikuti bahasa pelanggan, ringkasan sebelum pindah agen (masalah, yang sudah dicoba, yang belum selesai), template per topik.

**Otomasi & chatbot/AI** (/agentlabs, /agentlabs/voice)
- AgentLabs: klasifikasi niat, alur bisnis bertahap, latihan dari dokumen, persona AI, serah terima dengan riwayat.
- Perlindungan dari prompt injection.
- Query Sense: mengelompokkan pertanyaan berulang dan topik yang belum bisa dijawab AI.
- Dasbor AI: akurasi, waktu respons, skor keyakinan AI; log aktivitas untuk audit.
- AgentLabs Voice: agen suara AI untuk panggilan masuk; paham aksen Medan, Surabaya, Bandung, Jawa, Makassar; Inggris, Melayu, Singlish; bisa disela; verifikasi penelepon; membaca data sistem saat telepon; transfer ke manusia beserta transkrip.
- Jejak alat ("tool trace"): data mana yang dibaca AI saat menjawab.
- Dasbor suara: containment rate, latensi, biaya. Panggilan keluar AI bukan standar.

**Broadcast & kampanye** (/whatsapp-broadcast, /qiscus-shop, /customer-data-platform)
- Broadcast template resmi; carousel sampai 10 kartu; tombol CTA, Quick Reply, List Message.
- Marketing Message Optimization: prioritas ke penerima yang paling mungkin berinteraksi, manfaatkan sesi yang masih aktif untuk menekan biaya.
- Laporan terkirim, sampai, dibaca, dibalas, klik tombol.
- AI menjawab balasan broadcast dan menandai "hot lead".
- Drip campaign berisi produk; promo tertarget dari data sendiri.
- CDP: gabung data, profil, segmentasi, dukungan iklan tertarget. WhatsApp OTP sebagai produk tersendiri.

**CRM/pipeline penjualan** (/sales-crm)
- Satu klik dari chat membuat Lead, Contact, atau Contact + Opportunity; webhook sesi baru bisa membuatnya otomatis.
- Objek: Lead, Contact, Account, Opportunity, Task, Campaign.
- Banyak pipeline dengan tahap kustom (contoh halaman: 8 pipeline, 54 tahap).
- Produk pada deal dengan jumlah dan diskon, nilai deal dihitung ulang otomatis.
- Laporan beban per agen; berbagi per catatan (privat, semua, orang/grup tertentu); custom field wajib.
- Sinkron harian ke Google Sheets.

**Tiket & layanan** (/helpdesk-suite, /qiscus-survey)
- Portal: pelanggan mengirim tiket, cek status, baca artikel (Help Center bermerek).
- Rute otomatis, eskalasi berdasarkan waktu, otomasi berbasis tag, log aktivitas lengkap.
- SLA per kanal, prioritas, kategori; jam kerja menghentikan timer; peringatan sebelum pelanggaran.
- Knowledge base berbasis AI, ramah SEO, terhubung Google Analytics.
- Survei NPS/CSAT lintas kanal, pembuat survei, pengiriman otomatis berdasarkan aturan.

**Commerce/toko/pembayaran** (/qiscus-shop)
- Katalog, stok, pesanan; checkout di WhatsApp dan microsite; sinkron otomatis ke WhatsApp Catalog.
- Integrasi pembayaran dan kurir Indonesia; pemberitahuan status pesanan otomatis; survei CSAT setelah pembelian.

**Telepon** (/call-solution, /whatsapp-call)
- Cloud PBX di browser, telepon masuk/keluar dari dasbor chat, profil dan riwayat chat terbuka saat menelepon.
- Rekaman bisa diunduh, riwayat panggilan dengan catatan, status izin panggilan.
- Analitik: total panggilan, tingkat jawab, waktu penanganan rata-rata.
- WhatsApp Call masuk dan keluar lewat browser.

**Analitik** (/omnichannel-chat, /agentlabs)
- Volume percakapan, waktu respons pertama, kinerja agen; dasbor AI; dasbor telepon.

**Admin/keamanan/integrasi/mobile** (/sales-crm, /helpdesk-suite, https://apps.qiscus.com/en)
- ISO 27001, terdaftar Komdigi, Meta Business Solution Provider; akses per peran; histori siap audit.
- App Center (marketplace add-on), API, webhook, koleksi Postman.

**Tidak bisa dicek:** semua angka harga dan kuota; daftar 20+ kanal secara lengkap; aplikasi mobile tidak dijelaskan di halaman yang dibaca; "Robolabs" kini hanya muncul sebagai "Robolabs Chatbot" di App Center, sedangkan produk AI utamanya bernama AgentLabs.

---

## 3. Barantum

**Posisi:** CRM (sales, service, canvassing) + omnichannel + call center buatan Indonesia dengan harga per 3 pengguna yang terbuka.

**Harga (24 Des 2026, https://www.barantum.com/id/pricing; belum termasuk PPN, minimal 1 tahun)**
- CRM Sales Standard / Services Standard: Rp299.000/pengguna/bulan (min. 3). CRM Professional: Rp599.000/pengguna/bulan. Enterprise: penawaran.
- Omnichannel Standard: Rp897.000 per 3 pengguna/bulan, tambahan Rp299.000. Professional: Rp1.797.000 per 3 pengguna/bulan, tambahan Rp599.000. Enterprise: penawaran.
- Call Center: angka sama dengan Omnichannel.
- Akun kanal tambahan per bulan: WA/IG/Telegram/LINE/FB/TikTok Rp100.000; Google Review/Live Chat/Email Rp350.000; Tokopedia/Shopee Rp500.000.
- AI: mulai Rp50 per respons. Pesan WA: autentikasi dan utility Rp367, marketing Rp597, service Rp367 per percakapan/gelembung.
- Telepon: jalur serentak Rp625.000/bulan; konektor click-to-call Rp125.000/agen/bulan; penyimpanan rekaman Rp50.000/GB/bulan.
- Catatan: halaman produk /omnichannel-chat dan /call-center menulis angka yang sama sebagai "per user", berbeda dari halaman harga ("per 3 user").

**Kanal** (/id/pricing, /id/features)
- Standard: WhatsApp, Facebook, Instagram, Telegram, LINE, TikTok chat. Professional menambah email, Tokopedia, Shopee, live chat, Jira, Google Review, chat TikTok Shop.
- Multi-akun untuk WhatsApp, Instagram, Facebook, Telegram, TikTok, Shopee, Tokopedia.

**Inbox & kolaborasi tim** (/id/omnichannel-chat, /id/pricing)
- Pembagian chat round-robin atau berdasarkan tim dan keahlian.
- Riwayat percakapan yang tidak bisa dihapus agen; blokir spam; tag; FAQ internal; pesan terjadwal.
- Pelanggan aktif bulanan tak terbatas di semua paket omnichannel.

**Otomasi & chatbot/AI** (/id/features/ai-agent, /id/features)
- AI Agent: menjawab dari knowledge base, nada merek, kumpulkan nama/kebutuhan/anggaran, skor lead, serah terima, tindak lanjut otomatis, buat tiket otomatis.
- Chatbot AI Studio: buat dan uji bot tanpa developer.
- Balasan otomatis di luar jam kerja; workflow, persetujuan berjenjang (Enterprise untuk versi kustom).

**Broadcast & kampanye** (/id/features/whatsapp-broadcast)
- Impor kontak Excel atau dari CRM, segmen, personalisasi, format form/carousel/tombol/media, jadwal.
- Dasbor buka, klik, balasan. Pelacakan iklan CTA WhatsApp sampai ke CRM.
- Voice blast dan robo call sebagai kanal kampanye. Marketing automation untuk nurturing.

**CRM/pipeline penjualan** (/id/crm-sales, /id/crm-canvassing, /id/pricing)
- Pipeline visual, perkiraan nilai dan peluang closing, target per sales dan tim, modul produk.
- Penawaran harga (quotation) dengan revisi, persetujuan, tanda tangan elektronik di mobile.
- Canvassing: check-in/out GPS, bukti foto, verifikasi lokasi otomatis, rencana rute, mode offline, absensi GPS langsung.
- Manajemen proyek, jadwal perpanjangan klien, pelacakan sumber lead, lead scoring.

**Tiket & layanan** (/id/crm-services)
- Tiket otomatis dari semua kanal dan dari telepon; prioritas, kategori, aksi massal.
- SLA per kategori, eskalasi otomatis sebelum terlewat; survei CSAT dan NPS, penanda risiko churn.

**Commerce/toko/pembayaran** (/id/features)
- Katalog WhatsApp, carousel produk, formulir WhatsApp; FAQ AI Agent menyebut integrasi pembayaran dalam chat.

**Telepon** (/id/call-center, /id/features, /id/pricing)
- Softphone browser, IVR bertingkat, ACD, antrean dengan estimasi tunggu, voicemail, konferensi, ring group, paging.
- Predictive dialer, auto dialer, robo call, campaign call, voice blast.
- Rekaman, pemantauan langsung, penilaian panggilan, daftar hitam/putih, pop-up data pelanggan.

**Analitik** (/id/omnichannel-chat, /id/pricing)
- Waktu respons, resolusi, CSAT, volume chat; laporan kustom (5 di Professional); ekspor sekali klik.

**Admin/keamanan/integrasi/mobile** (https://www.barantum.com, /id/pricing)
- White label (logo, warna), opsi on-premise, middleware (Enterprise).
- ISO 27001, ISO 9001, PSE Komdigi, server di Indonesia, backup harian, log audit, bug bounty.
- Open API, webhook, konektor Jira; aplikasi iOS dan Android.
- Kalkulator publik: biaya broadcast, hemat AI vs CS manusia, tarif API WhatsApp per 1 Okt 2026.

**Tidak bisa dicek:** daftar baris fitur harga dibaca dalam bentuk ringkasan, bukan kata per kata; detail Chatbot AI Studio; "15+ kanal" diklaim tetapi tidak dirinci.

---

## 4. SleekFlow

**Posisi:** suite percakapan omnichannel regional Asia dengan agen AI (AgentFlow) dan otomasi kuat untuk e-commerce.

**Harga (24 Des 2026, https://sleekflow.io/en-id/pricing.md)**
- Pro: Rp2.000.000/bulan (Rp1.800.000 bila tahunan): 3 pengguna, 3.000 kredit AI, 50 flow aktif.
- Premium: Rp6.000.000/bulan (Rp5.400.000 bila tahunan): 10 pengguna, 15.000 kredit AI, 100 flow aktif.
- Enterprise: penawaran, 200 flow aktif.
- Kontak aktif bulanan (MAC): halaman bertentangan, Pro 1.000 atau 500; Premium 3.000 atau 1.000.
- Add-on: US$20 per 5.000 kredit AI; nomor WhatsApp tambahan Rp200.000/bulan. Coba gratis 7 hari.

**Kanal** (https://sleekflow.io/en-id/pricing.md, https://sleekflow.io)
- WhatsApp, Instagram, Messenger, TikTok (pesan, Messaging Ads, Instant Forms), Telegram, LINE, Viber, WeChat, SMS, email (Gmail, Outlook), telepon VoIP, live chat web. Kanal tak terbatas di semua paket.

**Inbox & kolaborasi tim** (https://sleekflow.io/inbox)
- Penugasan ke agen/tim, kolaborator tambahan per percakapan, catatan internal dan @mention.
- Pesan terjadwal, template FAQ, asisten tulis AI, balasan pintar, ringkasan pintar.
- Komentar dan balasan story Instagram masuk ke inbox.
- Aplikasi iOS dan Android untuk inbox dan broadcast.

**Otomasi & chatbot/AI** (https://sleekflow.io/flow-builder, https://sleekflow.io/agentflow)
- Flow Builder: pemicu pesan, form, webhook, perubahan data, broadcast selesai, keranjang ditinggal, ulang tahun.
- Percabangan, jeda sampai waktu tertentu, pesan timeout, variabel, permintaan HTTP.
- Log per eksekusi dan analitik per simpul (node); templat siap pakai.
- AgentFlow: merayapi situs dan dokumen menjadi artikel yang bisa disunting; menampilkan sumber, langkah playbook, dan tafsir niat untuk setiap jawaban.
- Umpan balik manusia menjadi memori; usulan perbaikan pengetahuan/playbook menunggu persetujuan.
- AI membuat integrasi API dari uraian pengguna atau berkas Swagger.
- Copilot Agent dan Outbound Agent berstatus "segera".

**Broadcast & kampanye** (https://sleekflow.io/broadcast-campaign)
- Broadcast di 7 aplikasi: WhatsApp, Messenger, WeChat, Telegram, SMS, Viber, LINE.
- Segmen perilaku (pembelian/balasan terakhir), kupon kode unik, drip campaign.
- Aturan setelah broadcast: tugaskan ke pemilik kontak, ubah field, kirim webhook. Ekspor CSV.

**CRM/pipeline penjualan** (https://sleekflow.io/social-crm, halaman harga)
- Lifecycle dengan kanban dan perpindahan tahap oleh AI; lead scoring.
- Objek kustom (booking, pesanan, acara) yang ditautkan ke kontak; daftar kontak dinamis.
- Impor CSV/API; profil otomatis dari iklan, link, QR, widget.

**Tiket & layanan** (https://sleekflow.io/ticketing; mulai Premium)
- Ubah chat panjang menjadi tiket; penugasan berdasarkan urgensi, keahlian, ketersediaan, beban; tenggat.
- CSAT otomatis setelah selesai; tingkat selesai pada kontak pertama; tipe tiket kustom.

**Commerce/toko/pembayaran** (https://sleekflow.io/payment-links, https://sleekflow.io/live-chat)
- Katalog Shopify, kustom, dan WhatsApp; keranjang dan diskon dalam chat; link bayar Stripe/Shopify; refund; pantau status bayar.
- Dasbor omzet dari link bayar dalam chat dan peringkat agen penghasil omzet.
- Widget web AI: sapaan proaktif menurut halaman dan lama kunjungan, 3 tombol saran buatan AI, panel rekomendasi produk, pindah dari web chat ke aplikasi pesan.

**Telepon** (https://sleekflow.io/solutions/voip-calls)
- Telepon di web dan aplikasi mobile, ringkasan dan transkrip AI, rekaman, rute, transfer; semua masuk linimasa pelanggan.
- Belum ada (dinyatakan halaman): IVR, voicemail, antrean, SIP sendiri, WhatsApp Calling. Indonesia masih dalam rencana.

**Analitik** (https://sleekflow.io/analytics, https://sleekflow.io/cx-intelligence)
- Corong konversi kustom, atribusi sumber lead, waktu balas dihitung menurut jam kerja.
- CX Intelligence (add-on): topik yang sedang naik, topik kustom dengan bahasa biasa, skor CSAT AI untuk 100% percakapan di 5 faktor, pelacakan penyebutan pesaing, pelanggan berisiko, "Ask AI" untuk membuat grafik.

**Admin/keamanan/integrasi/mobile** (https://sleekflow.io/data-security, halaman harga)
- Peran kustom, akses per tim, daftar IP yang diizinkan, penyamaran data pribadi (Enterprise), banyak workspace.
- ISO 27001, ISO 42001, GDPR, SOC 2 Type II (klaim).
- Shopify, VTEX, HubSpot, Zoho, Salesforce, Google Sheets, Facebook Lead Ads, Zapier, Make, Meta Conversions API, REST API.

**Tidak bisa dicek:** harga add-on MAC, kursi, CX Intelligence; angka MAC yang benar. Halaman yang dibaca tidak menyebut Shopee/Tokopedia atau QRIS.

---

## 5. Kommo (dulu amoCRM)

**Posisi:** CRM berbasis percakapan untuk tim sales kecil–menengah; antarmuka tersedia dalam Bahasa Indonesia.

**Harga (24 Des 2026, https://kommo.com/pricing)**
- Base US$25, Advanced US$35, Pro US$45 per pengguna/bulan; Enterprise penawaran. Minimal bayar 6 bulan. Coba gratis 14 hari.
- Kredit AI per pengguna/bulan: 750 / 1.250 / 2.250. Lead aktif per kursi: 2.500 / 5.000 / 10.000.
- Agen AI: Advanced sampai 3, Pro sampai 50. Nomor WhatsApp: 1 / 3 (+1 per pengguna tambahan) / tak terbatas.
- Halaman bantuan menyebut Base dan Advanced punya harga regional sejak 1 Sep 2026, tanpa angka.

**Kanal** (https://www.kommo.com/unified-inbox/, /pricing)
- WhatsApp API, Instagram, Messenger, TikTok, Telegram, live chat, email dua arah, SMS/VoIP lewat integrasi.

**Inbox & kolaborasi tim** (/unified-inbox/, /product-overview/)
- Tampilan inbox pilihan dan filter favorit tersimpan; template dengan data klien, media, tombol.
- Chat tim privat, grup, dan di dalam profil klien, dengan mention.
- AI: ringkasan, penulis dengan pilihan nada, saran balasan, saran tugas, deteksi pertanyaan pelanggan yang belum dijawab.

**Otomasi & chatbot/AI** (/salesbot/, /ai/ai-agent/, /ai/ai-copilot/)
- Salesbot tanpa kode: dijalankan jadwal atau perilaku klien, isi data, pindah tahap, buat tugas.
- Beberapa agen AI per peran (sales, dukungan, tindak lanjut) dari satu dasbor.
- AI mengisi kartu lead, memindah tahap, menugaskan tugas, mengirim link bayar, mengganti bahasa otomatis, memahami pesan suara.
- Copilot: cari data lead yang kosong dan sarankan isiannya; buat lead/catatan dari perintah teks.

**Broadcast & kampanye** (/whatsapp/whatsapp-broadcast/, /instagram/, /pricing)
- Broadcast WhatsApp tersegmentasi dengan tag otomatis dari jawaban; Flows, carousel, list, tombol.
- Instagram: komentar → DM, follow → DM, balas mention story, pemicu kata kunci, cek status pengikut.
- Segmen dinamis yang disinkronkan ke Facebook Ads dan Google Ads; pelacakan ROI kampanye.

**CRM/pipeline penjualan** (/crm-pipeline/, https://support.kommo.com/docs/kommo-subscription-plans-overview)
- Sampai 50 pipeline yang bisa saling mengalirkan lead; tampilan pipeline, daftar, inbox.
- Field wajib per tahap, lead scoring, analisis menang-kalah, pembuat dokumen, pemindai kartu nama, formulir web.

**Tiket & layanan**
- Tidak ditemukan modul tiket/SLA pelanggan di halaman yang dibaca; NPS lewat bot disebut di halaman harga.

**Commerce/toko/pembayaran & booking** (https://www.kommo.com/booking/)
- Halaman booking dengan link yang bisa dibagikan; pilih layanan dan staf; sinkron Google Calendar; jadwal ulang/batal sendiri.
- Pengingat, tindak lanjut setelah kunjungan, dan link pembayaran otomatis; booking menempel ke profil lead.
- Agen AI mendeteksi niat booking di chat dan menawarkan slot kosong.

**Telepon** (/pricing)
- Pencatatan dan rekaman panggilan serta rute lewat integrasi.

**Analitik** (https://www.kommo.com/ai/ai-analyst/)
- AI Analyst: tanya data CRM dengan bahasa biasa, jawab dengan tabel dan grafik; lead macet; ROI per sumber; kinerja tim.
- Dasbor kustom, UTM, Meta CAPI, TikTok Events API, Google Analytics.

**Admin/keamanan/integrasi/mobile** (/pricing, halaman bantuan)
- Izin per field, tim, daftar IP, log aktivitas, backup harian/terjadwal, SSO (Enterprise), 2FA, passkey.
- 100+ integrasi marketplace, REST API, WebSDK, webhook; Android dan iOS.
- Alat gratis: pembuat link WA, QR, kalkulator harga WA.

**Tidak bisa dicek:** centang per paket di tabel harga (dipetakan dari halaman bantuan); harga paket kredit AI tambahan; harga rupiah.

---

## 6. Cekat.ai

**Posisi:** agen AI penjualan omnichannel + CRM + pelacakan iklan, dari iklan pertama sampai pembayaran dalam chat.

**Harga (24 Des 2026)**
- https://cekat.ai/en/pricing: Starter US$156/bulan (1.000 MAU, 5.000 kredit AI, 3 kursi); Pro US$379 (3.000 MAU, 15.000 kredit, 5 kursi); Business US$579 (3 WABA, 10.000 MAU, 50.000 kredit, 7 kursi, plus Flow, Follow-up, Ticketing); Custom. Diskon 5/10/20% untuk 3/6/12 bulan. Coba gratis 14 hari.
- https://cekat.ai/v2/crm (paket CRM): Rp1 juta / Rp2 juta / Rp3 juta / Rp5 juta per bulan untuk 10.000 / 50.000 / 100.000 / tak terbatas kontak, 3 agen. Tidak jelas apakah halaman ini masih berlaku.
- Promo: kredit AI tak terbatas dengan garansi uang kembali 90 hari (sampai 31 Des 2026).

**Kanal** (https://cekat.ai/en/integrations)
- WhatsApp API (termasuk Coexistence), Instagram dan TikTok (DM + komentar), Messenger, Telegram (pribadi + grup), live chat web, email, Channel API untuk kanal sendiri.

**Inbox & kolaborasi tim** (https://cekat.ai/en/chat)
- Tampilan ditugaskan/belum/selesai/belum dibaca, label, catatan privat, ringkasan AI, balasan cepat.
- Pembagian porsi chat antara AI dan manusia yang bisa digeser, dengan jadwal (AI malam, tim siang).

**Otomasi & chatbot/AI** (/en/chat, /en/automation, /en/features)
- AI paham bahasa gaul dan salah ketik, banyak bahasa, transkrip voice note, mengenali produk dari foto lalu memberi harga dan stok.
- Jawaban hanya dari knowledge base dengan pemeriksaan jawaban dan pagar pengaman; serah terima ke anggota tim tertentu.
- Aksi: cek stok, ongkir, toko terdekat + jam buka, buat pesanan, tahan barang, booking.
- Function calling ke API sendiri; umpan balik dan evaluasi jawaban AI.
- Workflow visual: jadwal, kata kunci, perubahan data; jika/selain itu; tunggu; riwayat eksekusi.
- Tindak lanjut per produk dengan jadwal sendiri (mis. hari ke-30, ke-60) untuk pembelian ulang.
- Cekat MCP: tanya data Cekat dari ChatGPT, Claude, Cursor, Codex (https://docs.cekat.ai/).

**Broadcast & kampanye** (https://cekat.ai/en/broadcast, /en/marketing)
- Segmen berdasarkan aktivitas/pembelian/event; status sampai "dibalas agen" dan "tombol diklik"; omzet per kampanye.
- Trackr: atribusi per iklan, kreator, link, dan QR; sambungan Meta, TikTok, Google Ads; kirim tahap pipeline ke Meta CAPI; lookalike dari pembeli nyata.
- Pembuat link UTM dan wa.me terlacak.

**CRM/pipeline penjualan** (https://cekat.ai/en/crm, /v2/crm)
- Setiap chat menjadi deal; banyak papan (sales, rekrutmen, proyek); tampilan tabel, kanban, kalender, Gantt.
- Linimasa kontak dari klik iklan sampai pesanan; hierarki manajer–bawahan; berbagi data antarrekan bisa dimatikan.

**Tiket & layanan** (/en/features, https://docs.cekat.ai/)
- Papan tiket dan templat; keluhan menjadi tiket otomatis; CSAT (muncul di tabel harga).

**Commerce/toko/pembayaran** (/en/order, https://cekat.ai/en/features/shipping-cost-automation)
- Pesanan dari chat, ongkir asli lewat API kurir, total dihitung otomatis, QR pembayaran dikirim di chat dan status lunas terisi.
- Pengingat bayar otomatis; produk dan penarikan dana (docs).

**Telepon** (https://cekat.ai/en/features/whatsapp-call-ai-summary)
- Panggilan WhatsApp di dalam platform, ringkasan AI, poin penting (harga, keberatan, langkah berikut), saran tindakan; agen AI chat tahu isi panggilan terakhir.

**Analitik** (https://cekat.ai/en/analytics)
- Dasbor pin, corong, tren event, peta perjalanan pelanggan, segmentasi tersimpan, ROAS, biaya per lead.

**Admin/keamanan/integrasi/mobile** (https://cekat.ai, https://docs.cekat.ai/)
- ISO 27001, ISO 9001, UU PDP (klaim); peran Admin/Basic; Open API, webhook, Google Sheets, halaman status; Android dan iOS.

**Tidak bisa dicek:** centang fitur per paket di tabel harga (kosong di teks); harga kursi tambahan; harga rupiah paket utama.

---

## 7. Halosis

**Posisi:** WhatsApp marketing + chat commerce untuk UMKM dan ritel.

**Harga (24 Des 2026, https://www.halosis.co.id/harga; per bulan, min. 6 bulan, belum PPN 11%)**
- Standard Rp850.000; Lead Gen Rp1.000.000; Premium Rp1.500.000; Deluxe Rp3.000.000; Pro Rp5.000.000; Enterprise penawaran. Kuota 3–20 pengguna, 2.500–20.000 kontak, 250–1.500 produk, 1–10 lokasi.

**Fitur** (sumber: /harga, /omnichannel-crm, /whatsapp-ai-automation, /whatsapp-marketing)
- Kanal: WhatsApp; Instagram, Messenger, Email mulai Premium; halaman fitur juga menyebut TikTok dan Google Business Profile.
- Inbox: banyak admin satu nomor, label, penugasan agen otomatis (Deluxe ke atas), laporan kinerja agen real-time.
- Otomasi: chatbot AI, FAQ, WhatsApp Flows (Deluxe ke atas), label otomatis.
- Broadcast: langsung/terjadwal, template berkategori, laporan terkirim–dibuka–dibaca, pelacakan Click-to-WhatsApp dan ringkasan kampanye.
- Commerce: katalog, keranjang, checkout di WhatsApp, QRIS dan virtual account, pilihan kurir dengan ongkir, lacak paket, pengingat bayar; toko multi-lokasi; domain sendiri.
- API: WhatsApp API (+Rp30/hit) dan SMS API. Aplikasi "Halosis Seller" Android/iOS.

**Tidak bisa dicek:** detail pipeline CRM dan tiket (tidak dijelaskan di halaman).

## 8. Kirim.chat

**Posisi:** omnichannel WhatsApp resmi berharga sangat murah untuk UMKM dan developer.

**Harga (24 Des 2026, https://kirim.chat)**
- Basic Rp25.000, Lite Rp49.000, Pro Rp99.000 per bulan. Lite: chatbot AI, 5 dokumen, 5 anggota, riwayat 90 hari. Pro: 10 knowledge base, 10 anggota, AI membaca gambar, riwayat tak terbatas, media 2 GB. Tanpa margin atas biaya Meta (klaim).

**Fitur** (https://kirim.chat)
- Kanal: WhatsApp API, Instagram DM, Messenger; WhatsApp Coexistence (satu nomor di aplikasi dan API).
- Inbox terpadu, profil lintas kanal, tag, segmen, balasan cepat, multi-agen.
- Template, tombol, list, carousel, broadcast.
- Integrasi n8n, API, webhook; kalkulator biaya.
- Panduan tarif 2026 (https://kirim.chat/panduan-harga-whatsapp-2026): sejak 1 Okt 2026 tiap nomor dapat 1.000 pesan service gratis/bulan, lebihnya ±Rp357; marketing ±Rp586; jendela gratis 72 jam dari Click-to-WhatsApp. **Penting untuk modul biaya aplikasi; cocokkan dengan kartu tarif Meta.**

**Tidak bisa dicek:** pipeline, tiket, dan analitik tidak disebut.

## 9. OCA Indonesia (Telkom)

**Posisi:** paket komunikasi omnichannel BUMN: chatbot, inbox/CRM, broadcast, API, pemantau kebocoran email.

**Harga (24 Des 2026, https://ocaindonesia.co.id/pricing)**
- Silver, Gold, Platinum tanpa angka ("Fleksibel"). Gold 3 juta token AI+, Platinum 5 juta token AI+ dan API untuk Agentic AI. Coba gratis 14 hari; ada versi Lite.

**Fitur** (sumber: /product/interaction, /product/blast, /product/ai, /pricing)
- Kanal: WhatsApp, Instagram DM, Facebook (komentar + Messenger), Telegram, email, TikTok & Tokopedia Seller, live chat, cloud call, SMS, pesan suara interaktif.
- Inbox: distribusi berdasarkan keahlian, tiket, knowledge base, ringkasan dan saran balasan AI, wallboard, survei otomatis.
- Chatbot: hibrida aturan + AI generatif, kanvas seret-lepas, riwayat versi bot, validasi jawaban, variabel, lokasi toko terdekat, jam operasional, analisis sentimen dan topik, laporan pemakaian token.
- Blast: SMS, email, IVR, WhatsApp, push; kirim ulang otomatis lewat kanal lain bila gagal; pengingat berulang (jatuh tempo tagihan); pantau sisa kuota.
- Breach Checker: pantau kebocoran alamat email.

**Tidak bisa dicek:** harga; pemetaan fitur ke paket (tabel berupa gambar).

## 10. Pancake (pancake.id)

**Posisi:** pengelola chat dan komentar untuk penjual online, menyatu dengan POS, toko web, bot, dan pembukuan.

**Harga (24 Des 2026, https://pancake.id/pricing):** paket Small/Standard/Business tampil "0 đ", jadi harga tidak terbaca. Coba gratis 14 hari.

**Fitur** (sumber: https://pancake.id/features, /pricing, https://docs.pancake.vn/bahasa-indonesia-baru/1.-quan-ly-binh-luan-tin-nhan, https://apps.apple.com/app/id6443717170)
- Komentar: suka, sembunyikan, hapus, balas privat; komentar tetap terbaca walau dihapus di Facebook.
- Mode multi-halaman dalam satu layar, tag, tugas otomatis, belum dibaca.
- Panel pelanggan: jumlah laporan buruk, jumlah halaman yang memblokir, jumlah pesanan sukses.
- Deteksi otomatis nomor telepon dan alamat; buat pesanan dari layar chat; optimasi iklan dari event konversi.
- POS: stok, retur, laba, 5 produk dan 5 karyawan teratas, bandingkan ongkir kurir (daftar kurir Vietnam), TikTok Shop, WooCommerce.
- Ekosistem: Webcake (landing page), Botcake (bot), Pancake Work (tim), Fintab (pembukuan), CRM. Integrasi call center dengan rekaman.

**Tidak bisa dicek:** harga; kontradiksi: halaman fitur menulis WhatsApp, Messenger, TikTok "segera", sedangkan halaman harga dan docs menyebut WhatsApp sudah ada; dukungan kurir Indonesia.

## 11. Sociomile (Ivosights)

**Posisi:** helpdesk omnichannel untuk contact center. **Harga:** tidak ditemukan di halaman yang dibaca (24 Des 2026).

**Fitur** (https://ivosights.com/sociomile-feature/english, https://sociomile.net/features)
- Kanal: telepon, Facebook, Messenger, WhatsApp, email, Instagram, LINE, Telegram, YouTube, live chat, Twitter/X, ulasan Play Store, SMS.
- Pencegah tabrakan agen (kunci tiket saat dibuka agen lain), catat waktu per tiket, tandai spam otomatis, portal per produk.
- SLA menurut jam kerja, dasbor supervisor, log aktivitas, ekspor, tren volume.

**Tidak bisa dicek:** harga, fitur AI.

## 12. Gateway WhatsApp: Fonnte dan Wablas

**Fonnte** (24 Des 2026, https://fonnte.com): gateway **tidak resmi** berbasis WhatsApp Web. Gratis (1.000 pesan) sampai Ultra Rp355.000/bulan (tak terbatas + lampiran).
- Broadcast, jadwal, pesan berulang, variabel, CSV, tindak lanjut, jeda acak, perangkat acak, grup.
- Autoreply kata kunci, formulir bertahap ("submission"), autoreply dari spreadsheet, webhook, API.
- Integrasi Google Form, Contact Form 7, WooCommerce, Elementor.

**Wablas** (24 Des 2026, https://wablas.com/pricing, https://wablas.com): Nano Rp22.000 sampai Enterprise Rp139.000/bulan; 4–12 agen; riwayat 2–5 hari.
- Broadcast banyak nomor, jeda kirim, filter kata terlarang, cek nomor terdaftar WA, rotator CS, jam kerja per agen, ambil kontak grup.
- Mendukung juga WhatsApp Cloud API resmi.
- Toko (pesanan, produk, ongkir), pantau mutasi bank, buku kas, integrasi OpenSID, bot Al-Qur'an.
- **Catatan risiko:** pengiriman lewat WhatsApp Web berisiko diblokir; kedua halaman sendiri menyinggung risiko blokir. Sebaiknya aplikasi kita memakai API resmi sebagai jalur utama.

## 13. Singkat: Kata.ai, Botika, Jatis Mobile, MTARGET, Everpro Chat

- **Kata.ai** (https://kata.ai): kini berposisi "Enterprise AI OS" (Frontera: Agents, Systems, Blueprint, Governance) untuk bank, telko, ritel; studi kasus loyalti Alfamart dan asisten Pegadaian. Harga dan rincian modul tidak dicantumkan.
- **Botika** (https://botika.online): Voicebot AI, avatar manusia digital, Omnibotika (inbox WA/IG), chatbot, text-to-speech, speech-to-text, LLM bahasa lokal. Harga tidak dicantumkan.
- **Jatis Mobile** (https://jatismobile.com, /use-case-omnichannel-contact-centre/): WhatsApp API, SMS, email, Coster (omnichannel), Jessie, BerandaToko; distribusi tiket round robin, manual/klaim sendiri, atau per divisi dari menu bot; OTP dan struk elektronik WhatsApp. Harga tidak dicantumkan. (ADA tidak ditelusuri; dipilih Jatis.)
- **MTARGET** (https://mtarget.co/pricing): email marketing, uji A/B, landing page, formulir online, otomasi, token AI "DIA". Gratis 1.000 email/500 kontak; harga berbayar tampil "IDR0k".
- **Everpro Chat** (https://apps.apple.com/id/app/everpro-chat/id6474119088): broadcast API resmi, distribusi pesan ke CS, Smart Reply, chatbot, balasan cepat, label. Situs everpro.id tidak terbaca.

**Tidak bisa dicek:** everpro.id (batas kunjungan alat pengambil, dua kali dicoba); docs.balesotomatis.id (dialihkan ke halaman internal GitBook, tidak diteruskan); situs "Balesin" tidak ditemukan lewat pencarian. Lark tidak dibahas karena bukan omnichannel CRM Indonesia.

---

## Fitur khas yang jarang

Layak ditiru; urutan menurut perkiraan nilai untuk pasar Indonesia (penilaian peneliti, bukan klaim sumber).

1. **Checkout penuh dalam chat**: katalog → keranjang → ongkir kurir asli → QRIS/VA → resi (Qontak, Halosis, Cekat, Qiscus).
2. **Verifikasi bukti transfer oleh AI** lalu ubah status pesanan (Qontak).
3. **Inbox 5 marketplace** dengan widget produk/pesanan/voucher (Qontak).
4. **AI mengenali produk dari foto pelanggan** dan memahami voice note serta bahasa gaul (Cekat).
5. **Porsi chat AI vs manusia yang bisa digeser**, dengan jadwal siang/malam (Cekat).
6. **Atribusi iklan → chat → bayar**, termasuk per kreator/QR, dan tahap pipeline dikirim ke Meta CAPI (Cekat, Qontak).
7. **Loyalti poin, tier, hadiah** yang mendaftar lewat WhatsApp OTP (Qontak).
8. **GPS sales lapangan** offline, geofence, foto bukti, rute, tanda tangan (Qontak, Barantum).
9. **QA otomatis 100% percakapan** dan skor CSAT oleh AI (SleekFlow, Qontak).
10. **Agen suara AI paham aksen daerah** dan bisa disela (Qiscus).
11. **Jejak alasan AI**: sumber artikel, langkah, data yang dibaca (SleekFlow, Qiscus).
12. **Daftar pertanyaan yang gagal dijawab AI** untuk melengkapi knowledge base (Qiscus Query Sense, Qontak, Kommo).
13. **Tanya data CRM dengan bahasa biasa** → tabel/grafik (Kommo AI Analyst, SleekFlow Ask AI).
14. **Server MCP** agar ChatGPT/Claude bisa membaca data CRM (Cekat).
15. **Modul booking** terhubung lead, kalender, dan pembayaran (Kommo).
16. **Kirim ulang otomatis lewat kanal lain** bila broadcast gagal (OCA).
17. **Tindak lanjut pembelian ulang per produk** dengan jadwal sendiri (Cekat).
18. **Reputasi pembeli** (jumlah laporan buruk, pesanan sukses) untuk menyaring COD (Pancake).
19. **Deteksi otomatis nomor HP dan alamat** dari chat (Pancake).
20. **Predictive dialer, robo call, voice blast** (Barantum).
21. **Penyamaran data pribadi** dan daftar IP yang diizinkan (SleekFlow).
22. **Riwayat versi chatbot** dan validasi jawaban (OCA); **analitik per simpul flow** (SleekFlow).
23. **White label dan on-premise** (Barantum).
24. **Pencegah tabrakan agen** dan pencatatan waktu tiket; ulasan Play Store/Google Review sebagai kanal (Sociomile, Barantum).
25. **Kalkulator biaya WhatsApp** (Barantum menyebut tarif baru 1 Okt 2026; juga Kirim.chat, SleekFlow, Kommo).
26. **Mutasi bank dan buku kas** di aplikasi chat (Wablas).

**Celah pasar yang terlihat dari halaman yang dibaca:** tidak ada satu produk pun yang menyebut semuanya sekaligus: marketplace lokal, checkout QRIS, tiket + SLA, call center, loyalti, booking, dan atribusi iklan. Qontak paling dekat, tetapi beberapa di antaranya dijual sebagai add-on. Kesimpulan ini terbatas pada halaman yang dibaca.
