package id.vibetool.crm

import android.graphics.Bitmap
import android.graphics.Paint
import android.graphics.Path as JalurGambar
import android.util.Base64
import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.gestures.detectDragGestures
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.StrokeJoin
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.unit.dp
import kotlinx.coroutines.launch
import java.io.ByteArrayOutputStream

/** Goresan disimpan sebagai titik 0 sampai 1, supaya gambar akhirnya sama besar di semua layar. */
object Goresan {
    const val LEBAR = 900
    const val TINGGI = 360

    fun png(garis: List<List<Offset>>): ByteArray {
        val b = Bitmap.createBitmap(LEBAR, TINGGI, Bitmap.Config.ARGB_8888)
        val c = android.graphics.Canvas(b).apply { drawColor(android.graphics.Color.WHITE) }
        val p = Paint(Paint.ANTI_ALIAS_FLAG).apply { color = android.graphics.Color.rgb(20, 30, 28); style = Paint.Style.STROKE; strokeWidth = 7f; strokeCap = Paint.Cap.ROUND; strokeJoin = Paint.Join.ROUND }
        garis.forEach { g ->
            val j = JalurGambar()
            g.forEachIndexed { i, o -> if (i == 0) j.moveTo(o.x * LEBAR, o.y * TINGGI) else j.lineTo(o.x * LEBAR, o.y * TINGGI) }
            c.drawPath(j, p)
        }
        return ByteArrayOutputStream().also { b.compress(Bitmap.CompressFormat.PNG, 100, it) }.toByteArray()
    }

    fun dataUrl(garis: List<List<Offset>>) = "data:image/png;base64," + Base64.encodeToString(png(garis), Base64.NO_WRAP)
}

@Composable
fun BidangTandaTangan(garis: MutableList<List<Offset>>, modifier: Modifier = Modifier) {
    var kini by remember { mutableStateOf<List<Offset>>(emptyList()) }
    Canvas(modifier.fillMaxWidth().height(150.dp).clip(RoundedCornerShape(12.dp)).background(Color.White).border(1.dp, MaterialTheme.colorScheme.outline, RoundedCornerShape(12.dp)).testTag("tanda-tangan").pointerInput(Unit) {
        fun titik(o: Offset) = Offset((o.x / size.width).coerceIn(0f, 1f), (o.y / size.height).coerceIn(0f, 1f))
        detectDragGestures(onDragStart = { kini = listOf(titik(it)) }, onDragEnd = { if (kini.size > 1) garis.add(kini); kini = emptyList() }, onDragCancel = { kini = emptyList() }) { ubah, _ -> ubah.consume(); kini = kini + titik(ubah.position) }
    }) {
        (garis + listOf(kini)).filter { it.size > 1 }.forEach { g ->
            val j = Path().apply { g.forEachIndexed { i, o -> if (i == 0) moveTo(o.x * size.width, o.y * size.height) else lineTo(o.x * size.width, o.y * size.height) } }
            drawPath(j, Color(0xFF141E1C), style = Stroke(size.width / 130f, cap = StrokeCap.Round, join = StrokeJoin.Round))
        }
    }
}

/** Hasil kunjungan, dengan tanda tangan pelanggan bila diminta. */
@Composable
fun SelesaikanKunjungan(tutup: () -> Unit, kirim: suspend (hasil: String, nama: String?, gambar: String?) -> Unit) {
    var hasil by remember { mutableStateOf("") }
    var nama by remember { mutableStateOf("") }
    var minta by remember { mutableStateOf(false) }
    var galat by remember { mutableStateOf<String?>(null) }
    var sibuk by remember { mutableStateOf(false) }
    val garis = remember { mutableStateListOf<List<Offset>>() }
    val scope = rememberCoroutineScope()
    fun simpan() {
        if (minta && garis.isNotEmpty() && nama.isBlank()) { galat = "Tulis nama orang yang tanda tangan."; return }
        sibuk = true
        scope.launch {
            try { if (minta && garis.isNotEmpty()) kirim(hasil.trim(), nama.trim(), Goresan.dataUrl(garis)) else kirim(hasil.trim(), null, null) } catch (e: Exception) { galat = e.message ?: "Gagal menyimpan." }
            sibuk = false
        }
    }
    AlertDialog(tutup, { TextButton(::simpan, enabled = hasil.isNotBlank() && !sibuk) { Text(if (sibuk) "Menyimpan" else "Selesai") } }, dismissButton = { TextButton(tutup) { Text("Batal") } }, title = { Text("Hasil kunjungan") }, text = {
        Column(Modifier.verticalScroll(rememberScrollState()), Arrangement.spacedBy(10.dp)) {
            OutlinedTextField(hasil, { hasil = it }, Modifier.fillMaxWidth().testTag("hasil"), label = { Text("Tulis hasilnya") }, minLines = 2)
            if (!minta) TextButton({ minta = true }) { Text("Minta tanda tangan pelanggan") }
            else {
                OutlinedTextField(nama, { nama = it }, Modifier.fillMaxWidth().testTag("penanda"), label = { Text("Nama yang tanda tangan") }, singleLine = true)
                BidangTandaTangan(garis)
                if (garis.isNotEmpty()) TextButton({ garis.clear() }) { Text("Ulangi") } else Text("Tanda tangan di kotak putih.", style = MaterialTheme.typography.bodySmall)
            }
            galat?.let { Text(it, color = MaterialTheme.colorScheme.error) }
        }
    })
}
