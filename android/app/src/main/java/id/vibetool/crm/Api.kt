package id.vibetool.crm

import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import kotlinx.serialization.json.Json
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonNull
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.contentOrNull
import kotlinx.serialization.json.jsonObject
import kotlinx.serialization.json.jsonPrimitive
import okhttp3.HttpUrl.Companion.toHttpUrlOrNull
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.MediaType.Companion.toMediaTypeOrNull
import okhttp3.MultipartBody
import okhttp3.OkHttpClient
import okhttp3.Request
import okhttp3.RequestBody
import okhttp3.RequestBody.Companion.toRequestBody
import java.io.IOException
import java.util.concurrent.TimeUnit

/** Kesalahan dengan kalimat yang siap dibaca pengguna. */
class Gagal(message: String, val kode: Int = 0) : Exception(message)

/** Pintu ke server. Semua permintaan membawa token perangkat ini. */
class Api(private val server: () -> String, private val token: () -> String?, private val http: OkHttpClient = klien) {
    companion object {
        val json = Json { ignoreUnknownKeys = true; explicitNulls = false; coerceInputValues = true }
        val klien: OkHttpClient by lazy { OkHttpClient.Builder().connectTimeout(15, TimeUnit.SECONDS).readTimeout(40, TimeUnit.SECONDS).build() }

        /** Rapikan alamat yang diketik: tambah https bila belum ada, buang garis miring di ujung. */
        fun alamat(ketikan: String): String? {
            val t = ketikan.trim().trimEnd('/')
            if (t.isEmpty()) return null
            val lengkap = if (t.startsWith("http://") || t.startsWith("https://")) t else "https://$t"
            val u = lengkap.toHttpUrlOrNull() ?: return null
            val lokal = u.host in setOf("10.0.2.2", "localhost", "127.0.0.1")
            if (!u.isHttps && !lokal) return null
            return lengkap
        }

        fun badan(vararg isi: Pair<String, Any?>): JsonObject = JsonObject(isi.associate { (k, v) -> k to nilai(v) })

        private fun nilai(v: Any?): JsonElement = when (v) {
            null -> JsonNull
            is JsonElement -> v
            is Boolean -> JsonPrimitive(v)
            is Number -> JsonPrimitive(v)
            is List<*> -> JsonArray(v.map(::nilai))
            else -> JsonPrimitive(v.toString())
        }
    }

    suspend inline fun <reified T> ambil(jalur: String, vararg q: Pair<String, Any?>): T = json.decodeFromString(minta("GET", jalur, q = q.toList()))
    suspend inline fun <reified T> kirim(jalur: String, vararg isi: Pair<String, Any?>): T = json.decodeFromString(minta("POST", jalur, badan(*isi).toString().toRequestBody("application/json".toMediaType())))
    suspend fun lakukan(jalur: String, vararg isi: Pair<String, Any?>) { minta("POST", jalur, badan(*isi).toString().toRequestBody("application/json".toMediaType())) }

    suspend fun unggah(nama: String, mime: String, isi: ByteArray): UnggahFile {
        val b = MultipartBody.Builder().setType(MultipartBody.FORM).addFormDataPart("file", nama, isi.toRequestBody(mime.toMediaTypeOrNull())).build()
        return json.decodeFromString(minta("POST", "unggah", b))
    }

    suspend fun minta(cara: String, jalur: String, isi: RequestBody? = null, q: List<Pair<String, Any?>> = emptyList()): String = withContext(Dispatchers.IO) {
        val u = "${server()}/api/v1/app/$jalur".toHttpUrlOrNull() ?: throw Gagal("Alamat server tidak benar.")
        val url = u.newBuilder().apply { q.forEach { (k, v) -> if (v != null && v.toString().isNotEmpty()) addQueryParameter(k, v.toString()) } }.build()
        val r = Request.Builder().url(url).header("Accept", "application/json").apply { token()?.let { header("Authorization", "Bearer $it") } }.method(cara, isi).build()
        val res = try { http.newCall(r).execute() } catch (e: IOException) { throw Gagal("Tidak bisa terhubung ke server. Periksa internet Anda.") }
        res.use {
            val teks = it.body?.string().orEmpty()
            if (!it.isSuccessful) throw Gagal(pesan(teks, it.code), it.code)
            if (it.header("Content-Type")?.contains("json") != true) throw Gagal("Alamat itu bukan server CRM ini.")
            teks
        }
    }

    private fun pesan(teks: String, kode: Int): String {
        val o = runCatching { json.parseToJsonElement(teks).jsonObject }.getOrNull()
        val pertama = (o?.get("errors") as? JsonObject)?.values?.firstOrNull()?.let { (it as? JsonArray)?.firstOrNull()?.jsonPrimitive?.contentOrNull }
        val utama = o?.get("message")?.let { runCatching { it.jsonPrimitive.contentOrNull }.getOrNull() }
        return pertama ?: utama?.takeIf { it.isNotBlank() && kode < 500 } ?: when (kode) {
            401 -> "Sesi habis. Masuk lagi."
            403 -> "Peran Anda tidak punya izin untuk ini."
            404 -> "Data tidak ditemukan."
            else -> "Server sedang bermasalah. Coba lagi."
        }
    }
}
