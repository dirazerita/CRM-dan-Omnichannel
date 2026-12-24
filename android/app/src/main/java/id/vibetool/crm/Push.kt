package id.vibetool.crm

import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import com.google.firebase.FirebaseApp
import com.google.firebase.FirebaseOptions
import com.google.firebase.messaging.FirebaseMessaging
import com.google.firebase.messaging.FirebaseMessagingService
import com.google.firebase.messaging.RemoteMessage
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.launch
import kotlinx.coroutines.suspendCancellableCoroutine
import kotlin.coroutines.resume
import kotlin.coroutines.resumeWithException

/**
 * Notifikasi seketika lewat Firebase. Isiannya diambil dari server yang dipakai masuk,
 * jadi satu APK bisa dipakai untuk server siapa pun. Tanpa isian, pemeriksaan 15 menitan tetap jalan.
 */
object Push {
    val kerja = CoroutineScope(SupervisorJob() + Dispatchers.IO)

    /** Dipanggil saat proses dimulai, karena pesan bisa datang ketika aplikasi sedang mati. */
    fun siapkan(c: Context): Boolean {
        if (FirebaseApp.getApps(c).isNotEmpty()) return true
        val f = App.simpanan.firebase ?: return false
        return runCatching {
            FirebaseApp.initializeApp(c, FirebaseOptions.Builder().setProjectId(f.projectId).setApplicationId(f.appId).setApiKey(f.apiKey).setGcmSenderId(f.senderId).build())
        }.isSuccess
    }

    suspend fun daftar(c: Context) {
        val baru = App.api.ambil<IsianPush>("push").fcm
        val lama = App.simpanan.firebase
        App.simpanan.firebase = baru
        if (baru == null) return
        // Pindah ke server dengan proyek Firebase lain: sambungan lama dilepas dulu.
        if (lama != null && lama != baru) FirebaseApp.getApps(c).forEach { it.delete() }
        if (!siapkan(c)) return
        val token = suspendCancellableCoroutine<String> { k -> FirebaseMessaging.getInstance().token.addOnCompleteListener { t -> if (t.isSuccessful) k.resume(t.result) else k.resumeWithException(t.exception ?: IllegalStateException("Firebase belum siap")) } }
        kirim(token)
    }

    suspend fun kirim(token: String) = App.api.lakukan("push", "platform" to "android", "token" to token)
}

class LayananPush : FirebaseMessagingService() {
    override fun onNewToken(token: String) {
        if (App.simpanan.token != null) Push.kerja.launch { runCatching { Push.kirim(token) } }
    }

    override fun onMessageReceived(m: RemoteMessage) {
        if (App.simpanan.token == null) return
        val d = m.data
        val leg = d["leg"]?.toIntOrNull() ?: 0
        when (d["kind"]) {
            "telepon" -> Pemberitahuan.dering(this, leg, d["title"] ?: "Telepon masuk", d["body"].orEmpty())
            "telepon-selesai" -> Pemberitahuan.hentikanDering(this, leg)
            else -> Pemberitahuan.kabar(this, d["title"] ?: "CRM", d["body"].orEmpty(), d["chat"]?.toIntOrNull())
        }
    }
}

/** Tombol Tolak di notifikasi telepon masuk. */
class TolakTelepon : BroadcastReceiver() {
    override fun onReceive(c: Context, i: Intent) {
        val leg = i.getIntExtra("leg", 0)
        Pemberitahuan.hentikanDering(c, leg)
        val tunggu = goAsync()
        Push.kerja.launch { runCatching { App.api.lakukan("telepon/tolak/$leg") }; tunggu.finish() }
    }
}
