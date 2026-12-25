package id.vibetool.crm

import android.Manifest
import android.graphics.Bitmap
import androidx.compose.ui.test.ExperimentalTestApi
import androidx.compose.ui.test.hasTestTag
import androidx.compose.ui.test.hasText
import androidx.compose.ui.test.junit4.createAndroidComposeRule
import androidx.compose.ui.test.onAllNodesWithTag
import androidx.compose.ui.test.onAllNodesWithText
import androidx.compose.ui.test.onFirst
import androidx.compose.ui.test.onNodeWithContentDescription
import androidx.compose.ui.test.onNodeWithTag
import androidx.compose.ui.test.onNodeWithText
import androidx.compose.ui.test.performClick
import androidx.compose.ui.test.performScrollTo
import androidx.compose.ui.test.performScrollToNode
import androidx.compose.ui.test.performTextClearance
import androidx.compose.ui.test.performTextInput
import androidx.compose.ui.test.performTouchInput
import androidx.compose.ui.test.percentOffset
import androidx.compose.ui.test.swipe
import androidx.test.platform.app.InstrumentationRegistry
import androidx.test.rule.GrantPermissionRule
import androidx.test.uiautomator.By
import androidx.test.uiautomator.UiDevice
import org.junit.Rule
import org.junit.Test
import java.io.File
import java.io.FileOutputStream

/** Alur nyata di emulator terhadap server Laravel yang berjalan di mesin yang sama. */
@OptIn(ExperimentalTestApi::class)
class AlurTest {
    @get:Rule(order = 0) val izin: GrantPermissionRule = GrantPermissionRule.grant(Manifest.permission.POST_NOTIFICATIONS, Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION, Manifest.permission.RECORD_AUDIO)
    @get:Rule(order = 1) val r = createAndroidComposeRule<MainActivity>()

    private fun tunggu(teks: String) = r.waitUntilAtLeastOneExists(hasText(teks, substring = true), 20_000)

    /** Dialog sistem emulator bisa menutupi aplikasi sesaat, jadi sentuhan yang ditolak dicoba lagi. */
    private fun tekan(aksi: () -> Unit) {
        repeat(4) {
            try { return aksi() } catch (e: AssertionError) {
                if (e.message?.contains("inject touch") != true) throw e
                UiDevice.getInstance(InstrumentationRegistry.getInstrumentation()).findObject(By.text("Wait"))?.click()
                Thread.sleep(1_500)
            }
        }
        aksi()
    }

    private fun foto(nama: String) {
        r.waitForIdle()
        Thread.sleep(700)
        val i = InstrumentationRegistry.getInstrumentation()
        val dir = File(i.targetContext.getExternalFilesDir(null), "gambar").apply { mkdirs() }
        FileOutputStream(File(dir, "$nama.png")).use { i.uiAutomation.takeScreenshot().compress(Bitmap.CompressFormat.PNG, 100, it) }
    }

    @Test fun masuk_balas_chat_dan_buka_semua_layar() {
        r.onNodeWithTag("server").performTextClearance()
        r.onNodeWithTag("server").performTextInput("http://10.0.2.2:8000")
        r.onNodeWithTag("email").performTextInput("owner@demo.test")
        r.onNodeWithTag("sandi").performTextInput("salah-sandi")
        r.onNodeWithText("Dibuat Oleh : Harindra Darmawan. Powered By Vibetool.Id").assertExists()
        r.onNodeWithText("Masuk").performScrollTo().performClick()
        tunggu("Email atau kata sandi salah.")
        foto("1-masuk")
        r.onNodeWithTag("sandi").performTextClearance()
        r.onNodeWithTag("sandi").performTextInput("demo12345")
        r.onNodeWithText("Masuk").performScrollTo().performClick()
        tunggu("Chat menunggu balasan")
        foto("2-beranda")

        r.onNodeWithText("Inbox").performClick()
        r.waitUntilAtLeastOneExists(hasTestTag("chat"), 20_000)
        foto("3-inbox")
        r.onAllNodesWithTag("chat").onFirst().performClick()
        r.waitUntilAtLeastOneExists(hasTestTag("balasan"), 20_000)
        r.onNodeWithTag("balasan").performTextInput("Halo, kami bantu ya. Dibalas dari HP.")
        r.onNodeWithTag("kirim").performClick()
        tunggu("Dibalas dari HP.")
        foto("4-chat")
        r.onNodeWithContentDescription("Kembali").performClick()

        r.onNodeWithText("Kontak").performClick()
        r.waitUntilAtLeastOneExists(hasTestTag("cari-kontak"), 20_000)
        r.onNodeWithTag("cari-kontak").performTextInput("Sari")
        tunggu("Sari Wulandari")
        r.onNodeWithText("Sari Wulandari").performClick()
        r.waitUntilAtLeastOneExists(hasTestTag("detail-kontak"), 20_000)
        r.onNodeWithTag("detail-kontak").performScrollToNode(hasText("Riwayat"))
        foto("5-kontak")
        r.onNodeWithContentDescription("Kembali").performClick()

        r.onNodeWithText("Tugas").performClick()
        tunggu("Belum selesai")
        foto("6-tugas")
        r.onNodeWithText("Lainnya").performClick()
        r.onNodeWithText("Pipeline").performClick()
        r.waitUntilAtLeastOneExists(hasText("Rp", substring = true), 20_000)
        foto("7-pipeline")
        r.onNodeWithContentDescription("Kembali").performClick()
        r.onNodeWithText("Telepon").performClick()
        tunggu("Terima telepon kantor")
        foto("8-telepon")
        r.onNodeWithText("Buka layar telepon").performClick()
        val hp = UiDevice.getInstance(InstrumentationRegistry.getInstrumentation())
        // Waktu Compose hanya berjalan lewat aturan uji, jadi menunggunya juga lewat aturan itu.
        val muncul = runCatching {
            r.waitUntil(60_000) {
                // Emulator yang lambat kadang menampilkan dialog "tidak menanggapi" di atas aplikasi.
                hp.findObject(By.text("Wait"))?.click()
                hp.hasObject(By.textContains("Terima telepon masuk"))
            }
        }.isSuccess
        if (!muncul) {
            // Isi layar ditulis ke pesan galat, karena gambar hasil uji tidak selalu bisa diunduh.
            val isi = java.io.ByteArrayOutputStream().also { hp.dumpWindowHierarchy(it) }.toString("UTF-8")
            error("Layar telepon tidak termuat. Isi layar: " + Regex("(?:text|content-desc)=\"([^\"]+)\"").findAll(isi).map { it.groupValues[1] }.joinToString(" | ").take(1500))
        }
        foto("8b-layar-telepon")
        hp.pressBack()
        // Layar telepon adalah jendela sendiri. Sentuhan ditolak selama jendela itu belum benar-benar tertutup.
        // Kedua layar punya tombol Kembali, jadi tunggu isi layar utama dulu supaya yang ditekan bukan milik layar telepon.
        r.waitUntil(30_000) { hp.findObject(By.text("Wait"))?.click(); r.onAllNodesWithText("Buka layar telepon").fetchSemanticsNodes(atLeastOneRootRequired = false).isNotEmpty() }
        hp.waitForIdle()
        tekan { r.onNodeWithContentDescription("Kembali").performClick() }
        r.waitUntilAtLeastOneExists(hasText("Kunjungan"), 20_000)
        tekan { r.onNodeWithText("Kunjungan").performClick() }
        tunggu("Rencana")
        foto("9-kunjungan")
        if (r.onAllNodesWithText("Selesaikan kunjungan").fetchSemanticsNodes().isNotEmpty()) {
            r.onNodeWithText("Selesaikan kunjungan").performClick()
            r.onNodeWithTag("hasil").performTextInput("Setuju pesan 10 kg")
            r.onNodeWithText("Minta tanda tangan pelanggan").performClick()
            r.onNodeWithTag("penanda").performTextInput("Pak Andi")
            r.onNodeWithTag("tanda-tangan").performScrollTo().performTouchInput { swipe(percentOffset(.1f, .7f), percentOffset(.8f, .3f), 500) }
            foto("9b-tanda-tangan")
            r.onNodeWithText("Selesai").performClick()
            tunggu("Setuju pesan 10 kg")
        }
        r.onNodeWithContentDescription("Kembali").performClick()
        r.onNodeWithText("Keluar").performClick()
        r.waitUntilAtLeastOneExists(hasTestTag("server"), 20_000)
    }
}
