import CoreLocation
import PhotosUI
import SwiftUI

struct LayarBeranda: View {
    @EnvironmentObject var akun: Akun
    @State private var putar = 0
    var body: some View {
        Isi(jalur: "beranda", tiap: 30, putar: $putar) { (b: Beranda) in
            ScrollView {
                VStack(alignment: .leading, spacing: 14) {
                    HStack { Text("Halo, \(b.user.name)").foregroundStyle(.secondary); Spacer(); if b.workspace.demo == true { Lencana(teks: "Ruang demo", demo: true) } }
                    LazyVGrid(columns: [GridItem(.flexible(), spacing: 12), GridItem(.flexible())], spacing: 12) {
                        ForEach(b.cards, id: \.self) { k in VStack(alignment: .leading, spacing: 4) { Text(k.label).font(.footnote).foregroundStyle(.secondary); Text(k.value).font(.title2.bold()).minimumScaleFactor(0.6).lineLimit(1) }.frame(maxWidth: .infinity, minHeight: 62, alignment: .leading).padding(14).background(Color(.secondarySystemGroupedBackground), in: RoundedRectangle(cornerRadius: 14)) }
                    }
                    Text("Tugas berikutnya").font(.headline).padding(.top, 6)
                    if b.tasks.isEmpty { Text("Tidak ada tugas yang menunggu.").foregroundStyle(.secondary) }
                    ForEach(b.tasks) { t in BarisTugas(t: t) { putar += 1 }.padding(12).background(Color(.secondarySystemGroupedBackground), in: RoundedRectangle(cornerRadius: 12)) }
                    Merek().padding(.top, 12)
                }.padding(16)
            }.background(Color(.systemGroupedBackground))
        }
        .navigationTitle(akun.sesi?.workspace.name ?? "Beranda")
        .toolbar { NavigationLink { LayarKabar() } label: { Image(systemName: "bell") }.accessibilityLabel("Kabar") }
    }
}

struct LayarKabar: View {
    @EnvironmentObject var akun: Akun
    @State private var putar = 0
    var body: some View {
        Isi(jalur: "kabar", putar: $putar) { (d: DaftarKabar) in
            List(d.items) { k in
                let isi = VStack(alignment: .leading, spacing: 3) { Text(k.title).fontWeight(k.read == true ? .regular : .bold); if let b = k.body { Text(b).font(.subheadline).foregroundStyle(.secondary) }; Text(k.at ?? "").font(.caption).foregroundStyle(.tertiary) }
                if let c = k.conversation { NavigationLink { LayarChat(id: c, nama: "Percakapan") } label: { isi } } else { isi }
            }.overlay { if d.items.isEmpty { ContentUnavailableView("Belum ada kabar", systemImage: "bell") } }
        }.navigationTitle("Kabar").toolbar { Button("Tandai dibaca") { Task { try? await akun.lakukan("kabar/baca"); putar += 1 } } }
    }
}

struct LayarInbox: View {
    @State private var tampil = "open"
    @State private var cari = ""
    @State private var putar = 0
    private let saring = [("open", "Terbuka"), ("mine", "Milik saya"), ("unassigned", "Belum diambil"), ("bot", "Dijawab bot"), ("resolved", "Selesai")]
    var body: some View {
        Isi(jalur: "inbox", q: ["view": tampil, "q": cari], tiap: 8, putar: $putar) { (d: DaftarChat) in
            List(d.items) { c in
                NavigationLink { LayarChat(id: c.id, nama: c.name) } label: {
                    HStack(alignment: .top, spacing: 12) {
                        Avatar(nama: c.name, hue: c.hue)
                        VStack(alignment: .leading, spacing: 4) {
                            HStack { Text(c.name).fontWeight((c.unread ?? 0) > 0 ? .bold : .medium).lineLimit(1); Spacer(); Text(c.at ?? "").font(.caption).foregroundStyle(.secondary) }
                            Text((c.out == true ? "Anda: " : "") + (c.preview ?? "")).font(.subheadline).foregroundStyle(.secondary).lineLimit(1)
                            HStack(spacing: 6) { Lencana(teks: c.channel ?? ""); if c.demo == true { Lencana(teks: "Demo", demo: true) }; if c.bot == true { Lencana(teks: "Bot") }; Spacer(); if let n = c.unread, n > 0 { Text("\(n)").font(.caption2.bold()).foregroundStyle(.white).padding(.horizontal, 6).padding(.vertical, 2).background(Color.accentColor, in: Capsule()) } }
                        }
                    }
                }.accessibilityIdentifier("chat")
            }.listStyle(.plain).overlay { if d.items.isEmpty { ContentUnavailableView("Tidak ada percakapan", systemImage: "bubble.left") } }
        }
        .navigationTitle("Inbox").searchable(text: $cari, prompt: "Cari nama atau isi chat")
        .toolbar { Menu { Picker("Tampilkan", selection: $tampil) { ForEach(saring, id: \.0) { Text($0.1).tag($0.0) } } } label: { Image(systemName: "line.3.horizontal.decrease.circle") }.accessibilityLabel("Saring") }
    }
}

struct LayarChat: View {
    @EnvironmentObject var akun: Akun
    @Environment(\.dismiss) private var tutup
    var id: Int; var nama: String
    @State private var pesan: [Pesan] = []
    @State private var c: IsiChat?
    @State private var teks = ""
    @State private var catatan = false
    @State private var sibuk = false
    @State private var galat: String?
    @State private var foto: PhotosPickerItem?
    @State private var file: UnggahFile?

    var body: some View {
        ScrollViewReader { gulir in
            ScrollView { LazyVStack(spacing: 8) { ForEach(Array(pesan.enumerated()), id: \.element.id) { i, p in
                if i == 0 || pesan[i - 1].day != p.day { Text(p.day ?? "").font(.caption).foregroundStyle(.secondary).padding(.vertical, 6) }
                Gelembung(p: p).id(p.id)
            } }.padding(12) }
            .onChange(of: pesan.last?.id) { _, n in if let n { withAnimation { gulir.scrollTo(n, anchor: .bottom) } } }
        }
        .safeAreaInset(edge: .bottom) {
            VStack(spacing: 8) {
                HStack { Picker("Jenis", selection: $catatan) { Text("Balas").tag(false); Text("Catatan internal").tag(true) }.pickerStyle(.segmented).frame(maxWidth: 260); Spacer(); if let f = file { Button("Hapus \(f.name?.prefix(12) ?? "foto")") { file = nil }.font(.caption) } }
                HStack(alignment: .bottom) {
                    PhotosPicker(selection: $foto, matching: .images) { Image(systemName: "paperclip") }.accessibilityLabel("Lampirkan foto")
                    TextField(catatan ? "Hanya dibaca tim" : "Tulis balasan", text: $teks, axis: .vertical).lineLimit(1...5).textFieldStyle(.roundedBorder).accessibilityIdentifier("balasan")
                    if teks.isEmpty && file == nil { Button { Task { await saran() } } label: { Image(systemName: "sparkles") }.accessibilityLabel("Saran balasan AI") }
                    else { Button { Task { await kirim() } } label: { Image(systemName: "arrow.up.circle.fill").font(.title2) }.disabled(sibuk).accessibilityIdentifier("kirim") }
                }
            }.padding(10).background(.bar)
        }
        .navigationTitle(c?.name ?? nama).navigationBarTitleDisplayMode(.inline)
        .toolbar {
            if c?.demo == true { ToolbarItem { Lencana(teks: "Demo", demo: true) } }
            ToolbarItem { Menu {
                if c?.assignee_id != akun.sesi?.user.id { Button("Ambil percakapan ini") { aksi("assign", akun.sesi?.user.id) } }
                if c?.bot == true { Button("Hentikan bot") { aksi("bot", 0) } }
                if c?.status == "resolved" { Button("Buka lagi") { aksi("reopen", nil) } } else { Button("Tandai selesai") { aksi("resolve", nil); tutup() } }
            } label: { Image(systemName: "ellipsis.circle") }.accessibilityLabel("Menu") }
        }
        .galat($galat)
        .task { while !Task.isCancelled { await segarkan(); try? await Task.sleep(for: .seconds(4)) } }
        .onChange(of: foto) { _, f in guard let f else { return }; Task { do { if let d = try await f.loadTransferable(type: Data.self), let j = UIImage(data: d)?.jpegData(compressionQuality: 0.85) { file = try await akun.unggah(j, nama: "foto.jpg", mime: "image/jpeg") } } catch { galat = error.localizedDescription }; foto = nil } }
    }

    private func segarkan() async { do { let d: LayarChatData = try await akun.ambil("inbox/\(id)"); pesan = gabung(pesan, d.messages); c = d.c ?? c } catch is CancellationError {} catch { if pesan.isEmpty { galat = error.localizedDescription } } }
    private func aksi(_ jenis: String, _ nilai: Any?) { Task { do { try await akun.lakukan("inbox/\(id)/aksi", ["type": jenis, "value": nilai]); await segarkan() } catch { galat = error.localizedDescription } } }
    private func saran() async { do { let s: Saran = try await akun.kirim("inbox/\(id)/bantu", ["kind": "suggest"]); teks = s.text ?? ""; if teks.isEmpty { galat = "Belum ada saran untuk pesan ini." } } catch { galat = error.localizedDescription } }
    private func kirim() async {
        sibuk = true
        do {
            let r: HasilKirim = try await akun.kirim("inbox/\(id)/pesan", ["mode": catatan ? "note" : "reply", "body": teks, "attachments": file.map { [["path": $0.path, "name": $0.name ?? "foto.jpg"]] }])
            pesan = gabung(pesan, r.messages); teks = ""; file = nil
        } catch { galat = error.localizedDescription }
        sibuk = false
    }
}

struct Gelembung: View {
    var p: Pesan
    var body: some View {
        if p.dir == "system" { Text("\(p.text ?? "") \(p.at ?? "")").font(.caption).foregroundStyle(.secondary).multilineTextAlignment(.center) }
        else {
            HStack {
                if p.dir != "in" { Spacer(minLength: 50) }
                VStack(alignment: .leading, spacing: 4) {
                    if p.dir != "in", let w = p.who { Text(p.dir == "note" ? "Catatan \(w)" : w).font(.caption2).foregroundStyle(.secondary) }
                    ForEach(p.files ?? [], id: \.self) { f in if let u = f.url.flatMap(URL.init) { if f.type == "image" || f.type == "sticker" { AsyncImage(url: u) { $0.resizable().scaledToFit() } placeholder: { ProgressView() }.frame(maxHeight: 240).clipShape(RoundedRectangle(cornerRadius: 10)) } else { Link(f.name ?? "Berkas", destination: u) } } }
                    if let t = p.text, !t.isEmpty { Text(t) }
                    HStack(spacing: 4) { Text(p.at ?? ""); if p.dir == "out" { Image(systemName: p.status == "failed" ? "exclamationmark.circle" : p.status == "read" ? "checkmark.circle.fill" : "checkmark") } }.font(.caption2).foregroundStyle(p.status == "failed" ? .red : .secondary)
                    if let e = p.error { Text(e).font(.caption2).foregroundStyle(.red) }
                }.padding(.horizontal, 12).padding(.vertical, 8).background(p.dir == "in" ? Color(.secondarySystemBackground) : p.dir == "note" ? .yellow.opacity(0.22) : .accentColor.opacity(0.18), in: RoundedRectangle(cornerRadius: 16))
                if p.dir == "in" { Spacer(minLength: 50) }
            }
        }
    }
}

struct LayarKontak: View {
    @EnvironmentObject var akun: Akun
    @State private var cari = ""
    @State private var putar = 0
    @State private var tambah = false
    @State private var nama = ""
    @State private var hp = ""
    @State private var galat: String?
    var body: some View {
        Isi(jalur: "kontak", q: ["q": cari], putar: $putar) { (d: DaftarKontak) in
            List(d.items) { k in NavigationLink { LayarDetailKontak(id: k.id, nama: k.name) } label: { HStack(spacing: 12) { Avatar(nama: k.name); VStack(alignment: .leading) { Text(k.name).fontWeight(.medium); Text([k.phone, k.city].compactMap { $0 }.joined(separator: ", ")).font(.subheadline).foregroundStyle(.secondary) }; Spacer(); if let t = k.tags?.first { Lencana(teks: t) } } } }.listStyle(.plain)
                .overlay { if d.items.isEmpty { ContentUnavailableView.search(text: cari) } }
        }
        .navigationTitle("Kontak").searchable(text: $cari, prompt: "Cari nama atau nomor")
        .toolbar { if akun.sesi?.can?.edit_contacts == true { Button { tambah = true } label: { Image(systemName: "plus") }.accessibilityLabel("Tambah kontak") } }
        .alert("Kontak baru", isPresented: $tambah) { TextField("Nama", text: $nama); TextField("Nomor HP", text: $hp).keyboardType(.phonePad); Button("Simpan") { Task { do { let _: IdBaru = try await akun.kirim("kontak", ["name": nama, "phone": hp.isEmpty ? nil : hp]); nama = ""; hp = ""; putar += 1 } catch { galat = error.localizedDescription } } }; Button("Batal", role: .cancel) {} }
        .galat($galat)
    }
}

struct LayarDetailKontak: View {
    @EnvironmentObject var akun: Akun
    var id: Int; var nama: String
    @State private var putar = 0
    var body: some View {
        Isi(jalur: "kontak/\(id)", putar: $putar) { (d: DetailKontak) in
            List {
                Section { HStack(spacing: 14) { Avatar(nama: d.name, ukuran: 58); VStack(alignment: .leading, spacing: 3) { Text(d.name).font(.title3.bold()); if let p = d.phone { Text(p).foregroundStyle(.secondary) }; if let e = d.email { Text(e).font(.subheadline).foregroundStyle(.secondary) } } }
                    if let n = d.dial, let u = URL(string: "tel:\(n)") { Link(destination: u) { Label("Telepon", systemImage: "phone") } }
                    if d.dial != nil, akun.sesi?.can?.calls == true { Button { Arah.ini.telepon = Tujuan(kontak: d.id) } label: { Label("Telepon dengan nomor kantor", systemImage: "phone.circle") } }
                    if let x = d.chats.first { NavigationLink { LayarChat(id: x.id, nama: d.name) } label: { Label("Buka chat", systemImage: "bubble.left") } }
                }
                if !d.facts.isEmpty { Section("Data") { ForEach(d.facts, id: \.self) { f in LabeledContent(f.label, value: f.value) } } }
                if !d.deals.isEmpty { Section("Deal") { ForEach(d.deals) { x in LabeledContent { Text(x.value).bold() } label: { Text(x.title); Text(x.stage ?? "") } } } }
                if !d.history.isEmpty { Section("Riwayat") { ForEach(d.history, id: \.self) { x in VStack(alignment: .leading) { Text(x.title); Text(x.at).font(.caption).foregroundStyle(.secondary) } } } }
            }
        }.navigationTitle(nama).navigationBarTitleDisplayMode(.inline)
    }
}

struct BarisTugas: View {
    @EnvironmentObject var akun: Akun
    var t: Tugas; var selesai: () -> Void
    @State private var galat: String?
    var body: some View {
        HStack(alignment: .top, spacing: 12) {
            Button { Task { do { try await akun.lakukan("tugas/\(t.id)/selesai"); selesai() } catch { galat = error.localizedDescription } } } label: { Image(systemName: t.done == true ? "checkmark.circle.fill" : "circle").font(.title3) }.buttonStyle(.borderless).accessibilityLabel("Selesaikan \(t.title)")
            VStack(alignment: .leading, spacing: 2) { Text(t.title); Text([t.type, t.contact, t.due].compactMap { $0 }.joined(separator: ", ")).font(.subheadline).foregroundStyle(t.late == true ? .red : .secondary) }
            Spacer(minLength: 0)
        }.galat($galat)
    }
}

struct LayarTugas: View {
    @EnvironmentObject var akun: Akun
    @State private var beres = false
    @State private var putar = 0
    @State private var tambah = false
    @State private var judul = ""
    @State private var galat: String?
    var body: some View {
        Isi(jalur: "tugas", q: ["done": beres ? "1" : "0"], putar: $putar) { (d: DaftarTugas) in
            List(d.items) { t in BarisTugas(t: t) { putar += 1 } }.listStyle(.plain).overlay { if d.items.isEmpty { ContentUnavailableView(beres ? "Belum ada tugas yang selesai" : "Semua tugas beres", systemImage: "checkmark.circle") } }
        }
        .safeAreaInset(edge: .top) { Picker("Tampilkan", selection: $beres) { Text("Belum selesai").tag(false); Text("Selesai").tag(true) }.pickerStyle(.segmented).padding(.horizontal).padding(.bottom, 6).background(.bar) }
        .navigationTitle("Tugas").toolbar { Button { tambah = true } label: { Image(systemName: "plus") }.accessibilityLabel("Tambah tugas") }
        .alert("Tugas baru", isPresented: $tambah) { TextField("Apa yang perlu dikerjakan?", text: $judul); Button("Simpan") { Task { do { let _: IdBaru = try await akun.kirim("tugas", ["title": judul]); judul = ""; putar += 1 } catch { galat = error.localizedDescription } } }; Button("Batal", role: .cancel) {} }
        .galat($galat)
    }
}

struct LayarDeal: View {
    @EnvironmentObject var akun: Akun
    @State private var putar = 0
    @State private var galat: String?
    @State private var kalah: DealRingkas?
    @State private var alasan = ""
    private func ubah(_ d: DealRingkas, _ isi: [String: Any?]) { Task { do { try await akun.lakukan("deal/\(d.id)", isi); putar += 1 } catch { galat = error.localizedDescription } } }
    var body: some View {
        Isi(jalur: "deal", putar: $putar) { (d: PapanDeal) in
            List(d.stages) { t in
                Section { ForEach(t.deals) { x in
                    Menu {
                        if akun.sesi?.can?.edit_deals == true {
                            ForEach(d.stages.filter { $0.id != t.id }) { s in Button("Pindah ke \(s.name)") { ubah(x, ["stage_id": s.id]) } }
                            Button("Tandai menang") { ubah(x, ["status": "won"]) }
                            Button("Tandai kalah", role: .destructive) { kalah = x }
                        }
                    } label: { HStack { VStack(alignment: .leading) { Text(x.title).foregroundStyle(Color.primary); Text(x.contact ?? "").font(.subheadline).foregroundStyle(.secondary) }; Spacer(); Text(x.value).bold().foregroundStyle(Color.primary) } }
                } } header: { HStack { Text("\(t.name) (\(t.deals.count))"); Spacer(); Text(t.total ?? "") } }
            }
        }.navigationTitle("Pipeline").galat($galat)
        .alert("Deal kalah", isPresented: Binding(get: { kalah != nil }, set: { if !$0 { kalah = nil } })) { TextField("Alasan", text: $alasan); Button("Simpan") { if let k = kalah { ubah(k, ["status": "lost", "reason": alasan]) }; alasan = "" }; Button("Batal", role: .cancel) {} }
    }
}

struct LayarTelepon: View {
    @EnvironmentObject var akun: Akun
    @State private var putar = 0
    @State private var galat: String?
    var body: some View {
        Isi(jalur: "telepon", putar: $putar) { (d: DaftarTelepon) in
            List {
                Section {
                    Picker("Terima telepon kantor", selection: Binding(get: { d.mode == "browser" ? "off" : d.mode ?? "off" }, set: { n in Task { do { try await akun.lakukan("telepon/mode", ["mode": n]) } catch { galat = error.localizedDescription }; putar += 1 } })) { Text("Mati").tag("off"); Text("Di aplikasi ini").tag("app"); Text("Ke nomor HP").tag("hp") }
                    Button { Arah.ini.telepon = Tujuan() } label: { Label("Buka layar telepon", systemImage: "phone.circle") }
                } footer: { Text(d.mode == "hp" ? "Telepon masuk diteruskan ke nomor HP di profil Anda. Tekan 1 saat mengangkat." : d.mode == "app" ? "iPhone ini mendapat notifikasi saat ada telepon masuk. Ketuk notifikasinya untuk mengangkat." : d.mode == "browser" ? "Sekarang berdering di browser." : "Anda sedang tidak menerima telepon.") }
                ForEach(d.items) { x in HStack { Image(systemName: x.missed == true ? "phone.down" : x.masuk == true ? "phone.arrow.down.left" : "phone.arrow.up.right").foregroundStyle(x.missed == true ? Color.red : .accentColor); VStack(alignment: .leading) { Text(x.name); Text([x.whatsapp == true ? "WhatsApp" : nil, x.status, x.duration].compactMap { $0 }.joined(separator: ", ")).font(.subheadline).foregroundStyle(.secondary) }; Spacer(); VStack(alignment: .trailing) { Text(x.at ?? "").font(.caption).foregroundStyle(.secondary); if x.demo == true { Lencana(teks: "Latihan", demo: true) } } } }
            }
        }.navigationTitle("Telepon").galat($galat)
    }
}

/// Baca lokasi sekali untuk check-in.
@MainActor final class Lokasi: NSObject, ObservableObject, CLLocationManagerDelegate {
    private let m = CLLocationManager()
    private var tunggu: CheckedContinuation<CLLocation?, Never>?
    private var giliran = 0
    override init() { super.init(); m.delegate = self; m.desiredAccuracy = kCLLocationAccuracyBest }
    func baca() async -> CLLocation? { await withCheckedContinuation { k in tunggu?.resume(returning: nil); tunggu = k; if m.authorizationStatus == .notDetermined { m.requestWhenInUseAuthorization() } else { ambil() } } }
    /// Di dalam gedung GPS bisa lama sekali, jadi berhenti menunggu setelah 12 detik.
    private func ambil() { giliran += 1; let g = giliran; m.requestLocation(); Task { try? await Task.sleep(for: .seconds(12)); if g == giliran { jawab(nil) } } }
    private func jawab(_ l: CLLocation?) { giliran += 1; tunggu?.resume(returning: l); tunggu = nil }
    nonisolated func locationManagerDidChangeAuthorization(_ x: CLLocationManager) { let s = x.authorizationStatus; Task { @MainActor in if self.tunggu != nil { if s == .authorizedWhenInUse || s == .authorizedAlways { self.ambil() } else if s != .notDetermined { self.jawab(nil) } } } }
    nonisolated func locationManager(_ x: CLLocationManager, didUpdateLocations l: [CLLocation]) { let a = l.last; Task { @MainActor in self.jawab(a) } }
    nonisolated func locationManager(_ x: CLLocationManager, didFailWithError e: Error) { Task { @MainActor in self.jawab(nil) } }
}

struct LayarKunjungan: View {
    @EnvironmentObject var akun: Akun
    @StateObject private var lokasi = Lokasi()
    @State private var putar = 0
    @State private var galat: String?
    @State private var sibuk = false
    @State private var keluar: Kunjungan?
    var body: some View {
        Isi(jalur: "kunjungan", putar: $putar) { (d: DaftarKunjungan) in
            List {
                if let v = d.open { Section("Sedang berkunjung") { baris(v); Button("Selesaikan kunjungan") { keluar = v } } }
                Section("Rencana") { if d.planned.isEmpty { Text("Belum ada kunjungan yang dijadwalkan.").foregroundStyle(.secondary) }; ForEach(d.planned) { v in VStack(alignment: .leading, spacing: 8) { baris(v); Button(sibuk ? "Membaca lokasi" : "Check-in di sini") { Task { await masuk(v) } }.buttonStyle(.borderedProminent).disabled(sibuk || d.open != nil) } } }
                if !d.done.isEmpty { Section("Selesai") { ForEach(d.done) { v in VStack(alignment: .leading) { baris(v); if let h = v.result { Text(h).font(.subheadline) } } } } }
            }
        }.navigationTitle("Kunjungan").galat($galat)
        .sheet(item: $keluar) { v in SelesaikanKunjungan { hasil, nama, gambar in
            let l = await lokasi.baca()
            try await akun.lakukan("kunjungan/\(v.id)/keluar", ["result": hasil, "lat": l?.coordinate.latitude, "lng": l?.coordinate.longitude, "signer_name": nama, "signature": gambar])
            putar += 1
        } }
    }
    private func baris(_ v: Kunjungan) -> some View { VStack(alignment: .leading, spacing: 2) { Text(v.contact ?? "Pelanggan").bold(); Text([v.purpose, v.planned ?? v.masuk].compactMap { $0 }.joined(separator: ", ")).font(.subheadline).foregroundStyle(.secondary); if let a = v.address, !a.isEmpty { Text(a).font(.footnote).foregroundStyle(.secondary) } } }
    private func masuk(_ v: Kunjungan) async {
        sibuk = true; defer { sibuk = false }
        guard let l = await lokasi.baca() else { galat = "Lokasi belum terbaca. Izinkan lokasi di Pengaturan iPhone, lalu coba lagi."; return }
        if l.sourceInformation?.isSimulatedBySoftware == true && !ProcessInfo.processInfo.arguments.contains("-uji-bersih") { galat = "Lokasi palsu terdeteksi. Matikan aplikasi pengubah lokasi."; return }
        do { try await akun.lakukan("kunjungan/masuk", ["visit_id": v.id, "lat": l.coordinate.latitude, "lng": l.coordinate.longitude, "accuracy": Int(l.horizontalAccuracy), "client_uuid": UUID().uuidString.lowercased()]); putar += 1 } catch { galat = error.localizedDescription }
    }
}

struct LayarLainnya: View {
    @EnvironmentObject var akun: Akun
    @State private var status = Akun.ini.sesi?.user.status ?? "online"
    @State private var galat: String?
    var body: some View {
        List {
            if let s = akun.sesi {
                Section { HStack(spacing: 12) { Avatar(nama: s.user.name); VStack(alignment: .leading) { Text(s.user.name).bold(); Text(s.user.email ?? "").font(.subheadline).foregroundStyle(.secondary) } }
                    Picker("Status", selection: $status) { Text("Siap menerima chat").tag("online"); Text("Istirahat").tag("away"); Text("Tidak bertugas").tag("offline") }.onChange(of: status) { _, n in Task { do { try await akun.lakukan("status", ["status": n]) } catch { galat = error.localizedDescription } } } }
                Section {
                    if s.can?.deals == true { NavigationLink { LayarDeal() } label: { Label("Pipeline", systemImage: "rectangle.split.3x1") } }
                    if s.can?.calls == true { NavigationLink { LayarTelepon() } label: { Label("Telepon", systemImage: "phone") } }
                    if s.can?.deals == true { NavigationLink { LayarKunjungan() } label: { Label("Kunjungan", systemImage: "mappin.and.ellipse") } }
                }
                if let w = s.workspaces, w.count > 1 { Section("Ruang kerja") { ForEach(w) { x in Button { Task { do { akun.masuk(try await akun.kirim("ruang/\(x.id)")) } catch { galat = error.localizedDescription } } } label: { HStack { Text(x.name); Spacer(); if x.id == s.workspace.id { Image(systemName: "checkmark") } } } } } }
                Section { Button("Keluar", role: .destructive) { Task { try? await akun.lakukan("keluar"); akun.keluar() } } }
                Section { Merek().listRowBackground(Color.clear) }
            }
        }.navigationTitle("Lainnya").galat($galat)
    }
}
