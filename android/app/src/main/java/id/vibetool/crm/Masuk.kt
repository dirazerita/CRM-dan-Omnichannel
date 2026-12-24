package id.vibetool.crm

import android.os.Build
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Button
import androidx.compose.material3.MaterialTheme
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
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardCapitalization
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.launch

@Composable
fun LayarMasuk(sambungan: Pair<String, String>? = null) {
    var server by rememberSaveable { mutableStateOf(App.simpanan.server) }
    var pakaiKode by rememberSaveable { mutableStateOf(false) }
    var kodeWeb by rememberSaveable { mutableStateOf("") }
    LaunchedEffect(sambungan) { sambungan?.let { server = it.first; kodeWeb = it.second; pakaiKode = true } }
    var email by rememberSaveable { mutableStateOf("") }
    var sandi by remember { mutableStateOf("") }
    var kode by remember { mutableStateOf("") }
    var butuhKode by remember { mutableStateOf(false) }
    var galat by remember { mutableStateOf<String?>(null) }
    var sibuk by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()

    fun masuk() {
        val a = Api.alamat(server) ?: run { galat = "Tulis alamat server dengan https, misalnya crm.bisnisanda.com"; return }
        if (pakaiKode && kodeWeb.isBlank()) { galat = "Isi kode dari web."; return }
        if (!pakaiKode && (email.isBlank() || sandi.isBlank())) { galat = "Isi email dan kata sandi."; return }
        App.simpanan.server = a
        sibuk = true
        galat = null
        scope.launch {
            val alat = "${Build.MANUFACTURER} ${Build.MODEL}".take(80)
            try {
                if (pakaiKode) App.simpanan.masuk(App.api.kirim<Sesi>("masuk-kode", "code" to kodeWeb.trim(), "device" to alat))
                else App.simpanan.masuk(App.api.kirim<Sesi>("masuk", "email" to email.trim(), "password" to sandi, "code" to kode.ifBlank { null }, "device" to alat))
            } catch (e: Exception) {
                if (e is Gagal && e.kode == 428) butuhKode = true
                galat = e.message
            }
            sibuk = false
        }
    }

    Column(Modifier.fillMaxSize().safeDrawingPadding().imePadding().verticalScroll(rememberScrollState()).padding(24.dp), Arrangement.Center, Alignment.CenterHorizontally) {
        Column(Modifier.widthIn(max = 420.dp).fillMaxWidth(), Arrangement.spacedBy(14.dp)) {
            Text("CRM Omnichannel", style = MaterialTheme.typography.headlineMedium, fontWeight = FontWeight.Bold)
            Text("Masuk dengan akun yang sama seperti di web.", color = MaterialTheme.colorScheme.onSurfaceVariant)
            OutlinedTextField(server, { server = it }, Modifier.fillMaxWidth().testTag("server"), label = { Text("Alamat server") }, placeholder = { Text("crm.bisnisanda.com") }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Uri, imeAction = ImeAction.Next))
            if (pakaiKode) OutlinedTextField(kodeWeb, { kodeWeb = it }, Modifier.fillMaxWidth().testTag("kode-web"), label = { Text("Kode dari web") }, supportingText = { Text("Di web, buka Profil, bagian Aplikasi HP, lalu tekan Buat kode.") }, singleLine = true, keyboardOptions = KeyboardOptions(capitalization = KeyboardCapitalization.Characters, imeAction = ImeAction.Done), keyboardActions = KeyboardActions { masuk() })
            else {
                OutlinedTextField(email, { email = it }, Modifier.fillMaxWidth().testTag("email"), label = { Text("Email") }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email, imeAction = ImeAction.Next))
                OutlinedTextField(sandi, { sandi = it }, Modifier.fillMaxWidth().testTag("sandi"), label = { Text("Kata sandi") }, singleLine = true, visualTransformation = PasswordVisualTransformation(), keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password, imeAction = ImeAction.Done), keyboardActions = KeyboardActions { masuk() })
                if (butuhKode) OutlinedTextField(kode, { kode = it }, Modifier.fillMaxWidth(), label = { Text("Kode autentikator") }, singleLine = true, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.NumberPassword), keyboardActions = KeyboardActions { masuk() })
            }
            galat?.let { Text(it, color = MaterialTheme.colorScheme.error) }
            Button(onClick = ::masuk, enabled = !sibuk, modifier = Modifier.fillMaxWidth()) { Text(if (sibuk) "Memeriksa" else "Masuk") }
            TextButton({ pakaiKode = !pakaiKode; galat = null }, Modifier.fillMaxWidth()) { Text(if (pakaiKode) "Masuk dengan kata sandi" else "Masuk dengan kode atau SSO") }
            Merek(Modifier.fillMaxWidth())
        }
    }
}
