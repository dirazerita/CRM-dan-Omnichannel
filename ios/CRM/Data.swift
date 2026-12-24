import Foundation

struct Orang: Codable { var id: Int; var name: String; var email: String?; var status: String? }
struct Ruang: Codable, Identifiable { var id: Int; var name: String; var demo: Bool? }
struct Boleh: Codable { var inbox: Bool?; var contacts: Bool?; var edit_contacts: Bool?; var deals: Bool?; var edit_deals: Bool?; var calls: Bool? }
struct Sesi: Codable { var token: String?; var user: Orang; var workspace: Ruang; var workspaces: [Ruang]?; var can: Boleh? }

struct Kartu: Codable, Hashable { var key: String; var label: String; var value: String }
struct Tugas: Codable, Identifiable { var id: Int; var title: String; var type: String?; var contact: String?; var due: String?; var late: Bool?; var done: Bool? }
struct Beranda: Codable { var user: Orang; var workspace: Ruang; var cards: [Kartu]; var tasks: [Tugas]; var unread: Int? }
struct DaftarTugas: Codable { var items: [Tugas] }

struct BarisChat: Codable, Identifiable { var id: Int; var name: String; var preview: String?; var at: String?; var unread: Int?; var channel: String?; var demo: Bool?; var out: Bool?; var bot: Bool?; var hue: Int? }
struct DaftarChat: Codable { var items: [BarisChat] }
struct Berkas: Codable, Hashable { var type: String?; var url: String?; var name: String? }
struct Pesan: Codable, Identifiable { var id: Int; var dir: String; var who: String?; var text: String?; var files: [Berkas]?; var status: String?; var error: String?; var at: String?; var day: String? }
struct KontakChat: Codable { var id: Int; var name: String }
struct IsiChat: Codable { var id: Int; var status: String?; var name: String?; var channel: String?; var demo: Bool?; var assignee_id: Int?; var assignee: String?; var bot: Bool?; var contact: KontakChat? }
struct LayarChatData: Codable { var messages: [Pesan]; var c: IsiChat? }
struct HasilKirim: Codable { var messages: [Pesan] }
struct Saran: Codable { var text: String? }
struct UnggahFile: Codable { var path: String; var name: String? }

struct BarisKontak: Codable, Identifiable { var id: Int; var name: String; var phone: String?; var city: String?; var tags: [String]? }
struct DaftarKontak: Codable { var items: [BarisKontak] }
struct Fakta: Codable, Hashable { var label: String; var value: String }
struct ChatRingkas: Codable, Identifiable { var id: Int; var channel: String?; var text: String? }
struct DealRingkas: Codable, Identifiable { var id: Int; var title: String; var value: String; var stage: String?; var contact: String?; var contact_id: Int? }
struct Kejadian: Codable, Hashable { var title: String; var at: String }
struct DetailKontak: Codable { var id: Int; var name: String; var phone: String?; var email: String?; var dial: String?; var tags: [String]?; var facts: [Fakta]; var chats: [ChatRingkas]; var deals: [DealRingkas]; var history: [Kejadian] }
struct IdBaru: Codable { var id: Int }

struct Tahap: Codable, Identifiable { var id: Int; var name: String; var total: String?; var deals: [DealRingkas] }
struct PapanDeal: Codable { var pipeline: String?; var stages: [Tahap] }
struct BarisTelepon: Codable, Identifiable {
    var id: Int; var name: String; var contact_id: Int?; var masuk: Bool?; var status: String?; var missed: Bool?; var duration: String?; var at: String?; var whatsapp: Bool?; var demo: Bool?
    enum CodingKeys: String, CodingKey { case id, name, contact_id, masuk = "in", status, missed, duration, at, whatsapp, demo }
}
struct DaftarTelepon: Codable { var items: [BarisTelepon]; var mode: String? }
struct Kunjungan: Codable, Identifiable {
    var id: Int; var contact: String?; var address: String?; var purpose: String?; var planned: String?; var masuk: String?; var out: String?; var result: String?
    enum CodingKeys: String, CodingKey { case id, contact, address, purpose, planned, masuk = "in", out, result }
}
struct DaftarKunjungan: Codable { var open: Kunjungan?; var planned: [Kunjungan]; var done: [Kunjungan] }

struct Kabar: Codable, Identifiable { var id: Int; var title: String; var body: String?; var read: Bool?; var at: String?; var conversation: Int? }
struct KabarChat: Codable { var id: Int; var name: String; var text: String? }
struct DaftarKabar: Codable { var now: Int; var last: Int; var items: [Kabar]; var chats: [KabarChat] }

/// Satukan pesan lama dan baru tanpa ganda, urut dari yang paling lama.
func gabung(_ lama: [Pesan], _ baru: [Pesan]) -> [Pesan] {
    var m = Dictionary(uniqueKeysWithValues: lama.map { ($0.id, $0) })
    baru.forEach { m[$0.id] = $0 }
    return m.values.sorted { $0.id < $1.id }
}

func inisial(_ nama: String) -> String {
    let h = nama.split(separator: " ").prefix(2).compactMap(\.first).map { String($0).uppercased() }.joined()
    return h.isEmpty ? "?" : h
}
