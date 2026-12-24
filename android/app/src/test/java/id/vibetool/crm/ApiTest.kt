package id.vibetool.crm

import kotlinx.coroutines.runBlocking
import okhttp3.mockwebserver.MockResponse
import okhttp3.mockwebserver.MockWebServer
import org.junit.After
import org.junit.Assert.assertEquals
import org.junit.Assert.assertNull
import org.junit.Assert.assertTrue
import org.junit.Before
import org.junit.Test

class ApiTest {
    private val server = MockWebServer()
    private lateinit var api: Api

    @Before fun mulai() { server.start(); api = Api({ server.url("/").toString().trimEnd('/') }, { "crm_uji" }) }
    @After fun selesai() = server.shutdown()

    private fun json(isi: String, kode: Int = 200) = server.enqueue(MockResponse().setResponseCode(kode).setHeader("Content-Type", "application/json").setBody(isi))

    @Test fun `token dikirim dan data asing diabaikan`() = runBlocking {
        json("""{"items":[{"id":7,"name":"Sari","preview":"Halo","at":"10:00","unread":2,"type":"whatsapp","channel":"WA","demo":true,"baru":{"x":1},"assignee":null}],"more":false,"counts":{}}""")
        val d = api.ambil<DaftarChat>("inbox", "view" to "open", "q" to "")
        assertEquals("Sari", d.items[0].name)
        val r = server.takeRequest()
        assertEquals("Bearer crm_uji", r.getHeader("Authorization"))
        assertEquals("/api/v1/app/inbox?view=open", r.path)
    }

    @Test fun `kesalahan formulir memakai kalimat dari server`() = runBlocking {
        json("""{"message":"Data salah","errors":{"title":["Judul wajib diisi."]}}""", 422)
        val e = runCatching { api.lakukan("tugas", "title" to "") }.exceptionOrNull() as Gagal
        assertEquals("Judul wajib diisi.", e.message)
        assertEquals(422, e.kode)
    }

    @Test fun `kesalahan server tidak menampilkan isi teknis`() = runBlocking {
        json("""{"message":"SQLSTATE[42S02]"}""", 500)
        assertEquals("Server sedang bermasalah. Coba lagi.", runCatching { api.lakukan("x") }.exceptionOrNull()?.message)
    }

    @Test fun `halaman biasa ditolak dengan jelas`() = runBlocking {
        server.enqueue(MockResponse().setHeader("Content-Type", "text/html").setBody("<html>"))
        assertEquals("Alamat itu bukan server CRM ini.", runCatching { api.lakukan("beranda") }.exceptionOrNull()?.message)
    }

    @Test fun `alamat server dirapikan dan http biasa ditolak`() {
        assertEquals("https://crm.contoh.com", Api.alamat(" crm.contoh.com/ "))
        assertEquals("http://10.0.2.2:8000", Api.alamat("http://10.0.2.2:8000/"))
        assertNull(Api.alamat("http://crm.contoh.com"))
        assertNull(Api.alamat("  "))
    }

    @Test fun `pesan digabung tanpa ganda dan tetap urut`() {
        fun p(id: Int, s: String) = Pesan(id = id, dir = "out", status = s)
        val h = gabung(listOf(p(1, "sent"), p(3, "sent")), listOf(p(3, "read"), p(2, "sent")))
        assertEquals(listOf(1, 2, 3), h.map { it.id })
        assertEquals("read", h.last().status)
        assertTrue(inisial("Sari Wulandari Putri") == "SW")
    }
}
