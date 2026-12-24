package id.vibetool.crm

import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Notifications
import androidx.compose.material3.Badge
import androidx.compose.material3.BadgedBox
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.ListItem
import androidx.compose.material3.ListItemDefaults
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.navigation.NavController
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

@Composable
fun LayarBeranda(nav: NavController) {
    val m = muat("beranda") { App.api.ambil<Beranda>("beranda") }
    LaunchedEffect(Unit) { while (true) { delay(30_000); m.diam() } }
    val d = m.data
    Halaman(d?.workspace?.name ?: App.simpanan.sesi?.workspace?.name ?: "Beranda", sub = d?.let { "Halo, ${it.user.name}" }, aksi = {
        if (d?.workspace?.demo == true) LencanaDemo("Ruang demo")
        IconButton({ nav.navigate("kabar") }) { BadgedBox({ if ((d?.unread ?: 0) > 0) Badge { Text("${d!!.unread}") } }) { Icon(Icons.Outlined.Notifications, "Kabar") } }
    }) { mod ->
        Isi(m, mod) { b ->
            LazyColumn(Modifier.fillMaxSize(), contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                items(b.cards.chunked(2)) { dua ->
                    Row(horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                        dua.forEach { k ->
                            Card(Modifier.weight(1f).clickable { when (k.key) { "inbox", "tasks" -> nav.pindahTab(if (k.key == "tasks") "tugas" else "inbox"); "deals" -> nav.navigate("deal"); "calls" -> nav.navigate("telepon") } }, colors = CardDefaults.cardColors(MaterialTheme.colorScheme.surfaceContainer)) {
                                Column(Modifier.padding(16.dp)) { Text(k.label, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant); Text(k.value, style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.Bold) }
                            }
                        }
                        if (dua.size == 1) Column(Modifier.weight(1f)) {}
                    }
                }
                item {
                    Card(colors = CardDefaults.cardColors(MaterialTheme.colorScheme.surfaceContainer)) {
                        Row(Modifier.fillMaxWidth().padding(start = 16.dp, end = 8.dp, top = 8.dp), Arrangement.SpaceBetween, Alignment.CenterVertically) { Text("Tugas berikutnya", fontWeight = FontWeight.Bold); TextButton({ nav.pindahTab("tugas") }) { Text("Lihat semua") } }
                        if (b.tasks.isEmpty()) Text("Tidak ada tugas yang menunggu.", Modifier.padding(16.dp), color = MaterialTheme.colorScheme.onSurfaceVariant)
                        b.tasks.forEach { BarisTugas(it) { m.ulang() } }
                    }
                }
                item { Merek(Modifier.fillMaxWidth()) }
            }
        }
    }
}

@Composable
fun BarisTugas(t: Tugas, selesai: () -> Unit) {
    val scope = rememberCoroutineScope()
    val kabar = LokalKabar.current
    ListItem(
        colors = ListItemDefaults.colors(containerColor = Color.Transparent),
        leadingContent = {
            androidx.compose.material3.Checkbox(t.done, {
                scope.launch { try { App.api.lakukan("tugas/${t.id}/selesai"); selesai(); kabar.showSnackbar(if (t.done) "Tugas dibuka lagi" else "Tugas selesai") } catch (e: Exception) { kabar.showSnackbar(e.message ?: "Gagal") } }
            })
        },
        headlineContent = { Text(t.title) },
        supportingContent = { Text(listOfNotNull(t.type, t.contact, t.due).joinToString(", "), color = if (t.late) MaterialTheme.colorScheme.error else MaterialTheme.colorScheme.onSurfaceVariant) },
    )
}

@Composable
fun LayarKabar(nav: NavController) {
    val m = muat("kabar") { App.api.ambil<DaftarKabar>("kabar") }
    val scope = rememberCoroutineScope()
    Halaman("Kabar", { nav.popBackStack() }, aksi = { TextButton({ scope.launch { runCatching { App.api.lakukan("kabar/baca") }; m.ulang() } }) { Text("Tandai dibaca") } }) { mod ->
        Isi(m, mod) { d ->
            if (d.items.isEmpty()) Kosong("Belum ada kabar") else LazyColumn(Modifier.fillMaxSize()) {
                items(d.items, key = { it.id }) { k ->
                    ListItem(
                        modifier = Modifier.clickable(enabled = k.conversation != null) { nav.navigate("chat/${k.conversation}") },
                        headlineContent = { Text(k.title, fontWeight = if (k.read) FontWeight.Normal else FontWeight.Bold) }, supportingContent = { k.body?.let { Text(it) } }, trailingContent = { Text(k.at, style = MaterialTheme.typography.labelSmall) },
                    )
                    HorizontalDivider(color = MaterialTheme.colorScheme.outlineVariant)
                }
            }
        }
    }
}
