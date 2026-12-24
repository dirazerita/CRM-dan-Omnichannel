import Foundation
import Security

/// Kesalahan dengan kalimat yang siap dibaca pengguna.
struct Gagal: LocalizedError { var pesan: String; var kode = 0; var errorDescription: String? { pesan } }

/// Pintu ke server. Semua permintaan membawa token perangkat ini.
@MainActor final class Akun: ObservableObject {
    static let ini = Akun()
    @Published private(set) var sesi: Sesi?
    var token: String?
    var server: String { didSet { UserDefaults.standard.set(server, forKey: "server") } }

    private init() {
        server = UserDefaults.standard.string(forKey: "server") ?? ""
        if ProcessInfo.processInfo.arguments.contains("-uji-bersih") { Gembok.hapus(); UserDefaults.standard.removeObject(forKey: "sesi") }
        token = Gembok.baca()
        if token != nil, let d = UserDefaults.standard.data(forKey: "sesi") { sesi = try? JSONDecoder().decode(Sesi.self, from: d) }
    }

    func masuk(_ s: Sesi) {
        token = s.token
        Gembok.simpan(s.token ?? "")
        var x = s; x.token = nil
        UserDefaults.standard.set(try? JSONEncoder().encode(x), forKey: "sesi")
        UserDefaults.standard.removeObject(forKey: "kabar")
        sesi = x
    }

    func keluar() { token = nil; Gembok.hapus(); UserDefaults.standard.removeObject(forKey: "sesi"); sesi = nil }

    func ambil<T: Decodable>(_ jalur: String, _ q: [String: String] = [:]) async throws -> T { try baca(await minta("GET", jalur, q: q)) }
    func kirim<T: Decodable>(_ jalur: String, _ isi: [String: Any?] = [:]) async throws -> T { try baca(await minta("POST", jalur, isi: badan(isi), jenis: "application/json")) }
    func lakukan(_ jalur: String, _ isi: [String: Any?] = [:]) async throws { _ = try await minta("POST", jalur, isi: badan(isi), jenis: "application/json") }

    func unggah(_ data: Data, nama: String, mime: String) async throws -> UnggahFile {
        let b = "batas-\(UUID().uuidString)"
        var d = Data("--\(b)\r\nContent-Disposition: form-data; name=\"file\"; filename=\"\(nama)\"\r\nContent-Type: \(mime)\r\n\r\n".utf8)
        d.append(data); d.append(Data("\r\n--\(b)--\r\n".utf8))
        return try baca(await minta("POST", "unggah", isi: d, jenis: "multipart/form-data; boundary=\(b)"))
    }

    private func badan(_ isi: [String: Any?]) throws -> Data { try JSONSerialization.data(withJSONObject: isi.compactMapValues { $0 }) }
    private func baca<T: Decodable>(_ d: Data) throws -> T { do { return try JSONDecoder().decode(T.self, from: d) } catch { throw Gagal(pesan: "Jawaban server tidak dikenali. Perbarui aplikasi ini.") } }

    private func minta(_ cara: String, _ jalur: String, isi: Data? = nil, jenis: String? = nil, q: [String: String] = [:]) async throws -> Data {
        guard var u = URLComponents(string: "\(server)/api/v1/app/\(jalur)") else { throw Gagal(pesan: "Alamat server tidak benar.") }
        let isian = q.filter { !$0.value.isEmpty }
        if !isian.isEmpty { u.queryItems = isian.map { URLQueryItem(name: $0.key, value: $0.value) } }
        guard let url = u.url else { throw Gagal(pesan: "Alamat server tidak benar.") }
        var r = URLRequest(url: url, timeoutInterval: 40)
        r.httpMethod = cara; r.httpBody = isi
        r.setValue("application/json", forHTTPHeaderField: "Accept")
        if let jenis { r.setValue(jenis, forHTTPHeaderField: "Content-Type") }
        if let token { r.setValue("Bearer \(token)", forHTTPHeaderField: "Authorization") }
        let data: Data, res: URLResponse
        do { (data, res) = try await URLSession.shared.data(for: r) } catch { if (error as? URLError)?.code == .cancelled { throw CancellationError() }; throw Gagal(pesan: "Tidak bisa terhubung ke server. Periksa internet Anda.") }
        let h = res as? HTTPURLResponse
        let kode = h?.statusCode ?? 0
        guard (200..<300).contains(kode) else {
            if kode == 401 && sesi != nil { keluar() }
            throw Gagal(pesan: Akun.kalimat(data, kode), kode: kode)
        }
        guard h?.value(forHTTPHeaderField: "Content-Type")?.contains("json") == true else { throw Gagal(pesan: "Alamat itu bukan server CRM ini.") }
        return data
    }

    nonisolated static func kalimat(_ d: Data, _ kode: Int) -> String {
        let o = (try? JSONSerialization.jsonObject(with: d)) as? [String: Any]
        if let e = o?["errors"] as? [String: [String]], let p = e.values.first?.first { return p }
        if kode < 500, let m = o?["message"] as? String, !m.isEmpty { return m }
        return [401: "Sesi habis. Masuk lagi.", 403: "Peran Anda tidak punya izin untuk ini.", 404: "Data tidak ditemukan."][kode] ?? "Server sedang bermasalah. Coba lagi."
    }

    /// Rapikan alamat yang diketik. Selain server lokal, alamat wajib https.
    nonisolated static func alamat(_ ketikan: String) -> String? {
        var t = ketikan.trimmingCharacters(in: .whitespacesAndNewlines)
        while t.hasSuffix("/") { t.removeLast() }
        guard !t.isEmpty else { return nil }
        if !t.hasPrefix("http://") && !t.hasPrefix("https://") { t = "https://" + t }
        guard let u = URL(string: t), let host = u.host, !host.isEmpty else { return nil }
        return u.scheme == "https" || ["localhost", "127.0.0.1"].contains(host) ? t : nil
    }
}

/// Token disimpan di Keychain, hanya bisa dibuka di perangkat ini.
enum Gembok {
    private static let q: [String: Any] = [kSecClass as String: kSecClassGenericPassword, kSecAttrService as String: "id.vibetool.crm", kSecAttrAccount as String: "token"]
    static func simpan(_ t: String) { hapus(); SecItemAdd(q.merging([kSecValueData as String: Data(t.utf8), kSecAttrAccessible as String: kSecAttrAccessibleAfterFirstUnlockThisDeviceOnly]) { $1 } as CFDictionary, nil) }
    static func baca() -> String? { var o: AnyObject?; return SecItemCopyMatching(q.merging([kSecReturnData as String: true]) { $1 } as CFDictionary, &o) == errSecSuccess ? (o as? Data).flatMap { String(data: $0, encoding: .utf8) } : nil }
    static func hapus() { SecItemDelete(q as CFDictionary) }
}
