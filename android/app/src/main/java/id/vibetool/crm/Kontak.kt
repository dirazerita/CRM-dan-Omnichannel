package id.vibetool.crm

import android.content.Intent
import android.net.Uri
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Add
import androidx.compose.material.icons.outlined.Call
import androidx.compose.material.icons.outlined.Forum
import androidx.compose.material.icons.outlined.Search
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.FloatingActionButton
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.ListItem
import androidx.compose.material3.ListItemDefaults
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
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
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import androidx.navigation.NavController
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import kotlinx.serialization.Serializable

@Serializable data class IdBaru(val id: Int)

@Composable
fun LayarKontak(nav: NavController) {
    var cari by rememberSaveable { mutableStateOf("") }
    var kata by rememberSaveable { mutableStateOf("") }
    var tambah by remember { mutableStateOf(false) }
    LaunchedEffect(cari) { delay(350); kata = cari }
    val m = muat("kontak-$kata") { App.api.ambil<DaftarKontak>("kontak", "q" to kata) }
    Halaman("Kontak", tombol = { if (App.simpanan.sesi?.can?.editContacts == true) FloatingActionButton({ tambah = true }) { Icon(Icons.Outlined.Add, "Tambah kontak") } }) { mod ->
        Column(mod) {
            OutlinedTextField(cari, { cari = it }, Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 4.dp).testTag("cari-kontak"), placeholder = { Text("Cari nama atau nomor") }, leadingIcon = { Icon(Icons.Outlined.Search, null) }, singleLine = true, shape = RoundedCornerShape(14.dp))
            Isi(m) { d ->
                if (d.items.isEmpty()) Kosong("Kontak tidak ditemukan")
                else LazyColumn(Modifier.fillMaxSize()) {
                    items(d.items, key = { it.id }) { k ->
                        ListItem(modifier = Modifier.clickable { nav.navigate("kontak/${k.id}") }, leadingContent = { Avatar(k.name) }, headlineContent = { Text(k.name, fontWeight = FontWeight.Medium) }, supportingContent = { Text(listOfNotNull(k.phone, k.city).joinToString(", ")) }, trailingContent = { k.tags.firstOrNull()?.let { Lencana(it) } })
                        HorizontalDivider(color = MaterialTheme.colorScheme.outlineVariant)
                    }
                    if (d.more) item { Text("Ketik nama untuk mencari kontak lain.", Modifier.padding(16.dp), color = MaterialTheme.colorScheme.onSurfaceVariant) }
                }
            }
        }
    }
    if (tambah) TambahKontak({ tambah = false }) { tambah = false; m.ulang(); nav.navigate("kontak/$it") }
}

@Composable
private fun TambahKontak(tutup: () -> Unit, jadi: (Int) -> Unit) {
    var nama by remember { mutableStateOf("") }
    var hp by remember { mutableStateOf("") }
    var kota by remember { mutableStateOf("") }
    var galat by remember { mutableStateOf<String?>(null) }
    val scope = rememberCoroutineScope()
    AlertDialog(tutup, {
        TextButton({ scope.launch { try { jadi(App.api.kirim<IdBaru>("kontak", "name" to nama, "phone" to hp.ifBlank { null }, "city" to kota.ifBlank { null }).id) } catch (e: Exception) { galat = e.message } } }, enabled = nama.isNotBlank()) { Text("Simpan") }
    }, dismissButton = { TextButton(tutup) { Text("Batal") } }, title = { Text("Kontak baru") }, text = {
        Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
            OutlinedTextField(nama, { nama = it }, label = { Text("Nama") }, singleLine = true)
            OutlinedTextField(hp, { hp = it }, label = { Text("Nomor HP") }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone))
            OutlinedTextField(kota, { kota = it }, label = { Text("Kota") }, singleLine = true)
            galat?.let { Text(it, color = MaterialTheme.colorScheme.error) }
        }
    })
}

@Composable
private fun Kotak(judul: String, isi: @Composable () -> Unit) = Card(Modifier.fillMaxWidth(), colors = CardDefaults.cardColors(MaterialTheme.colorScheme.surfaceContainer)) {
    Text(judul, Modifier.padding(start = 16.dp, top = 14.dp, end = 16.dp, bottom = 4.dp), fontWeight = FontWeight.Bold)
    isi()
}

@Composable
fun LayarDetailKontak(nav: NavController, id: Int) {
    val m = muat("kontak-id-$id") { App.api.ambil<DetailKontak>("kontak/$id") }
    val c = LocalContext.current
    val bening = ListItemDefaults.colors(containerColor = Color.Transparent)
    Halaman(m.data?.name ?: "Kontak", { nav.popBackStack() }, sub = m.data?.phone) { mod ->
        Isi(m, mod) { d ->
            LazyColumn(Modifier.fillMaxSize().testTag("detail-kontak"), contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                item {
                    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(14.dp)) {
                        Avatar(d.name, ukuran = 60.dp)
                        Column(verticalArrangement = Arrangement.spacedBy(4.dp)) { Text(d.name, style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold); d.email?.let { Text(it, color = MaterialTheme.colorScheme.onSurfaceVariant) }; Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) { d.tags.take(3).forEach { Lencana(it) } } }
                    }
                }
                if (d.dial != null || d.chats.isNotEmpty()) item {
                    Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                        d.dial?.let { n -> Button({ c.startActivity(Intent(Intent.ACTION_DIAL, Uri.parse("tel:$n"))) }, Modifier.weight(1f)) { Icon(Icons.Outlined.Call, null); Text("Telepon", Modifier.padding(start = 8.dp)) } }
                        d.chats.firstOrNull()?.let { x -> OutlinedButton({ nav.navigate("chat/${x.id}") }, Modifier.weight(1f)) { Icon(Icons.Outlined.Forum, null); Text("Buka chat", Modifier.padding(start = 8.dp)) } }
                    }
                }
                if (d.dial != null && App.simpanan.sesi?.can?.calls == true) item { OutlinedButton({ c.startActivity(TeleponActivity.buka(c, kontak = d.id)) }, Modifier.fillMaxWidth()) { Icon(Icons.Outlined.Call, null); Text("Telepon dengan nomor kantor", Modifier.padding(start = 8.dp)) } }
                if (d.facts.isNotEmpty()) item { Kotak("Data") { Column(Modifier.padding(16.dp, 4.dp, 16.dp, 16.dp), Arrangement.spacedBy(8.dp)) { d.facts.forEach { Row { Text(it.label, Modifier.width(110.dp), color = MaterialTheme.colorScheme.onSurfaceVariant); Text(it.value) } } } } }
                if (d.chats.isNotEmpty()) item { Kotak("Percakapan") { d.chats.forEach { x -> ListItem({ Text(x.channel) }, Modifier.clickable { nav.navigate("chat/${x.id}") }, supportingContent = { Text(x.text.orEmpty(), maxLines = 1) }, colors = bening) } } }
                if (d.deals.isNotEmpty()) item { Kotak("Deal") { d.deals.forEach { x -> ListItem({ Text(x.title) }, supportingContent = { Text(x.stage.orEmpty()) }, trailingContent = { Text(x.value, fontWeight = FontWeight.Bold) }, colors = bening) } } }
                if (d.history.isNotEmpty()) item { Kotak("Riwayat") { d.history.forEach { x -> ListItem({ Text(x.title) }, supportingContent = { Text(x.at) }, colors = bening) } } }
            }
        }
    }
}
