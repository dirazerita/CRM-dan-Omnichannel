package id.vibetool.crm

import androidx.compose.foundation.background
import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.outlined.ArrowBack
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Scaffold
import androidx.compose.material3.ScaffoldDefaults
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TopAppBar
import androidx.compose.material3.darkColorScheme
import androidx.compose.material3.lightColorScheme
import androidx.compose.material3.pulltorefresh.PullToRefreshBox
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.compose.viewModel
import kotlinx.coroutines.launch

private val terang = lightColorScheme(
    primary = Color(0xFF0B6B53), onPrimary = Color.White, primaryContainer = Color(0xFFD3EDE3), onPrimaryContainer = Color(0xFF05392C),
    secondary = Color(0xFF3F5F55), secondaryContainer = Color(0xFFDDEBE5), onSecondaryContainer = Color(0xFF16302A),
    background = Color(0xFFF3F6F4), onBackground = Color(0xFF13201B), surface = Color(0xFFF3F6F4), onSurface = Color(0xFF13201B), surfaceVariant = Color(0xFFE3EAE6), onSurfaceVariant = Color(0xFF56665F),
    surfaceContainer = Color.White, surfaceContainerLow = Color.White, surfaceContainerHigh = Color(0xFFECF1EE), outlineVariant = Color(0xFFD9E2DD), error = Color(0xFFB91C3C),
)
private val gelap = darkColorScheme(
    primary = Color(0xFF6FD3B6), onPrimary = Color(0xFF00382A), primaryContainer = Color(0xFF14503F), onPrimaryContainer = Color(0xFFCBF3E5),
    secondary = Color(0xFFA9CBBF), secondaryContainer = Color(0xFF24382F), onSecondaryContainer = Color(0xFFD5E8E0),
    background = Color(0xFF0D1412), onBackground = Color(0xFFE7EFEB), surface = Color(0xFF0D1412), onSurface = Color(0xFFE7EFEB), surfaceVariant = Color(0xFF26332E), onSurfaceVariant = Color(0xFF9DAFA7),
    surfaceContainer = Color(0xFF141D1A), surfaceContainerLow = Color(0xFF141D1A), surfaceContainerHigh = Color(0xFF1D2924), outlineVariant = Color(0xFF2B3A34), error = Color(0xFFFB7F95),
)

@Composable
fun Tema(isi: @Composable () -> Unit) = MaterialTheme(if (isSystemInDarkTheme()) gelap else terang) { Surface(color = MaterialTheme.colorScheme.background, content = isi) }

/** Pemuat data umum: sedang memuat, berhasil, atau gagal dengan kalimat yang jelas. */
class Muat<T>(private val ambil: suspend () -> T) : ViewModel() {
    var data by mutableStateOf<T?>(null)
    var galat by mutableStateOf<String?>(null)
    var sibuk by mutableStateOf(false)

    init { ulang() }

    fun ulang() {
        if (sibuk) return
        sibuk = true
        viewModelScope.launch { diam(); sibuk = false }
    }

    /** Muat ulang tanpa tanda berputar, dipakai saat menyegarkan berkala. */
    suspend fun diam() {
        try { data = ambil(); galat = null } catch (e: Exception) {
            if (e is Gagal && e.kode == 401) App.simpanan.keluar()
            galat = e.message ?: "Terjadi kesalahan."
        }
    }
}

@Composable
fun <T> muat(kunci: String, ambil: suspend () -> T): Muat<T> = viewModel(key = kunci) { Muat(ambil) }

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun Halaman(judul: String, kembali: (() -> Unit)? = null, sub: String? = null, aksi: @Composable () -> Unit = {}, tombol: @Composable () -> Unit = {}, isi: @Composable (Modifier) -> Unit) {
    Scaffold(
        contentWindowInsets = ScaffoldDefaults.contentWindowInsets,
        floatingActionButton = tombol,
        topBar = {
            TopAppBar(
                title = { Column { Text(judul, fontWeight = FontWeight.Bold, maxLines = 1, overflow = TextOverflow.Ellipsis); if (sub != null) Text(sub, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant, maxLines = 1, overflow = TextOverflow.Ellipsis) } },
                navigationIcon = { if (kembali != null) IconButton(onClick = kembali) { Icon(Icons.AutoMirrored.Outlined.ArrowBack, "Kembali") } },
                actions = { aksi() },
            )
        },
    ) { isi(Modifier.padding(it).fillMaxSize()) }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun <T> Isi(m: Muat<T>, modifier: Modifier = Modifier, isi: @Composable (T) -> Unit) {
    PullToRefreshBox(isRefreshing = m.sibuk && m.data != null, onRefresh = m::ulang, modifier = modifier.fillMaxSize()) {
        val d = m.data
        when {
            d != null -> isi(d)
            m.galat != null -> Kosong("Belum bisa dibuka", m.galat!!) { Button(onClick = m::ulang) { Text("Coba lagi") } }
            else -> Box(Modifier.fillMaxSize(), Alignment.Center) { CircularProgressIndicator() }
        }
    }
}

@Composable
fun Kosong(judul: String, teks: String = "", aksi: @Composable () -> Unit = {}) {
    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(32.dp), Arrangement.spacedBy(10.dp, Alignment.CenterVertically), Alignment.CenterHorizontally) {
        Text(judul, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
        if (teks.isNotEmpty()) Text(teks, textAlign = TextAlign.Center, color = MaterialTheme.colorScheme.onSurfaceVariant)
        aksi()
    }
}

@Composable
fun Avatar(nama: String, hue: Int = (nama.hashCode() and 0x7fffffff) % 360, ukuran: Dp = 44.dp) {
    Box(Modifier.size(ukuran).clip(CircleShape).background(Color.hsl(hue.toFloat(), 0.42f, 0.38f)), Alignment.Center) {
        Text(inisial(nama), color = Color.White, fontWeight = FontWeight.Bold, style = MaterialTheme.typography.labelLarge)
    }
}

fun inisial(nama: String): String = nama.split(' ').filter { it.isNotBlank() }.take(2).joinToString("") { it.first().uppercase() }.ifEmpty { "?" }

@Composable
fun Lencana(teks: String, latar: Color = MaterialTheme.colorScheme.secondaryContainer, warna: Color = MaterialTheme.colorScheme.onSecondaryContainer) =
    Text(teks, Modifier.clip(RoundedCornerShape(6.dp)).background(latar).padding(horizontal = 7.dp, vertical = 2.dp), color = warna, style = MaterialTheme.typography.labelSmall, fontWeight = FontWeight.SemiBold)

/** Tanda bahwa data ini simulasi, bukan pesan atau telepon sungguhan. */
@Composable
fun LencanaDemo(teks: String = "Demo") = Lencana(teks, Color(0xFFF5E1D0), Color(0xFF8A4106))

@Composable
fun Merek(modifier: Modifier = Modifier) = Text(androidx.compose.ui.res.stringResource(R.string.merek), modifier.padding(16.dp), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant, textAlign = TextAlign.Center)
