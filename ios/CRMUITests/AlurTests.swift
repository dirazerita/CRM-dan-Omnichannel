import XCTest

/// Alur nyata di simulator terhadap server Laravel yang berjalan di mesin yang sama.
final class AlurTests: XCTestCase {
    private let app = XCUIApplication()
    private func foto(_ n: String) { sleep(1); let a = XCTAttachment(screenshot: XCUIScreen.main.screenshot()); a.name = n; a.lifetime = .keepAlways; add(a) }
    private func ada(_ e: XCUIElement, _ t: String) { XCTAssertTrue(e.waitForExistence(timeout: 25), t) }
    private func isi(_ id: String, _ t: String, rahasia: Bool = false) { let e = rahasia ? app.secureTextFields[id] : app.textFields[id]; ada(e, id); e.tap(); e.typeText(t) }

    func testMasukBalasChatDanBukaSemuaLayar() throws {
        continueAfterFailure = false
        app.launchArguments = ["-uji-bersih", "-server", "", "-AppleLanguages", "(id)"]
        app.launch()
        isi("server", "http://127.0.0.1:8000")
        isi("email", "owner@demo.test")
        isi("sandi", "demo12345\n", rahasia: true)
        foto("1-masuk")
        if app.buttons["masuk"].exists { app.buttons["masuk"].tap() }
        ada(app.staticTexts["Chat menunggu balasan"], "beranda"); foto("2-beranda")
        app.tabBars.buttons["Inbox"].tap()
        let chat = app.buttons["chat"].firstMatch
        ada(chat, "daftar chat"); foto("3-inbox"); chat.tap()
        let b = app.descendants(matching: .any)["balasan"].firstMatch
        ada(b, "kotak balasan"); b.tap(); b.typeText("Halo dari iPhone.")
        app.buttons["kirim"].tap()
        ada(app.staticTexts["Halo dari iPhone."], "pesan terkirim"); foto("4-chat")
        app.navigationBars.buttons.element(boundBy: 0).tap()
        app.tabBars.buttons["Kontak"].tap()
        ada(app.navigationBars["Kontak"], "kontak"); sleep(2); foto("5-kontak")
        app.tabBars.buttons["Tugas"].tap(); ada(app.navigationBars["Tugas"], "tugas"); sleep(1); foto("6-tugas")
        app.tabBars.buttons["Lainnya"].tap()
        for n in ["Pipeline", "Telepon", "Kunjungan"] { let x = app.buttons[n].firstMatch; ada(x, n); x.tap(); ada(app.navigationBars[n], n); sleep(2); foto("7-\(n)"); app.navigationBars.buttons.element(boundBy: 0).tap() }
        app.buttons["Keluar"].firstMatch.tap()
        ada(app.textFields["server"], "kembali ke layar masuk")
    }
}
