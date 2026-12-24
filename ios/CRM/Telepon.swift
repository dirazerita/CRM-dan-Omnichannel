import AVFoundation
import SwiftUI
import UIKit
import UserNotifications
import WebKit

struct IsianPush: Codable { var apns: Bool? }
struct AlamatLayar: Codable { var url: String }

/// Tujuan yang dibuka dari notifikasi atau tombol telepon.
struct Tujuan: Identifiable, Equatable { var angkat = 0; var kontak = 0; var chat = 0; var id: String { "\(angkat)-\(kontak)-\(chat)" } }

@MainActor final class Arah: ObservableObject {
    static let ini = Arah()
    @Published var telepon: Tujuan?
    @Published var chat: Tujuan?
    /// Alamat server dan kode dari QR di web. Hanya mengisi layar masuk; tombol Masuk tetap ditekan sendiri.
    @Published var sambungan: [String]?
}

/// Pendaftaran ke Apple Push dan ketukan pada notifikasi.
final class Pengantar: NSObject, UIApplicationDelegate, UNUserNotificationCenterDelegate {
    func application(_ a: UIApplication, didFinishLaunchingWithOptions o: [UIApplication.LaunchOptionsKey: Any]? = nil) -> Bool { UNUserNotificationCenter.current().delegate = self; return true }

    func application(_ a: UIApplication, didRegisterForRemoteNotificationsWithDeviceToken t: Data) {
        let hex = t.map { String(format: "%02x", $0) }.joined()
        #if DEBUG
        let env = "sandbox"
        #else
        let env = "production"
        #endif
        Task { @MainActor in try? await Akun.ini.lakukan("push", ["platform": "ios", "token": hex, "env": env]); UserDefaults.standard.set(true, forKey: "push") }
    }

    func application(_ a: UIApplication, didFailToRegisterForRemoteNotificationsWithError e: Error) { UserDefaults.standard.set(false, forKey: "push") }

    func userNotificationCenter(_ c: UNUserNotificationCenter, willPresent n: UNNotification) async -> UNNotificationPresentationOptions { [.banner, .sound, .list] }

    func userNotificationCenter(_ c: UNUserNotificationCenter, didReceive r: UNNotificationResponse) async {
        let d = r.notification.request.content.userInfo
        let angka = { (k: String) in Int(d[k] as? String ?? "") ?? 0 }
        let jenis = d["kind"] as? String, leg = angka("leg"), chat = angka("chat")
        await MainActor.run {
            if jenis == "telepon" { Arah.ini.telepon = Tujuan(angkat: leg) } else if chat > 0 { Arah.ini.chat = Tujuan(chat: chat) }
        }
    }
}

/// Layar telepon. Mesinnya sama dengan telepon di web, jadi antrean, tahan, alihkan, dan panggilan WhatsApp ikut jalan.
struct LayarTeleponPenuh: View {
    @EnvironmentObject var akun: Akun
    @Environment(\.dismiss) private var tutup
    var tujuan: Tujuan
    @State private var alamat: URL?
    @State private var galat: String?
    @State private var keras = false

    var body: some View {
        NavigationStack {
            Group {
                if let galat { ContentUnavailableView { Label("Telepon belum bisa dibuka", systemImage: "phone.down") } description: { Text(galat) } actions: { Button("Coba lagi") { Task { await muat() } } } }
                else if let alamat { WebTelepon(alamat: alamat, server: akun.server) }
                else { ProgressView().frame(maxWidth: .infinity, maxHeight: .infinity) }
            }
            .navigationTitle("Telepon").navigationBarTitleDisplayMode(.inline)
            .toolbar {
                ToolbarItem(placement: .cancellationAction) { Button("Tutup") { tutup() } }
                ToolbarItem(placement: .primaryAction) { Button { keras.toggle(); try? AVAudioSession.sharedInstance().overrideOutputAudioPort(keras ? .speaker : .none) } label: { Image(systemName: keras ? "speaker.wave.3.fill" : "speaker.wave.1") }.accessibilityLabel(keras ? "Matikan pengeras suara" : "Nyalakan pengeras suara") }
            }
        }
        .task { await muat() }
        .onDisappear { try? AVAudioSession.sharedInstance().setActive(false, options: .notifyOthersOnDeactivation) }
    }

    private func muat() async {
        galat = nil
        guard await AVAudioApplication.requestRecordPermission() else { galat = "Izinkan mikrofon di Pengaturan iPhone, lalu coba lagi."; return }
        do {
            let d: AlamatLayar = try await akun.kirim("telepon/layar")
            // Tautan harus menuju server tempat akun ini masuk.
            guard var u = URLComponents(string: d.url), u.host == URL(string: akun.server)?.host else { throw Gagal(pesan: "Alamat layar telepon tidak cocok dengan server ini.") }
            let isi = [("angkat", tujuan.angkat), ("kontak", tujuan.kontak), ("chat", tujuan.chat)].filter { $0.1 > 0 }
            if !isi.isEmpty { u.queryItems = isi.map { URLQueryItem(name: $0.0, value: String($0.1)) } }
            try? AVAudioSession.sharedInstance().setCategory(.playAndRecord, mode: .voiceChat, options: [.allowBluetooth])
            alamat = u.url
        } catch { galat = error.localizedDescription }
    }
}

struct WebTelepon: UIViewRepresentable {
    var alamat: URL
    var server: String

    func makeCoordinator() -> Penjaga { Penjaga(URL(string: server)) }

    func makeUIView(context: Context) -> WKWebView {
        let k = WKWebViewConfiguration()
        k.allowsInlineMediaPlayback = true
        k.mediaTypesRequiringUserActionForPlayback = []
        k.websiteDataStore = .nonPersistent()
        k.userContentController.add(context.coordinator, name: "crm")
        let w = WKWebView(frame: .zero, configuration: k)
        w.navigationDelegate = context.coordinator
        w.uiDelegate = context.coordinator
        w.load(URLRequest(url: alamat))
        return w
    }

    func updateUIView(_ w: WKWebView, context: Context) {}

    static func dismantleUIView(_ w: WKWebView, coordinator: Penjaga) {
        w.configuration.userContentController.removeScriptMessageHandler(forName: "crm")
        w.loadHTMLString("", baseURL: nil)
        UIApplication.shared.isIdleTimerDisabled = false
    }

    /// Jendela ini memegang izin mikrofon, jadi hanya halaman dari server sendiri yang boleh terbuka.
    final class Penjaga: NSObject, WKNavigationDelegate, WKUIDelegate, WKScriptMessageHandler {
        private let asal: URL?
        init(_ u: URL?) { asal = u }

        func webView(_ w: WKWebView, decidePolicyFor a: WKNavigationAction, decisionHandler: @escaping (WKNavigationActionPolicy) -> Void) {
            let u = a.request.url
            decisionHandler(u?.scheme == "about" || (u?.host == asal?.host && u?.port == asal?.port) ? .allow : .cancel)
        }

        func webView(_ w: WKWebView, requestMediaCapturePermissionFor o: WKSecurityOrigin, initiatedByFrame f: WKFrameInfo, type: WKMediaCaptureType, decisionHandler: @escaping (WKPermissionDecision) -> Void) {
            decisionHandler(o.host == asal?.host && type == .microphone ? .grant : .deny)
        }

        func userContentController(_ c: WKUserContentController, didReceive m: WKScriptMessage) {
            UIApplication.shared.isIdleTimerDisabled = m.body as? String == "bicara"
        }
    }
}

/// Goresan disimpan sebagai titik 0 sampai 1, supaya gambar akhirnya sama besar di semua layar.
enum Goresan {
    static let ukuran = CGSize(width: 900, height: 360)

    static func png(_ garis: [[CGPoint]]) -> Data {
        let f = UIGraphicsImageRendererFormat(); f.scale = 1; f.opaque = true
        return UIGraphicsImageRenderer(size: ukuran, format: f).pngData { c in
            UIColor.white.setFill(); c.fill(CGRect(origin: .zero, size: ukuran))
            UIColor(red: 0.08, green: 0.12, blue: 0.11, alpha: 1).setStroke()
            for g in garis where g.count > 1 {
                let j = UIBezierPath(); j.lineWidth = 7; j.lineCapStyle = .round; j.lineJoinStyle = .round
                for (i, p) in g.enumerated() { let q = CGPoint(x: p.x * ukuran.width, y: p.y * ukuran.height); if i == 0 { j.move(to: q) } else { j.addLine(to: q) } }
                j.stroke()
            }
        }
    }
}

struct BidangTandaTangan: View {
    @Binding var garis: [[CGPoint]]
    @State private var kini: [CGPoint] = []
    var body: some View {
        GeometryReader { g in
            Canvas { c, s in
                for l in garis + [kini] where l.count > 1 {
                    var j = Path()
                    for (i, p) in l.enumerated() { let q = CGPoint(x: p.x * s.width, y: p.y * s.height); if i == 0 { j.move(to: q) } else { j.addLine(to: q) } }
                    c.stroke(j, with: .color(Color(red: 0.08, green: 0.12, blue: 0.11)), style: StrokeStyle(lineWidth: s.width / 130, lineCap: .round, lineJoin: .round))
                }
            }
            .background(.white)
            .gesture(DragGesture(minimumDistance: 0).onChanged { v in kini.append(CGPoint(x: min(max(v.location.x / g.size.width, 0), 1), y: min(max(v.location.y / g.size.height, 0), 1))) }.onEnded { _ in if kini.count > 1 { garis.append(kini) }; kini = [] })
        }
        .frame(height: 150).clipShape(RoundedRectangle(cornerRadius: 10)).overlay(RoundedRectangle(cornerRadius: 10).stroke(.secondary.opacity(0.4)))
        .accessibilityElement().accessibilityIdentifier("tanda-tangan").accessibilityLabel("Kotak tanda tangan")
    }
}

/// Hasil kunjungan, dengan tanda tangan pelanggan bila diminta.
struct SelesaikanKunjungan: View {
    @Environment(\.dismiss) private var tutup
    var simpan: (_ hasil: String, _ nama: String?, _ gambar: String?) async throws -> Void
    @State private var hasil = ""
    @State private var nama = ""
    @State private var garis: [[CGPoint]] = []
    @State private var galat: String?
    @State private var sibuk = false

    var body: some View {
        NavigationStack {
            Form {
                Section { TextField("Tulis hasilnya", text: $hasil, axis: .vertical).lineLimit(3...).accessibilityIdentifier("hasil") }
                Section { BidangTandaTangan(garis: $garis); if !garis.isEmpty { TextField("Nama yang tanda tangan", text: $nama).accessibilityIdentifier("penanda"); Button("Ulangi tanda tangan") { garis = [] } } } header: { Text("Tanda tangan pelanggan") } footer: { Text("Boleh dikosongkan.") }
                if let galat { Text(galat).foregroundStyle(.red) }
            }
            .navigationTitle("Hasil kunjungan").navigationBarTitleDisplayMode(.inline)
            .toolbar {
                ToolbarItem(placement: .cancellationAction) { Button("Batal") { tutup() } }
                ToolbarItem(placement: .confirmationAction) { Button(sibuk ? "Menyimpan" : "Selesai") { Task { await kirim() } }.disabled(sibuk || hasil.trimmingCharacters(in: .whitespacesAndNewlines).isEmpty) }
            }
        }.interactiveDismissDisabled(!garis.isEmpty)
    }

    private func kirim() async {
        let n = nama.trimmingCharacters(in: .whitespaces)
        if !garis.isEmpty && n.isEmpty { galat = "Tulis nama orang yang tanda tangan."; return }
        sibuk = true; defer { sibuk = false }
        do { try await simpan(hasil, garis.isEmpty ? nil : n, garis.isEmpty ? nil : "data:image/png;base64," + Goresan.png(garis).base64EncodedString()); tutup() } catch { galat = error.localizedDescription }
    }
}
