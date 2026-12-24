import BackgroundTasks
import SwiftUI
import UserNotifications

let MEREK = "Dibuat Oleh : Harindra Darmawan. Powered By Vibetool.Id"

@main struct CrmApp: App {
    @UIApplicationDelegateAdaptor(Pengantar.self) private var pengantar
    @StateObject private var akun = Akun.ini
    @Environment(\.scenePhase) private var fase

    var body: some Scene {
        WindowGroup {
            Group { if akun.sesi == nil { LayarMasuk() } else { Utama() } }.environmentObject(akun)
                .onOpenURL { u in
                    guard u.scheme == "crmomni", u.host == "sambung", let q = URLComponents(url: u, resolvingAgainstBaseURL: false)?.queryItems else { return }
                    let isi = { (n: String) in q.first { $0.name == n }?.value ?? "" }
                    Arah.ini.sambungan = [isi("s"), isi("k")]
                }
        }
            .onChange(of: fase) { _, f in if f == .background { Pemberitahuan.jadwalkan() } }
            .backgroundTask(.appRefresh(Pemberitahuan.id)) { await Pemberitahuan.jadwalkan(); await Pemberitahuan.periksa() }
    }
}

/// Tanpa kunci Apple Push di server, iOS membangunkan aplikasi berkala untuk menanyakan kabar baru.
enum Pemberitahuan {
    static let id = "id.vibetool.crm.kabar"

    static func jadwalkan() {
        let r = BGAppRefreshTaskRequest(identifier: id)
        r.earliestBeginDate = Date(timeIntervalSinceNow: 15 * 60)
        try? BGTaskScheduler.shared.submit(r)
    }

    @MainActor static func periksa() async {
        guard Akun.ini.token != nil else { return }
        let lama = UserDefaults.standard.array(forKey: "kabar") as? [Int]
        guard let d: DaftarKabar = try? await Akun.ini.ambil("kabar", lama.map { ["after": "\($0[0])", "since": "\($0[1])"] } ?? [:]) else { return }
        UserDefaults.standard.set([max(d.last, 1), d.now], forKey: "kabar")
        guard lama != nil, !UserDefaults.standard.bool(forKey: "push") else { return }
        for c in d.chats { tampil("chat-\(c.id)", c.name, c.text ?? "Pesan baru") }
        for k in d.items where k.read != true { tampil("kabar-\(k.id)", k.title, k.body ?? "") }
    }

    /// Daftar ke Apple Push hanya bila server ini memang punya kuncinya.
    @MainActor static func daftar() async {
        let d: IsianPush? = try? await Akun.ini.ambil("push")
        if d?.apns == true { UIApplication.shared.registerForRemoteNotifications() } else { UserDefaults.standard.set(false, forKey: "push") }
    }

    private static func tampil(_ id: String, _ judul: String, _ isi: String) {
        let c = UNMutableNotificationContent(); c.title = judul; c.body = isi; c.sound = .default
        UNUserNotificationCenter.current().add(UNNotificationRequest(identifier: id, content: c, trigger: nil))
    }
}

struct Utama: View {
    @EnvironmentObject var akun: Akun
    @StateObject private var arah = Arah.ini
    var body: some View {
        TabView {
            NavigationStack { LayarBeranda() }.tabItem { Label("Beranda", systemImage: "house") }
            if akun.sesi?.can?.inbox == true { NavigationStack { LayarInbox() }.tabItem { Label("Inbox", systemImage: "bubble.left.and.bubble.right") } }
            if akun.sesi?.can?.contacts == true { NavigationStack { LayarKontak() }.tabItem { Label("Kontak", systemImage: "person.crop.rectangle.stack") } }
            NavigationStack { LayarTugas() }.tabItem { Label("Tugas", systemImage: "checkmark.circle") }
            NavigationStack { LayarLainnya() }.tabItem { Label("Lainnya", systemImage: "ellipsis") }
        }
        .task {
            if !ProcessInfo.processInfo.arguments.contains("-uji-bersih") { _ = try? await UNUserNotificationCenter.current().requestAuthorization(options: [.alert, .sound, .badge]) }
            await Pemberitahuan.daftar()
            await Pemberitahuan.periksa()
        }
        .fullScreenCover(item: $arah.telepon) { LayarTeleponPenuh(tujuan: $0).environmentObject(akun) }
        .sheet(item: $arah.chat) { t in NavigationStack { LayarChat(id: t.chat, nama: "Chat").toolbar { ToolbarItem(placement: .cancellationAction) { Button("Tutup") { arah.chat = nil } } } }.environmentObject(akun) }
    }
}

struct Lencana: View {
    var teks: String; var demo = false
    var body: some View { Text(teks).font(.caption2.weight(.semibold)).padding(.horizontal, 7).padding(.vertical, 2).foregroundStyle(demo ? .orange : .secondary).background((demo ? Color.orange : .secondary).opacity(0.15), in: RoundedRectangle(cornerRadius: 6)) }
}

struct Avatar: View {
    var nama: String; var hue: Int?; var ukuran: CGFloat = 42
    var body: some View { Text(inisial(nama)).font(.system(size: ukuran * 0.36, weight: .bold)).foregroundStyle(.white).frame(width: ukuran, height: ukuran).background(Color(hue: Double(hue ?? nama.unicodeScalars.reduce(0) { ($0 + Int($1.value) * 7) % 360 }) / 360, saturation: 0.55, brightness: 0.5), in: Circle()) }
}

struct Merek: View { var body: some View { Text(MEREK).font(.footnote).foregroundStyle(.secondary).multilineTextAlignment(.center).frame(maxWidth: .infinity) } }

/// Tampilan umum: memuat, berhasil, atau gagal dengan kalimat yang jelas. Menyegarkan sendiri bila diminta.
struct Isi<T: Decodable, V: View>: View {
    @EnvironmentObject var akun: Akun
    var jalur: String; var q: [String: String] = [:]; var tiap: Double?
    @Binding var putar: Int
    @ViewBuilder var isi: (T) -> V
    @State private var data: T?
    @State private var galat: String?

    var body: some View {
        Group {
            if let data { isi(data) }
            else if let galat { ContentUnavailableView { Label("Belum bisa dibuka", systemImage: "wifi.exclamationmark") } description: { Text(galat) } actions: { Button("Coba lagi") { putar += 1 } } }
            else { ProgressView().frame(maxWidth: .infinity, maxHeight: .infinity) }
        }
        .refreshable { await muat() }
        .task(id: "\(jalur)\(q.sorted { $0.key < $1.key })\(putar)") {
            await muat()
            guard let tiap else { return }
            while !Task.isCancelled { try? await Task.sleep(for: .seconds(tiap)); if !Task.isCancelled { await muat() } }
        }
    }

    private func muat() async { do { data = try await akun.ambil(jalur, q); galat = nil } catch is CancellationError {} catch { galat = error.localizedDescription } }
}

extension View {
    func galat(_ g: Binding<String?>) -> some View { alert("Belum berhasil", isPresented: Binding(get: { g.wrappedValue != nil }, set: { if !$0 { g.wrappedValue = nil } })) { Button("Tutup", role: .cancel) {} } message: { Text(g.wrappedValue ?? "") } }
}

struct LayarMasuk: View {
    @EnvironmentObject var akun: Akun
    @State private var server = Akun.ini.server
    @State private var email = ""
    @State private var sandi = ""
    @State private var kode = ""
    @State private var butuhKode = false
    @State private var pakaiKode = false
    @State private var kodeWeb = ""
    @ObservedObject private var arah = Arah.ini
    @State private var galat: String?
    @State private var sibuk = false

    var body: some View {
        Form {
            Section { VStack(alignment: .leading, spacing: 6) { Text("CRM Omnichannel").font(.title.bold()); Text("Masuk dengan akun yang sama seperti di web.").foregroundStyle(.secondary) }.listRowBackground(Color.clear).listRowInsets(EdgeInsets()) }
            Section {
                TextField("Alamat server, misalnya crm.bisnisanda.com", text: $server).keyboardType(.URL).accessibilityIdentifier("server")
                if pakaiKode { TextField("Kode dari web", text: $kodeWeb).accessibilityIdentifier("kode-web") } else {
                    TextField("Email", text: $email).keyboardType(.emailAddress).textContentType(.username).accessibilityIdentifier("email")
                    SecureField("Kata sandi", text: $sandi).textContentType(.password).accessibilityIdentifier("sandi")
                    if butuhKode { TextField("Kode autentikator", text: $kode).keyboardType(.numberPad).textContentType(.oneTimeCode) }
                }
            }.textInputAutocapitalization(.never).autocorrectionDisabled()
            if let galat { Text(galat).foregroundStyle(.red) }
            Section { Button(sibuk ? "Memeriksa" : "Masuk") { Task { await masuk() } }.frame(maxWidth: .infinity).bold().disabled(sibuk).accessibilityIdentifier("masuk") }
            Section { Button(pakaiKode ? "Masuk dengan kata sandi" : "Masuk dengan kode atau SSO") { pakaiKode.toggle(); galat = nil } } footer: { if pakaiKode { Text("Di web, buka Profil, bagian Aplikasi HP, lalu tekan Buat kode.") } }
            Section { Merek().listRowBackground(Color.clear) }
        }
        .onChange(of: arah.sambungan, initial: true) { _, s in if let s, s.count == 2 { server = s[0]; kodeWeb = s[1]; pakaiKode = true; arah.sambungan = nil } }
    }

    private func masuk() async {
        guard let a = Akun.alamat(server) else { galat = "Tulis alamat server dengan https, misalnya crm.bisnisanda.com"; return }
        guard pakaiKode ? !kodeWeb.isEmpty : (!email.isEmpty && !sandi.isEmpty) else { galat = pakaiKode ? "Isi kode dari web." : "Isi email dan kata sandi."; return }
        akun.server = a; sibuk = true; galat = nil
        do { if pakaiKode { akun.masuk(try await akun.kirim("masuk-kode", ["code": kodeWeb.trimmingCharacters(in: .whitespaces), "device": String(UIDevice.current.name.prefix(80))])) } else { akun.masuk(try await akun.kirim("masuk", ["email": email.trimmingCharacters(in: .whitespaces), "password": sandi, "code": kode.isEmpty ? nil : kode, "device": String(UIDevice.current.name.prefix(80))])) } }
        catch { if (error as? Gagal)?.kode == 428 { butuhKode = true }; galat = error.localizedDescription }
        sibuk = false
    }
}
