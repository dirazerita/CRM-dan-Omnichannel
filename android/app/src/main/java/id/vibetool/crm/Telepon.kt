package id.vibetool.crm

import android.Manifest
import android.annotation.SuppressLint
import android.app.NotificationManager
import android.app.PendingIntent
import android.app.Service
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.content.pm.ServiceInfo
import android.media.AudioDeviceInfo
import android.media.AudioManager
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.os.IBinder
import android.view.WindowManager
import android.webkit.JavascriptInterface
import android.webkit.PermissionRequest
import android.webkit.WebChromeClient
import android.webkit.WebResourceRequest
import android.webkit.WebView
import android.webkit.WebViewClient
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.VolumeUp
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.core.app.NotificationCompat
import androidx.core.app.ServiceCompat
import androidx.core.content.ContextCompat
import androidx.lifecycle.lifecycleScope
import kotlinx.coroutines.launch

/**
 * Layar telepon. Mesinnya sama dengan telepon di web, jadi antrean, tahan, alihkan, dan panggilan WhatsApp ikut jalan.
 * Yang dikerjakan di sini: izin mikrofon, pengeras suara, layar kunci, dan menjaga suara saat aplikasi ditinggal.
 */
class TeleponActivity : ComponentActivity() {
    companion object {
        fun buka(c: Context, angkat: Int = 0, kontak: Int = 0, chat: Int = 0, nomor: String? = null) = Intent(c, TeleponActivity::class.java)
            .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK).putExtra("angkat", angkat).putExtra("kontak", kontak).putExtra("chat", chat).putExtra("nomor", nomor)
    }

    private var alamat by mutableStateOf<String?>(null)
    private var galat by mutableStateOf<String?>(null)
    private var keras by mutableStateOf(false)
    private var web: WebView? = null
    private val audio by lazy { getSystemService(AudioManager::class.java) }
    private val izin = registerForActivityResult(ActivityResultContracts.RequestPermission()) { ok -> if (ok) muat() else galat = "Izin mikrofon diperlukan untuk menelepon. Nyalakan di Setelan aplikasi, lalu coba lagi." }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        if (Build.VERSION.SDK_INT >= 27) { setShowWhenLocked(true); setTurnScreenOn(true) }
        window.addFlags(WindowManager.LayoutParams.FLAG_KEEP_SCREEN_ON)
        if (App.simpanan.token == null) return finish()
        setContent {
            Tema {
                Halaman("Telepon", { finish() }, aksi = { IconButton({ pengeras(!keras) }) { Icon(Icons.AutoMirrored.Outlined.VolumeUp, if (keras) "Matikan pengeras suara" else "Nyalakan pengeras suara", tint = if (keras) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.onSurfaceVariant) } }) { mod ->
                    val u = alamat
                    Box(mod.fillMaxSize(), Alignment.Center) {
                        when {
                            galat != null -> Column(Modifier.padding(24.dp), Arrangement.spacedBy(12.dp), Alignment.CenterHorizontally) { Text(galat!!); Button({ minta() }) { Text("Coba lagi") } }
                            u == null -> CircularProgressIndicator()
                            else -> AndroidView({ halaman(it, u) }, Modifier.fillMaxSize())
                        }
                    }
                }
            }
        }
        minta()
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        setIntent(intent)
        val leg = intent.getIntExtra("angkat", 0)
        // Layar sudah terbuka: telepon yang berdering diangkat dari tombol di halaman ini.
        if (web == null || leg == 0) minta() else Pemberitahuan.hentikanDering(this, leg)
    }

    private fun minta() {
        galat = null
        if (ContextCompat.checkSelfPermission(this, Manifest.permission.RECORD_AUDIO) == PackageManager.PERMISSION_GRANTED) muat() else izin.launch(Manifest.permission.RECORD_AUDIO)
    }

    private fun muat() = lifecycleScope.launch {
        val leg = intent.getIntExtra("angkat", 0)
        if (leg > 0) Pemberitahuan.hentikanDering(this@TeleponActivity, leg)
        try {
            val u = Uri.parse(App.api.kirim<AlamatLayar>("telepon/layar").url)
            // Tautan harus menuju server tempat akun ini masuk.
            if (u.host != Uri.parse(App.simpanan.server).host) throw Gagal("Alamat layar telepon tidak cocok dengan server ini.")
            alamat = u.buildUpon().apply { listOf("angkat", "kontak", "chat").forEach { k -> intent.getIntExtra(k, 0).takeIf { it > 0 }?.let { appendQueryParameter(k, it.toString()) } }; intent.getStringExtra("nomor")?.let { appendQueryParameter("nomor", it) } }.build().toString()
        } catch (e: Exception) { galat = e.message ?: "Layar telepon belum bisa dibuka." }
    }

    @SuppressLint("SetJavaScriptEnabled")
    private fun halaman(c: Context, u: String) = WebView(c).apply {
        val asal = Uri.parse(App.simpanan.server)
        settings.javaScriptEnabled = true
        settings.domStorageEnabled = true
        settings.mediaPlaybackRequiresUserGesture = false
        settings.allowFileAccess = false
        webViewClient = object : WebViewClient() {
            // Halaman lain tidak pernah dibuka di sini, karena jendela ini memegang izin mikrofon.
            override fun shouldOverrideUrlLoading(v: WebView, r: WebResourceRequest) = r.url.host != asal.host || r.url.port != asal.port
        }
        webChromeClient = object : WebChromeClient() {
            override fun onPermissionRequest(r: PermissionRequest) = runOnUiThread { if (r.origin.host == asal.host && r.resources.contains(PermissionRequest.RESOURCE_AUDIO_CAPTURE)) r.grant(arrayOf(PermissionRequest.RESOURCE_AUDIO_CAPTURE)) else r.deny() }
        }
        addJavascriptInterface(Jembatan(), "CrmHP")
        loadUrl(u)
        web = this
    }

    inner class Jembatan {
        /** Dipanggil halaman telepon: siap, berdering, atau bicara. */
        @JavascriptInterface fun keadaan(s: String) = runOnUiThread { bicara(s == "bicara") }
    }

    private fun bicara(on: Boolean) {
        if (on) {
            audio.mode = AudioManager.MODE_IN_COMMUNICATION
            pengeras(keras)
            ContextCompat.startForegroundService(this, Intent(this, LayananTelepon::class.java))
        } else {
            audio.mode = AudioManager.MODE_NORMAL
            stopService(Intent(this, LayananTelepon::class.java))
        }
    }

    @Suppress("DEPRECATION")
    private fun pengeras(on: Boolean) {
        keras = on
        if (Build.VERSION.SDK_INT >= 31) {
            val jenis = if (on) AudioDeviceInfo.TYPE_BUILTIN_SPEAKER else AudioDeviceInfo.TYPE_BUILTIN_EARPIECE
            // Headset atau Bluetooth yang tersambung tetap didahulukan saat pengeras dimatikan.
            val alat = audio.availableCommunicationDevices
            val pilih = if (on) alat.firstOrNull { it.type == jenis } else alat.firstOrNull { it.type in setOf(AudioDeviceInfo.TYPE_BLUETOOTH_SCO, AudioDeviceInfo.TYPE_BLE_HEADSET, AudioDeviceInfo.TYPE_WIRED_HEADSET, AudioDeviceInfo.TYPE_USB_HEADSET) } ?: alat.firstOrNull { it.type == jenis }
            pilih?.let { audio.setCommunicationDevice(it) }
        } else audio.isSpeakerphoneOn = on
    }

    override fun onDestroy() {
        if (isFinishing) {
            bicara(false)
            if (Build.VERSION.SDK_INT >= 31) audio.clearCommunicationDevice()
        }
        web?.destroy()
        web = null
        super.onDestroy()
    }
}

/** Menjaga suara tetap mengalir saat layar dikunci atau aplikasi ditinggal di tengah telepon. */
class LayananTelepon : Service() {
    override fun onBind(i: Intent?): IBinder? = null

    override fun onStartCommand(i: Intent?, f: Int, id: Int): Int {
        val buka = PendingIntent.getActivity(this, 1, Intent(this, TeleponActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_SINGLE_TOP), PendingIntent.FLAG_IMMUTABLE)
        val n = NotificationCompat.Builder(this, Pemberitahuan.BICARA).setSmallIcon(R.drawable.ic_kabar).setContentTitle("Telepon sedang berlangsung").setContentText("Ketuk untuk kembali ke telepon").setOngoing(true).setCategory(NotificationCompat.CATEGORY_CALL).setContentIntent(buka).build()
        try {
            ServiceCompat.startForeground(this, 7, n, if (Build.VERSION.SDK_INT >= 30) ServiceInfo.FOREGROUND_SERVICE_TYPE_MICROPHONE else 0)
        } catch (e: Exception) { stopSelf() }
        return START_NOT_STICKY
    }

    override fun onTaskRemoved(i: Intent?) { getSystemService(NotificationManager::class.java).cancel(7); stopSelf() }
}
