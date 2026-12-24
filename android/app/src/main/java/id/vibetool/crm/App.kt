package id.vibetool.crm

import android.app.Application
import android.content.Context
import android.security.keystore.KeyGenParameterSpec
import android.security.keystore.KeyProperties
import android.util.Base64
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import java.security.KeyStore
import javax.crypto.Cipher
import javax.crypto.KeyGenerator
import javax.crypto.SecretKey
import javax.crypto.spec.GCMParameterSpec

class App : Application() {
    override fun onCreate() {
        super.onCreate()
        simpanan = Simpanan(this)
        api = Api({ simpanan.server }, { simpanan.token })
        Pemberitahuan.siapkan(this)
        if (simpanan.token != null) Push.siapkan(this)
    }

    companion object {
        lateinit var simpanan: Simpanan
        lateinit var api: Api
    }
}

/** Data masuk di perangkat. Token dikunci dengan Android Keystore. */
class Simpanan(c: Context) {
    private val p = c.getSharedPreferences("crm", Context.MODE_PRIVATE)
    var server: String
        get() = p.getString("server", null) ?: BuildConfig.SERVER
        set(v) = p.edit().putString("server", v).apply()

    var token: String? = p.getString("token", null)?.let(::buka)
        private set

    /** Dibaca layar untuk memilih antara halaman masuk dan isi aplikasi. */
    var sesi by mutableStateOf(p.getString("sesi", null)?.let { runCatching { Api.json.decodeFromString<Sesi>(it) }.getOrNull() }.takeIf { token != null })
        private set

    /** Isian Firebase milik server ini, supaya notifikasi bisa diterima sejak proses dimulai. */
    var firebase: IsianFirebase?
        get() = p.getString("firebase", null)?.let { runCatching { Api.json.decodeFromString<IsianFirebase>(it) }.getOrNull() }
        set(v) = p.edit().apply { if (v == null) remove("firebase") else putString("firebase", Api.json.encodeToString(IsianFirebase.serializer(), v)) }.apply()

    var kabarTerakhir: Int
        get() = p.getInt("kabar", 0)
        set(v) = p.edit().putInt("kabar", v).apply()
    var chatTerakhir: Long
        get() = p.getLong("chat", 0)
        set(v) = p.edit().putLong("chat", v).apply()

    fun masuk(s: Sesi) {
        token = s.token
        p.edit().putString("token", kunci(s.token)).putString("sesi", Api.json.encodeToString(Sesi.serializer(), s.copy(token = ""))).putInt("kabar", 0).putLong("chat", 0).apply()
        sesi = s.copy(token = "")
    }

    fun keluar() {
        token = null
        p.edit().remove("token").remove("sesi").remove("kabar").remove("chat").remove("firebase").apply()
        sesi = null
    }

    private fun kunciAes(): SecretKey {
        val ks = KeyStore.getInstance("AndroidKeyStore").apply { load(null) }
        (ks.getKey("crm", null) as? SecretKey)?.let { return it }
        return KeyGenerator.getInstance(KeyProperties.KEY_ALGORITHM_AES, "AndroidKeyStore").apply {
            init(KeyGenParameterSpec.Builder("crm", KeyProperties.PURPOSE_ENCRYPT or KeyProperties.PURPOSE_DECRYPT).setBlockModes(KeyProperties.BLOCK_MODE_GCM).setEncryptionPaddings(KeyProperties.ENCRYPTION_PADDING_NONE).build())
        }.generateKey()
    }

    private fun kunci(t: String): String {
        val c = Cipher.getInstance("AES/GCM/NoPadding").apply { init(Cipher.ENCRYPT_MODE, kunciAes()) }
        return Base64.encodeToString(c.iv + c.doFinal(t.toByteArray()), Base64.NO_WRAP)
    }

    private fun buka(t: String): String? = runCatching {
        val b = Base64.decode(t, Base64.NO_WRAP)
        val c = Cipher.getInstance("AES/GCM/NoPadding").apply { init(Cipher.DECRYPT_MODE, kunciAes(), GCMParameterSpec(128, b, 0, 12)) }
        String(c.doFinal(b, 12, b.size - 12))
    }.getOrNull()
}
