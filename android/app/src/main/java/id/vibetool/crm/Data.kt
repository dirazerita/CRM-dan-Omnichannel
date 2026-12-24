package id.vibetool.crm

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

@Serializable data class Orang(val id: Int, val name: String, val email: String = "", val status: String = "online")
@Serializable data class Ruang(val id: Int, val name: String, val demo: Boolean = false, val color: String? = null)
@Serializable data class Boleh(val inbox: Boolean = false, val contacts: Boolean = false, @SerialName("edit_contacts") val editContacts: Boolean = false, val deals: Boolean = false, @SerialName("edit_deals") val editDeals: Boolean = false, val calls: Boolean = false, val orders: Boolean = false)
@Serializable data class Sesi(val token: String = "", val user: Orang, val workspace: Ruang, val workspaces: List<Ruang> = emptyList(), val can: Boleh = Boleh())

@Serializable data class Kartu(val key: String, val label: String, val value: String)
@Serializable data class Tugas(val id: Int, val title: String, val type: String = "", val contact: String? = null, @SerialName("contact_id") val contactId: Int? = null, val due: String? = null, val late: Boolean = false, val done: Boolean = false, val priority: String? = null)
@Serializable data class Beranda(val user: Orang, val workspace: Ruang, val workspaces: List<Ruang> = emptyList(), val can: Boleh = Boleh(), val cards: List<Kartu> = emptyList(), val tasks: List<Tugas> = emptyList(), val unread: Int = 0, @SerialName("phone_mode") val phoneMode: String? = null)

@Serializable data class BarisChat(val id: Int, val name: String, val preview: String? = null, val at: String? = null, val unread: Int = 0, val type: String = "", val channel: String = "", val demo: Boolean = false, val out: Boolean = false, val bot: Boolean = false, val late: Boolean = false, val assignee: String? = null, val hue: Int = 160, val initials: String = "")
@Serializable data class DaftarChat(val items: List<BarisChat> = emptyList(), val more: Boolean = false)
@Serializable data class Berkas(val type: String = "file", val url: String? = null, val name: String = "Berkas", val size: String? = null)
@Serializable data class Pesan(val id: Int, val dir: String, val who: String? = null, val text: String? = null, val files: List<Berkas> = emptyList(), val status: String? = null, val error: String? = null, val sim: Boolean = false, val at: String = "", val day: String = "", val options: List<String> = emptyList())
@Serializable data class KontakChat(val id: Int, val name: String, val phone: String? = null)
@Serializable data class IsiChat(val id: Int, val status: String = "open", val name: String = "", val channel: String = "", val type: String = "", val demo: Boolean = false, @SerialName("assignee_id") val assigneeId: Int? = null, val assignee: String? = null, val bot: Boolean = false, val window: String? = null, val contact: KontakChat? = null)
@Serializable data class LayarChat(val messages: List<Pesan> = emptyList(), val c: IsiChat? = null)
@Serializable data class HasilKirim(val messages: List<Pesan> = emptyList())
@Serializable data class UnggahFile(val path: String, val name: String = "", val mime: String? = null, val size: Long? = null)

@Serializable data class BarisKontak(val id: Int, val name: String, val phone: String? = null, val city: String? = null, val tags: List<String> = emptyList())
@Serializable data class DaftarKontak(val items: List<BarisKontak> = emptyList(), val more: Boolean = false)
@Serializable data class Fakta(val label: String, val value: String)
@Serializable data class ChatRingkas(val id: Int, val channel: String = "", val text: String? = null)
@Serializable data class DealRingkas(val id: Int, val title: String, val value: String, val stage: String? = null, val contact: String? = null, @SerialName("contact_id") val contactId: Int? = null)
@Serializable data class Kejadian(val title: String, val at: String)
@Serializable data class DetailKontak(val id: Int, val name: String, val phone: String? = null, val email: String? = null, val dial: String? = null, val tags: List<String> = emptyList(), val facts: List<Fakta> = emptyList(), val chats: List<ChatRingkas> = emptyList(), val deals: List<DealRingkas> = emptyList(), val history: List<Kejadian> = emptyList())

@Serializable data class Tahap(val id: Int, val name: String, val total: String = "", val deals: List<DealRingkas> = emptyList())
@Serializable data class PapanDeal(val pipeline: String = "", val stages: List<Tahap> = emptyList())
@Serializable data class BarisTelepon(val id: Int, val name: String, @SerialName("contact_id") val contactId: Int? = null, @SerialName("in") val masuk: Boolean = false, val status: String = "", val missed: Boolean = false, val duration: String? = null, val at: String = "", val whatsapp: Boolean = false, val demo: Boolean = false)
@Serializable data class DaftarTelepon(val items: List<BarisTelepon> = emptyList(), val mode: String? = null)
@Serializable data class Kunjungan(val id: Int, val contact: String? = null, val address: String = "", val purpose: String? = null, val planned: String? = null, @SerialName("in") val masuk: String? = null, val out: String? = null, val result: String? = null)
@Serializable data class DaftarKunjungan(val open: Kunjungan? = null, val planned: List<Kunjungan> = emptyList(), val done: List<Kunjungan> = emptyList())
@Serializable data class DaftarTugas(val items: List<Tugas> = emptyList())

@Serializable data class Kabar(val id: Int, val title: String, val body: String? = null, val read: Boolean = false, val at: String = "", val conversation: Int? = null)
@Serializable data class KabarChat(val id: Int, val name: String, val text: String? = null, val unread: Int = 0)
@Serializable data class DaftarKabar(val now: Long = 0, val last: Int = 0, val items: List<Kabar> = emptyList(), val chats: List<KabarChat> = emptyList())
@Serializable data class Saran(val text: String = "")

@Serializable data class IsianFirebase(@SerialName("project_id") val projectId: String, @SerialName("app_id") val appId: String, @SerialName("api_key") val apiKey: String, @SerialName("sender_id") val senderId: String)
@Serializable data class IsianPush(val fcm: IsianFirebase? = null)
@Serializable data class AlamatLayar(val url: String)
