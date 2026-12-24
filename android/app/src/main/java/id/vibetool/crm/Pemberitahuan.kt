package id.vibetool.crm

import android.Manifest
import android.annotation.SuppressLint
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.os.Build
import androidx.core.app.NotificationCompat
import androidx.core.app.NotificationManagerCompat
import androidx.core.content.ContextCompat
import androidx.work.Constraints
import androidx.work.CoroutineWorker
import androidx.work.ExistingPeriodicWorkPolicy
import androidx.work.NetworkType
import androidx.work.PeriodicWorkRequestBuilder
import androidx.work.WorkManager
import androidx.work.WorkerParameters
import java.util.concurrent.TimeUnit

/** Pemberitahuan chat dan tugas. Tanpa layanan push, server ditanya tiap 15 menit saat aplikasi tertutup. */
object Pemberitahuan {
    private const val CHAT = "chat"
    private const val UMUM = "umum"

    fun siapkan(c: Context) {
        val m = c.getSystemService(NotificationManager::class.java)
        m.createNotificationChannel(NotificationChannel(CHAT, "Chat pelanggan", NotificationManager.IMPORTANCE_HIGH))
        m.createNotificationChannel(NotificationChannel(UMUM, "Tugas dan kabar", NotificationManager.IMPORTANCE_DEFAULT))
    }

    fun mulai(c: Context) {
        val kerja = PeriodicWorkRequestBuilder<PeriksaKabar>(15, TimeUnit.MINUTES).setConstraints(Constraints.Builder().setRequiredNetworkType(NetworkType.CONNECTED).build()).build()
        WorkManager.getInstance(c).enqueueUniquePeriodicWork("kabar", ExistingPeriodicWorkPolicy.KEEP, kerja)
    }

    fun berhenti(c: Context) = WorkManager.getInstance(c).cancelUniqueWork("kabar")

    /** Tanya server lalu tampilkan yang baru. Pertama kali hanya mencatat posisi, supaya tidak membanjiri. */
    suspend fun periksa(c: Context, api: Api, s: Simpanan) {
        val awal = s.kabarTerakhir == 0
        val d: DaftarKabar = api.ambil("kabar", "after" to s.kabarTerakhir, "since" to s.chatTerakhir)
        if (!awal) {
            d.chats.forEach { tampil(c, CHAT, 100_000 + it.id, it.name, it.text ?: "Pesan baru", it.id) }
            d.items.filter { !it.read }.forEach { tampil(c, UMUM, it.id, it.title, it.body.orEmpty(), it.conversation) }
        }
        s.kabarTerakhir = maxOf(d.last, 1)
        s.chatTerakhir = d.now
    }

    @SuppressLint("MissingPermission")
    private fun tampil(c: Context, kanal: String, id: Int, judul: String, isi: String, chat: Int?) {
        if (Build.VERSION.SDK_INT >= 33 && ContextCompat.checkSelfPermission(c, Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) return
        val i = Intent(c, MainActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_SINGLE_TOP or Intent.FLAG_ACTIVITY_CLEAR_TOP).putExtra("chat", chat ?: 0)
        val p = PendingIntent.getActivity(c, id, i, PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE)
        NotificationManagerCompat.from(c).notify(id, NotificationCompat.Builder(c, kanal).setSmallIcon(R.drawable.ic_kabar).setContentTitle(judul).setContentText(isi).setStyle(NotificationCompat.BigTextStyle().bigText(isi)).setAutoCancel(true).setContentIntent(p).build())
    }
}

class PeriksaKabar(c: Context, p: WorkerParameters) : CoroutineWorker(c, p) {
    override suspend fun doWork(): Result {
        if (App.simpanan.token == null) return Result.success()
        return try {
            Pemberitahuan.periksa(applicationContext, App.api, App.simpanan)
            Result.success()
        } catch (e: Gagal) {
            if (e.kode == 401) { App.simpanan.keluar(); Result.success() } else Result.retry()
        }
    }
}
