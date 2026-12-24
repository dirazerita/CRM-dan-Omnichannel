package id.vibetool.crm

import android.net.Uri
import android.provider.OpenableColumns
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.PickVisualMediaRequest
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.Send
import androidx.compose.material.icons.outlined.AttachFile
import androidx.compose.material.icons.outlined.AutoAwesome
import androidx.compose.material.icons.outlined.Check
import androidx.compose.material.icons.outlined.DoneAll
import androidx.compose.material.icons.outlined.ErrorOutline
import androidx.compose.material.icons.outlined.MoreVert
import androidx.compose.material.icons.outlined.Search
import androidx.compose.material3.Badge
import androidx.compose.material3.DropdownMenu
import androidx.compose.material3.DropdownMenuItem
import androidx.compose.material3.FilledIconButton
import androidx.compose.material3.FilterChip
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.ListItem
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.LocalUriHandler
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.compose.viewModel
import androidx.navigation.NavController
import coil3.compose.AsyncImage
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext

private val saringan = listOf("open" to "Terbuka", "mine" to "Milik saya", "unassigned" to "Belum diambil", "bot" to "Dijawab bot", "resolved" to "Selesai")

@Composable
fun LayarInbox(nav: NavController) {
    var tampil by rememberSaveable { mutableStateOf("open") }
    var cari by rememberSaveable { mutableStateOf("") }
    var kata by rememberSaveable { mutableStateOf("") }
    LaunchedEffect(cari) { delay(350); kata = cari }
    val m = muat("inbox-$tampil-$kata") { App.api.ambil<DaftarChat>("inbox", "view" to tampil, "q" to kata) }
    LaunchedEffect(tampil, kata) { while (true) { delay(8_000); m.diam() } }
    Halaman("Inbox") { mod ->
        Column(mod) {
            OutlinedTextField(cari, { cari = it }, Modifier.fillMaxWidth().padding(horizontal = 16.dp), placeholder = { Text("Cari nama atau isi chat") }, leadingIcon = { Icon(Icons.Outlined.Search, null) }, singleLine = true, shape = RoundedCornerShape(14.dp))
            Row(Modifier.horizontalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 6.dp), Arrangement.spacedBy(8.dp)) { saringan.forEach { (k, n) -> FilterChip(tampil == k, { tampil = k }, { Text(n) }) } }
            Isi(m) { d ->
                if (d.items.isEmpty()) Kosong("Tidak ada percakapan", "Chat baru akan muncul di sini.")
                else LazyColumn(Modifier.fillMaxSize()) { itemsIndexed(d.items, key = { _, c -> c.id }) { _, c -> BarisInbox(c) { nav.navigate("chat/${c.id}") }; HorizontalDivider(color = MaterialTheme.colorScheme.outlineVariant) } }
            }
        }
    }
}

@Composable
private fun BarisInbox(c: BarisChat, buka: () -> Unit) = ListItem(
    modifier = Modifier.clickable(onClick = buka).testTag("chat"),
    leadingContent = { Avatar(c.name, c.hue) },
    headlineContent = { Text(c.name, fontWeight = if (c.unread > 0) FontWeight.Bold else FontWeight.Medium, maxLines = 1, overflow = TextOverflow.Ellipsis) },
    supportingContent = {
        Column(verticalArrangement = Arrangement.spacedBy(4.dp)) {
            Text((if (c.out) "Anda: " else "") + c.preview.orEmpty(), maxLines = 1, overflow = TextOverflow.Ellipsis)
            Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) { Lencana(c.channel); if (c.demo) LencanaDemo(); if (c.bot) Lencana("Bot"); if (c.late) Lencana("Terlambat", MaterialTheme.colorScheme.errorContainer, MaterialTheme.colorScheme.onErrorContainer) }
        }
    },
    trailingContent = { Column(horizontalAlignment = Alignment.End) { Text(c.at.orEmpty(), style = MaterialTheme.typography.labelSmall); if (c.unread > 0) Badge(containerColor = MaterialTheme.colorScheme.primary) { Text("${c.unread}") } } },
)

/** Isi satu percakapan. Pesan baru diambil tiap 4 detik selama layar terbuka. */
class ChatVm(private val id: Int) : ViewModel() {
    var pesan by mutableStateOf<List<Pesan>>(emptyList())
    var c by mutableStateOf<IsiChat?>(null)
    var galat by mutableStateOf<String?>(null)
    var kirimkan by mutableStateOf(false)

    init { viewModelScope.launch { segarkan() } }

    suspend fun segarkan() {
        try { val d = App.api.ambil<LayarChat>("inbox/$id"); pesan = gabung(pesan, d.messages); c = d.c ?: c; galat = null } catch (e: Exception) { galat = e.message }
    }

    fun kirim(teks: String, catatan: Boolean, file: UnggahFile?, hasil: (String?) -> Unit) = viewModelScope.launch {
        kirimkan = true
        try {
            val lampiran = file?.let { listOf(Api.badan("path" to it.path, "name" to it.name)) }
            val r = App.api.kirim<HasilKirim>("inbox/$id/pesan", *listOfNotNull("mode" to if (catatan) "note" else "reply", "body" to teks, lampiran?.let { "attachments" to it }).toTypedArray())
            pesan = gabung(pesan, r.messages)
            hasil(null)
        } catch (e: Exception) { hasil(e.message ?: "Pesan gagal dikirim.") }
        kirimkan = false
    }

    fun aksi(jenis: String, nilai: Any?, hasil: (String?) -> Unit) = viewModelScope.launch { try { App.api.lakukan("inbox/$id/aksi", "type" to jenis, "value" to nilai); segarkan(); hasil(null) } catch (e: Exception) { hasil(e.message) } }

    fun saran(isi: (String) -> Unit, gagal: (String) -> Unit) = viewModelScope.launch {
        try { isi(App.api.kirim<Saran>("inbox/$id/bantu", "kind" to "suggest").text) } catch (e: Exception) { gagal(e.message ?: "Saran belum tersedia.") }
    }
}

/** Satukan pesan lama dan baru tanpa ganda, urut dari yang paling lama. */
fun gabung(lama: List<Pesan>, baru: List<Pesan>): List<Pesan> = (lama.associateBy { it.id } + baru.associateBy { it.id }).values.sortedBy { it.id }

@Composable
fun LayarChat(nav: NavController, id: Int) {
    val vm = viewModel(key = "chat-$id") { ChatVm(id) }
    val kabar = LokalKabar.current
    val scope = rememberCoroutineScope()
    val konteks = LocalContext.current
    var teks by rememberSaveable { mutableStateOf("") }
    var catatan by rememberSaveable { mutableStateOf(false) }
    var file by remember { mutableStateOf<UnggahFile?>(null) }
    var menu by remember { mutableStateOf(false) }
    val daftar = rememberLazyListState()
    val beri: (String?) -> Unit = { if (it != null) scope.launch { kabar.showSnackbar(it) } }
    LaunchedEffect(id) { while (true) { delay(4_000); vm.segarkan() } }
    LaunchedEffect(vm.pesan.size) { if (vm.pesan.isNotEmpty()) daftar.animateScrollToItem(vm.pesan.size - 1) }
    val pilih = rememberLauncherForActivityResult(ActivityResultContracts.PickVisualMedia()) { uri: Uri? ->
        if (uri != null) scope.launch {
            try {
                val (nama, mime, isi) = withContext(Dispatchers.IO) {
                    val r = konteks.contentResolver
                    val n = r.query(uri, arrayOf(OpenableColumns.DISPLAY_NAME), null, null, null)?.use { if (it.moveToFirst()) it.getString(0) else null } ?: "foto.jpg"
                    Triple(n, r.getType(uri) ?: "image/jpeg", r.openInputStream(uri)!!.use { it.readBytes() })
                }
                file = App.api.unggah(nama, mime, isi)
            } catch (e: Exception) { beri(e.message) }
        }
    }
    val c = vm.c
    Halaman(c?.name ?: "Percakapan", { nav.popBackStack() }, sub = c?.let { it.channel + if (it.assignee != null) ", ${it.assignee}" else "" }, aksi = {
        if (c?.demo == true) LencanaDemo()
        Box {
            IconButton({ menu = true }) { Icon(Icons.Outlined.MoreVert, "Menu") }
            DropdownMenu(menu, { menu = false }) {
                val aku = App.simpanan.sesi?.user?.id
                if (c?.assigneeId != aku) DropdownMenuItem({ Text("Ambil percakapan ini") }, { menu = false; vm.aksi("assign", aku, beri) })
                if (c?.bot == true) DropdownMenuItem({ Text("Hentikan bot") }, { menu = false; vm.aksi("bot", 0, beri) })
                if (c?.status == "resolved") DropdownMenuItem({ Text("Buka lagi") }, { menu = false; vm.aksi("reopen", null, beri) })
                else DropdownMenuItem({ Text("Tandai selesai") }, { menu = false; vm.aksi("resolve", null) { if (it == null) nav.popBackStack() else beri(it) } })
                c?.contact?.let { k -> DropdownMenuItem({ Text("Lihat kontak") }, { menu = false; nav.navigate("kontak/${k.id}") }) }
            }
        }
    }) { mod ->
        Column(mod.imePadding()) {
            if (vm.pesan.isEmpty() && vm.galat != null) Kosong("Belum bisa dibuka", vm.galat!!)
            else LazyColumn(Modifier.weight(1f).fillMaxWidth(), daftar, PaddingValues(12.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                itemsIndexed(vm.pesan, key = { _, p -> p.id }) { i, p ->
                    if (i == 0 || vm.pesan[i - 1].day != p.day) Text(p.day, Modifier.fillMaxWidth().padding(vertical = 8.dp), style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant, textAlign = androidx.compose.ui.text.style.TextAlign.Center)
                    Gelembung(p)
                }
            }
            Surface(color = MaterialTheme.colorScheme.surfaceContainer) {
                Column(Modifier.navigationBarsPadding().padding(8.dp)) {
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
                        FilterChip(!catatan, { catatan = false }, { Text("Balas") }); FilterChip(catatan, { catatan = true }, { Text("Catatan internal") })
                        file?.let { FilterChip(true, { file = null }, { Text(it.name.take(18) + " (hapus)") }) }
                    }
                    Row(verticalAlignment = Alignment.Bottom) {
                        IconButton({ pilih.launch(PickVisualMediaRequest(ActivityResultContracts.PickVisualMedia.ImageAndVideo)) }) { Icon(Icons.Outlined.AttachFile, "Lampirkan foto") }
                        OutlinedTextField(teks, { teks = it }, Modifier.weight(1f).testTag("balasan"), placeholder = { Text(if (catatan) "Hanya dibaca tim" else "Tulis balasan") }, maxLines = 5, shape = RoundedCornerShape(18.dp))
                        if (teks.isBlank() && file == null) IconButton({ vm.saran({ teks = it }, { beri(it) }) }) { Icon(Icons.Outlined.AutoAwesome, "Saran balasan AI") }
                        else FilledIconButton({ val t = teks; vm.kirim(t, catatan, file) { if (it == null) { teks = ""; file = null } else beri(it) } }, enabled = !vm.kirimkan, modifier = Modifier.testTag("kirim")) { Icon(Icons.AutoMirrored.Outlined.Send, "Kirim") }
                    }
                }
            }
        }
    }
}

@Composable
private fun Gelembung(p: Pesan) {
    val w = MaterialTheme.colorScheme
    if (p.dir == "system") { Text("${p.text.orEmpty()}  ${p.at}", Modifier.fillMaxWidth(), style = MaterialTheme.typography.labelSmall, color = w.onSurfaceVariant, textAlign = androidx.compose.ui.text.style.TextAlign.Center); return }
    val masuk = p.dir == "in"
    val latar = when { p.dir == "note" -> w.tertiaryContainer; masuk -> w.surfaceContainer; else -> w.primaryContainer }
    val buka = LocalUriHandler.current
    Box(Modifier.fillMaxWidth(), if (masuk) Alignment.CenterStart else Alignment.CenterEnd) {
        Column(Modifier.widthIn(max = 300.dp).clip(RoundedCornerShape(16.dp)).background(latar).padding(horizontal = 12.dp, vertical = 8.dp), Arrangement.spacedBy(4.dp)) {
            if (!masuk && p.who != null) Text(if (p.dir == "note") "Catatan ${p.who}" else p.who, style = MaterialTheme.typography.labelSmall, color = w.onSurfaceVariant)
            p.files.forEach { f ->
                if (f.type in setOf("image", "sticker") && f.url != null) AsyncImage(f.url, f.name, Modifier.fillMaxWidth().heightIn(max = 260.dp).clip(RoundedCornerShape(10.dp)), contentScale = ContentScale.Fit)
                else Text(f.name, Modifier.clickable(enabled = f.url != null) { runCatching { buka.openUri(f.url!!) } }, color = w.primary, fontWeight = FontWeight.SemiBold)
            }
            if (!p.text.isNullOrBlank()) Text(p.text)
            if (p.options.isNotEmpty()) Row(Modifier.horizontalScroll(rememberScrollState()), Arrangement.spacedBy(6.dp)) { p.options.forEach { Lencana(it) } }
            Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(4.dp)) {
                Text(p.at, style = MaterialTheme.typography.labelSmall, color = w.onSurfaceVariant)
                if (!masuk && p.dir == "out") Icon(when (p.status) { "failed" -> Icons.Outlined.ErrorOutline; "delivered", "read" -> Icons.Outlined.DoneAll; else -> Icons.Outlined.Check }, p.status, Modifier.size(14.dp), tint = when (p.status) { "failed" -> w.error; "read" -> w.primary; else -> w.onSurfaceVariant })
            }
            if (p.error != null) Text(p.error, color = w.error, style = MaterialTheme.typography.labelSmall)
        }
    }
}
