import XCTest
@testable import CRM

final class ApiTests: XCTestCase {
    func testAlamatDirapikanDanHttpBiasaDitolak() {
        XCTAssertEqual(Akun.alamat(" crm.contoh.com/ "), "https://crm.contoh.com")
        XCTAssertEqual(Akun.alamat("http://127.0.0.1:8000/"), "http://127.0.0.1:8000")
        XCTAssertNil(Akun.alamat("http://crm.contoh.com"))
        XCTAssertNil(Akun.alamat("  "))
    }

    func testKalimatKesalahan() {
        XCTAssertEqual(Akun.kalimat(Data(#"{"message":"x","errors":{"title":["Judul wajib diisi."]}}"#.utf8), 422), "Judul wajib diisi.")
        XCTAssertEqual(Akun.kalimat(Data(#"{"message":"SQLSTATE"}"#.utf8), 500), "Server sedang bermasalah. Coba lagi.")
    }

    func testPesanDigabungTanpaGandaDanUrut() {
        func p(_ id: Int, _ s: String) -> Pesan { Pesan(id: id, dir: "out", status: s) }
        let h = gabung([p(1, "sent"), p(3, "sent")], [p(3, "read"), p(2, "sent")])
        XCTAssertEqual(h.map(\.id), [1, 2, 3])
        XCTAssertEqual(h.last?.status, "read")
        XCTAssertEqual(inisial("Sari Wulandari Putri"), "SW")
    }

    func testMerek() { XCTAssertEqual(MEREK, "Dibuat Oleh : Harindra Darmawan. Powered By Vibetool.Id") }
}
