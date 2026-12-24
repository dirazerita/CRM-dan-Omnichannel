package id.vibetool.crm

import android.Manifest
import android.annotation.SuppressLint
import android.content.Context
import android.content.pm.PackageManager
import android.location.Location
import android.location.LocationManager
import android.os.Build
import android.os.CancellationSignal
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxHeight
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.CallMade
import androidx.compose.material.icons.automirrored.outlined.CallMissed
import androidx.compose.material.icons.automirrored.outlined.CallReceived
import androidx.compose.material.icons.automirrored.outlined.Logout
import androidx.compose.material.icons.outlined.Add
import androidx.compose.material.icons.outlined.Business
import androidx.compose.material.icons.outlined.Call
import androidx.compose.material.icons.outlined.Place
import androidx.compose.material.icons.outlined.ViewKanban
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.DropdownMenu
import androidx.compose.material3.DropdownMenuItem
import androidx.compose.material3.FilterChip
import androidx.compose.material3.FloatingActionButton
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.ListItem
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.core.content.ContextCompat
import androidx.core.location.LocationManagerCompat
import androidx.navigation.NavController
import kotlinx.coroutines.launch
import kotlinx.coroutines.suspendCancellableCoroutine
import kotlinx.coroutines.withTimeoutOrNull
import java.util.UUID
import kotlin.coroutines.resume

@Composable
fun LayarTugas(nav: NavController) {
    var selesai by remember { mutableStateOf(false) }
    var tambah by remember { mutableStateOf(false) }
    val m = muat("tugas-$selesai") { App.api.ambil<DaftarTugas>("tugas", "done" to if (selesai) 1 else 0) }
    Halaman("Tugas", tombol = { FloatingActionButton({ tambah = true }) { Icon(Icons.Outlined.Add, "Tambah tugas") } }) { mod ->
        Column(mod) {
            Row(Modifier.padding(horizontal = 16.dp), Arrangement.spacedBy(8.dp)) { FilterChip(!selesai, { selesai = false }, { Text("Belum selesai") }); FilterChip(selesai, { selesai = true }, { Text("Selesai") }) }
            Isi(m) { d -> if (d.items.isEmpty()) Kosong(if (selesai) "Belum ada tugas yang selesai" else "Semua tugas beres") else LazyColumn(Modifier.fillMaxSize()) { items(d.items, key = { it.id }) { BarisTugas(it) { m.ulang() }; HorizontalDivider(color = MaterialTheme.colorScheme.outlineVariant) } } }
        }
    }
    if (tambah) Tanya("Tugas baru", "Apa yang perlu dikerjakan?", "Simpan", { tambah = false }) { App.api.kirim<IdBaru>("tugas", "title" to it); tambah = false; m.ulang() }
}

/** Kotak isian satu kalimat. Kesalahan dari server tampil di kotak yang sama. */
@Composable
fun Tanya(judul: String, label: String, tombol: String, tutup: () -> Unit, kirim: suspend (String) -> Unit) {
    var teks by remember { mutableStateOf("") }
    var galat by remember { mutableStateOf<String?>(null) }
    var sibuk by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()
    AlertDialog(tutup, { TextButton({ sibuk = true; scope.launch { try { kirim(teks.trim()) } catch (e: Exception) { galat = e.message }; sibuk = false } }, enabled = teks.isNotBlank() && !sibuk) { Text(tombol) } }, dismissButton = { TextButton(tutup) { Text("Batal") } }, title = { Text(judul) }, text = {
        Column { OutlinedTextField(teks, { teks = it }, label = { Text(label) }, minLines = 2); galat?.let { Text(it, color = MaterialTheme.colorScheme.error) } }
    })
}

@Composable
fun LayarDeal(nav: NavController) {
    val m = muat("deal") { App.api.ambil<PapanDeal>("deal") }
    val kabar = LokalKabar.current
    val scope = rememberCoroutineScope()
    var kalah by remember { mutableStateOf<DealRingkas?>(null) }
    fun ubah(d: DealRingkas, vararg isi: Pair<String, Any?>, teks: String) = scope.launch { try { App.api.lakukan("deal/${d.id}", *isi); m.ulang(); kabar.showSnackbar(teks) } catch (e: Exception) { kabar.showSnackbar(e.message ?: "Gagal") } }
    Halaman("Pipeline", { nav.popBackStack() }, sub = m.data?.pipeline) { mod ->
        Isi(m, mod) { d ->
            LazyRow(Modifier.fillMaxSize(), contentPadding = PaddingValues(12.dp), horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                items(d.stages, key = { it.id }) { t ->
                    Column(Modifier.width(280.dp).fillMaxHeight()) {
                        Row(Modifier.fillMaxWidth().padding(6.dp), Arrangement.SpaceBetween) { Text("${t.name} (${t.deals.size})", fontWeight = FontWeight.Bold); Text(t.total, color = MaterialTheme.colorScheme.onSurfaceVariant) }
                        LazyColumn(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            items(t.deals, key = { it.id }) { x ->
                                var menu by remember { mutableStateOf(false) }
                                Card(Modifier.fillMaxWidth().clickable { menu = true }, colors = CardDefaults.cardColors(MaterialTheme.colorScheme.surfaceContainer)) {
                                    Column(Modifier.padding(12.dp), Arrangement.spacedBy(3.dp)) { Text(x.title, fontWeight = FontWeight.Medium); x.contact?.let { Text(it, color = MaterialTheme.colorScheme.onSurfaceVariant, style = MaterialTheme.typography.bodySmall) }; Text(x.value, fontWeight = FontWeight.Bold) }
                                    DropdownMenu(menu, { menu = false }) {
                                        if (App.simpanan.sesi?.can?.editDeals == true) {
                                            d.stages.filter { it.id != t.id }.forEach { s -> DropdownMenuItem({ Text("Pindah ke ${s.name}") }, { menu = false; ubah(x, "stage_id" to s.id, teks = "Dipindah ke ${s.name}") }) }
                                            DropdownMenuItem({ Text("Tandai menang") }, { menu = false; ubah(x, "status" to "won", teks = "Deal menang") })
                                            DropdownMenuItem({ Text("Tandai kalah") }, { menu = false; kalah = x })
                                        }
                                        x.contactId?.let { k -> DropdownMenuItem({ Text("Lihat kontak") }, { menu = false; nav.navigate("kontak/$k") }) }
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
    }
    kalah?.let { x -> Tanya("Deal kalah", "Alasan", "Simpan", { kalah = null }) { App.api.lakukan("deal/${x.id}", "status" to "lost", "reason" to it); kalah = null; m.ulang() } }
}

@Composable
fun LayarTelepon(nav: NavController) {
    val c = LocalContext.current
    val m = muat("telepon") { App.api.ambil<DaftarTelepon>("telepon") }
    val kabar = LokalKabar.current
    val scope = rememberCoroutineScope()
    Halaman("Telepon", { nav.popBackStack() }) { mod ->
        Isi(m, mod) { d ->
            LazyColumn(Modifier.fillMaxSize()) {
                item {
                    Column(Modifier.padding(16.dp), Arrangement.spacedBy(6.dp)) {
                        Text("Terima telepon kantor di HP ini", fontWeight = FontWeight.Bold)
                        Text(when (d.mode) { "app" -> "Aplikasi ini berdering saat ada telepon masuk."; "hp" -> "Telepon masuk diteruskan ke nomor HP di profil Anda. Tekan 1 saat mengangkat."; "browser" -> "Sekarang berdering di browser. Pilih di bawah untuk memindahkannya."; else -> "Anda sedang tidak menerima telepon." }, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        Row(Modifier.horizontalScroll(rememberScrollState()), Arrangement.spacedBy(8.dp)) {
                            listOf("app" to "Di aplikasi ini", "hp" to "Ke nomor HP", "off" to "Mati").forEach { (k, n) -> FilterChip(d.mode == k, { scope.launch { try { App.api.lakukan("telepon/mode", "mode" to k); m.diam() } catch (e: Exception) { kabar.showSnackbar(e.message ?: "Gagal") } } }, { Text(n) }) }
                        }
                        Button({ c.startActivity(TeleponActivity.buka(c)) }, Modifier.fillMaxWidth()) { Text("Buka layar telepon") }
                    }
                    HorizontalDivider(color = MaterialTheme.colorScheme.outlineVariant)
                }
                items(d.items, key = { it.id }) { x ->
                    ListItem(modifier = Modifier.clickable(enabled = x.contactId != null) { nav.navigate("kontak/${x.contactId}") }, leadingContent = { Icon(if (x.missed) Icons.AutoMirrored.Outlined.CallMissed else if (x.masuk) Icons.AutoMirrored.Outlined.CallReceived else Icons.AutoMirrored.Outlined.CallMade, null, tint = if (x.missed) MaterialTheme.colorScheme.error else MaterialTheme.colorScheme.primary) },
                        headlineContent = { Text(x.name) }, supportingContent = { Text(listOfNotNull(if (x.whatsapp) "WhatsApp" else null, x.status, x.duration).joinToString(", ")) }, trailingContent = { Column { Text(x.at, style = MaterialTheme.typography.labelSmall); if (x.demo) LencanaDemo("Latihan") } })
                    HorizontalDivider(color = MaterialTheme.colorScheme.outlineVariant)
                }
            }
        }
    }
}

/** Lokasi sekarang dari GPS atau jaringan, paling lama 20 detik. */
@SuppressLint("MissingPermission")
private suspend fun lokasi(c: Context): Location? {
    val lm = c.getSystemService(LocationManager::class.java)
    val penyedia = listOf(LocationManager.GPS_PROVIDER, LocationManager.NETWORK_PROVIDER).filter { runCatching { lm.isProviderEnabled(it) }.getOrDefault(false) }
    for (p in penyedia) {
        val l = withTimeoutOrNull(10_000) { suspendCancellableCoroutine<Location?> { k -> val b = CancellationSignal(); k.invokeOnCancellation { b.cancel() }; LocationManagerCompat.getCurrentLocation(lm, p, b, ContextCompat.getMainExecutor(c)) { k.resume(it) } } }
        if (l != null) return l
    }
    return penyedia.firstNotNullOfOrNull { lm.getLastKnownLocation(it) }?.takeIf { System.currentTimeMillis() - it.time < 5 * 60_000 }
}

@Composable
fun LayarKunjungan(nav: NavController) {
    val m = muat("kunjungan") { App.api.ambil<DaftarKunjungan>("kunjungan") }
    val c = LocalContext.current
    val kabar = LokalKabar.current
    val scope = rememberCoroutineScope()
    var sibuk by remember { mutableStateOf(false) }
    var keluar by remember { mutableStateOf<Kunjungan?>(null) }
    var tujuan by remember { mutableStateOf<Kunjungan?>(null) }
    fun checkin(v: Kunjungan) = scope.launch {
        sibuk = true
        val l = lokasi(c)
        if (l == null) kabar.showSnackbar("Lokasi belum terbaca. Nyalakan GPS lalu coba lagi.")
        else if (Build.VERSION.SDK_INT >= 31 && l.isMock) kabar.showSnackbar("Lokasi palsu terdeteksi. Matikan aplikasi pengubah lokasi.")
        else try { App.api.lakukan("kunjungan/masuk", "visit_id" to v.id, "lat" to l.latitude, "lng" to l.longitude, "accuracy" to l.accuracy.toInt(), "client_uuid" to UUID.randomUUID()); m.diam(); kabar.showSnackbar("Check-in tercatat") } catch (e: Exception) { kabar.showSnackbar(e.message ?: "Gagal") }
        sibuk = false
    }
    val izin = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { h -> if (h.values.any { it }) tujuan?.let { checkin(it) } else scope.launch { kabar.showSnackbar("Izin lokasi diperlukan untuk check-in.") } }
    fun mulai(v: Kunjungan) { tujuan = v; if (ContextCompat.checkSelfPermission(c, Manifest.permission.ACCESS_FINE_LOCATION) == PackageManager.PERMISSION_GRANTED) checkin(v) else izin.launch(arrayOf(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION)) }
    Halaman("Kunjungan", { nav.popBackStack() }) { mod ->
        Isi(m, mod) { d ->
            LazyColumn(Modifier.fillMaxSize(), contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                d.open?.let { v -> item { KartuKunjungan(v) { Text("Masuk ${v.masuk}", style = MaterialTheme.typography.bodySmall); Button({ keluar = v }, Modifier.fillMaxWidth()) { Text("Selesaikan kunjungan") } } } }
                item { Text("Rencana", fontWeight = FontWeight.Bold) }
                if (d.planned.isEmpty()) item { Text("Belum ada kunjungan yang dijadwalkan.", color = MaterialTheme.colorScheme.onSurfaceVariant) }
                items(d.planned, key = { it.id }) { v -> KartuKunjungan(v) { Button({ mulai(v) }, Modifier.fillMaxWidth(), enabled = !sibuk && d.open == null) { Text(if (sibuk && tujuan?.id == v.id) "Membaca lokasi" else "Check-in di sini") } } }
                if (d.done.isNotEmpty()) item { Text("Selesai", fontWeight = FontWeight.Bold) }
                items(d.done, key = { it.id }) { v -> KartuKunjungan(v) { v.result?.let { Text(it) } } }
            }
        }
    }
    keluar?.let { v -> SelesaikanKunjungan({ keluar = null }) { hasil, nama, gambar -> val l = if (ContextCompat.checkSelfPermission(c, Manifest.permission.ACCESS_FINE_LOCATION) == PackageManager.PERMISSION_GRANTED) lokasi(c) else null; App.api.lakukan("kunjungan/${v.id}/keluar", "result" to hasil, "lat" to l?.latitude, "lng" to l?.longitude, "signer_name" to nama, "signature" to gambar); keluar = null; m.diam(); kabar.showSnackbar("Kunjungan selesai") } }
}

@Composable
private fun KartuKunjungan(v: Kunjungan, isi: @Composable () -> Unit) = Card(Modifier.fillMaxWidth(), colors = CardDefaults.cardColors(MaterialTheme.colorScheme.surfaceContainer)) {
    Column(Modifier.padding(16.dp), Arrangement.spacedBy(6.dp)) {
        Text(v.contact ?: "Pelanggan", fontWeight = FontWeight.Bold)
        Text(listOfNotNull(v.purpose, v.planned ?: v.masuk).joinToString(", "), color = MaterialTheme.colorScheme.onSurfaceVariant)
        if (v.address.isNotBlank()) Text(v.address, style = MaterialTheme.typography.bodySmall)
        isi()
    }
}

@Composable
fun LayarLainnya(nav: NavController) {
    val s = App.simpanan.sesi ?: return
    val c = LocalContext.current
    val kabar = LokalKabar.current
    val scope = rememberCoroutineScope()
    var status by remember { mutableStateOf(s.user.status) }
    var ruang by remember { mutableStateOf(false) }
    Halaman("Lainnya") { mod ->
        LazyColumn(mod) {
            item {
                ListItem(leadingContent = { Avatar(s.user.name) }, headlineContent = { Text(s.user.name, fontWeight = FontWeight.Bold) }, supportingContent = { Text(s.user.email) })
                Row(Modifier.horizontalScroll(rememberScrollState()).padding(horizontal = 16.dp), Arrangement.spacedBy(8.dp)) {
                    listOf("online" to "Siap menerima chat", "away" to "Istirahat", "offline" to "Tidak bertugas").forEach { (k, n) -> FilterChip(status == k, { scope.launch { try { App.api.lakukan("status", "status" to k); status = k } catch (e: Exception) { kabar.showSnackbar(e.message ?: "Gagal") } } }, { Text(n) }) }
                }
                HorizontalDivider(Modifier.padding(top = 8.dp), color = MaterialTheme.colorScheme.outlineVariant)
                if (s.can.deals) ListItem({ Text("Pipeline") }, Modifier.clickable { nav.navigate("deal") }, leadingContent = { Icon(Icons.Outlined.ViewKanban, null) })
                if (s.can.calls) ListItem({ Text("Telepon") }, Modifier.clickable { nav.navigate("telepon") }, leadingContent = { Icon(Icons.Outlined.Call, null) })
                if (s.can.deals) ListItem({ Text("Kunjungan") }, Modifier.clickable { nav.navigate("kunjungan") }, leadingContent = { Icon(Icons.Outlined.Place, null) })
                if (s.workspaces.size > 1) ListItem({ Text("Ganti ruang kerja") }, Modifier.clickable { ruang = true }, supportingContent = { Text(s.workspace.name) }, leadingContent = { Icon(Icons.Outlined.Business, null) })
                ListItem({ Text("Keluar") }, Modifier.clickable { scope.launch { runCatching { App.api.lakukan("keluar") }; Pemberitahuan.berhenti(c); App.simpanan.keluar() } }, leadingContent = { Icon(Icons.AutoMirrored.Outlined.Logout, null) })
                Text("Versi ${BuildConfig.VERSION_NAME}, server ${App.simpanan.server.substringAfter("://")}", Modifier.padding(16.dp, 16.dp, 16.dp, 0.dp), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                Merek(Modifier.fillMaxWidth())
            }
        }
    }
    if (ruang) AlertDialog({ ruang = false }, { TextButton({ ruang = false }) { Text("Tutup") } }, title = { Text("Ruang kerja") }, text = {
        Column { s.workspaces.forEach { w -> ListItem({ Text(w.name, fontWeight = if (w.id == s.workspace.id) FontWeight.Bold else FontWeight.Normal) }, Modifier.clickable { scope.launch { try { App.simpanan.masuk(App.api.kirim<Sesi>("ruang/${w.id}")) } catch (e: Exception) { kabar.showSnackbar(e.message ?: "Gagal") }; ruang = false } }) } }
    })
}
