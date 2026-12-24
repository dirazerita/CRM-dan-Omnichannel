package id.vibetool.crm

import android.Manifest
import android.content.Intent
import android.os.Build
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.consumeWindowInsets
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.padding
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.Contacts
import androidx.compose.material.icons.outlined.Forum
import androidx.compose.material.icons.outlined.Home
import androidx.compose.material.icons.outlined.Menu
import androidx.compose.material.icons.outlined.TaskAlt
import androidx.compose.material3.Icon
import androidx.compose.material3.NavigationBar
import androidx.compose.material3.NavigationBarItem
import androidx.compose.material3.Scaffold
import androidx.compose.material3.SnackbarHost
import androidx.compose.material3.SnackbarHostState
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.runtime.staticCompositionLocalOf
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalContext
import androidx.navigation.NavController
import androidx.navigation.NavType
import androidx.navigation.compose.NavHost
import androidx.navigation.compose.composable
import androidx.navigation.compose.currentBackStackEntryAsState
import androidx.navigation.compose.rememberNavController
import androidx.navigation.navArgument

val LokalKabar = staticCompositionLocalOf { SnackbarHostState() }

class MainActivity : ComponentActivity() {
    private var bukaChat by mutableIntStateOf(0)

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        if (savedInstanceState == null) bukaChat = intent.getIntExtra("chat", 0)
        setContent {
            Tema {
                val kabar = remember { SnackbarHostState() }
                CompositionLocalProvider(LokalKabar provides kabar) {
                    if (App.simpanan.sesi == null) LayarMasuk() else Utama(bukaChat) { bukaChat = 0 }
                }
            }
        }
    }

    override fun onNewIntent(intent: Intent) {
        super.onNewIntent(intent)
        bukaChat = intent.getIntExtra("chat", 0)
    }
}

private data class Tab(val rute: String, val nama: String, val ikon: ImageVector)

@Composable
private fun Utama(bukaChat: Int, sudahDibuka: () -> Unit) {
    val nav = rememberNavController()
    val c = LocalContext.current
    val izin = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) {}
    LaunchedEffect(Unit) {
        Pemberitahuan.mulai(c)
        if (Build.VERSION.SDK_INT >= 33) izin.launch(Manifest.permission.POST_NOTIFICATIONS)
    }
    LaunchedEffect(bukaChat) { if (bukaChat > 0) { nav.navigate("chat/$bukaChat"); sudahDibuka() } }
    val boleh = App.simpanan.sesi?.can ?: Boleh()
    val tab = listOfNotNull(
        Tab("beranda", "Beranda", Icons.Outlined.Home),
        Tab("inbox", "Inbox", Icons.Outlined.Forum).takeIf { boleh.inbox },
        Tab("kontak", "Kontak", Icons.Outlined.Contacts).takeIf { boleh.contacts },
        Tab("tugas", "Tugas", Icons.Outlined.TaskAlt),
        Tab("lainnya", "Lainnya", Icons.Outlined.Menu),
    )
    val di = nav.currentBackStackEntryAsState().value?.destination?.route
    Scaffold(
        snackbarHost = { SnackbarHost(LokalKabar.current) },
        bottomBar = {
            if (di == null || tab.any { it.rute == di }) NavigationBar {
                tab.forEach { t -> NavigationBarItem(selected = di == t.rute, onClick = { nav.pindahTab(t.rute) }, icon = { Icon(t.ikon, null) }, label = { Text(t.nama) }) }
            }
        },
    ) { ruang ->
        Box(Modifier.padding(bottom = ruang.calculateBottomPadding()).consumeWindowInsets(ruang).fillMaxSize()) {
            NavHost(nav, "beranda") {
                composable("beranda") { LayarBeranda(nav) }
                composable("inbox") { LayarInbox(nav) }
                composable("chat/{id}", listOf(navArgument("id") { type = NavType.IntType })) { LayarChat(nav, it.arguments!!.getInt("id")) }
                composable("kontak") { LayarKontak(nav) }
                composable("kontak/{id}", listOf(navArgument("id") { type = NavType.IntType })) { LayarDetailKontak(nav, it.arguments!!.getInt("id")) }
                composable("tugas") { LayarTugas(nav) }
                composable("deal") { LayarDeal(nav) }
                composable("telepon") { LayarTelepon(nav) }
                composable("kunjungan") { LayarKunjungan(nav) }
                composable("kabar") { LayarKabar(nav) }
                composable("lainnya") { LayarLainnya(nav) }
            }
        }
    }
}

fun NavController.pindahTab(rute: String) = navigate(rute) {
    popUpTo("beranda") { saveState = true }
    launchSingleTop = true
    restoreState = true
}
