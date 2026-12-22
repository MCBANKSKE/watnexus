package com.example.watnexus.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

// JSON shapes returned by the WatNexus mobile API (/api/mobile/v1).

@Serializable
data class User(
    val id: Long,
    val name: String,
    val email: String,
    val role: String = "agent",
    @SerialName("can_manage") val canManage: Boolean = false,
)

@Serializable
data class Company(val id: Long, val name: String)

@Serializable
data class Profile(
    val token: String? = null,
    val user: User,
    val company: Company,
    val companies: List<Company> = emptyList(),
)

@Serializable
data class PhoneNumber(
    val id: Long,
    @SerialName("phone_number") val phoneNumber: String = "",
    @SerialName("display_name") val displayName: String? = null,
    val label: String = "",
    val connected: Boolean = false,
    @SerialName("is_default") val isDefault: Boolean = false,
    @SerialName("unread_chats") val unreadChats: Int = 0,
)

@Serializable
data class Contact(
    val id: Long,
    val name: String = "",
    @SerialName("saved_name") val savedName: String? = null,
    @SerialName("whatsapp_name") val whatsappName: String? = null,
    val phone: String = "",
    val email: String? = null,
    val status: String = "active",
    val blocked: Boolean = false,
)

@Serializable
data class ChatNumber(
    val id: Long,
    val label: String = "",
    @SerialName("phone_number") val phoneNumber: String = "",
)

@Serializable
data class Conversation(
    val id: Long,
    val status: String = "open",
    @SerialName("unread_count") val unreadCount: Int = 0,
    @SerialName("last_message") val lastMessage: String? = null,
    @SerialName("last_message_at") val lastMessageAt: String? = null,
    @SerialName("last_message_outbound") val lastMessageOutbound: Boolean = false,
    val contact: Contact? = null,
    val number: ChatNumber? = null,
    // Only on the single-chat endpoint:
    @SerialName("window_closes_at") val windowClosesAt: String? = null,
    @SerialName("can_reply") val canReply: Boolean = false,
    @SerialName("customer_has_written") val customerHasWritten: Boolean = false,
    @SerialName("on_business_app") val onBusinessApp: Boolean = false,
)

@Serializable
data class Counts(
    val open: Int = 0,
    val unread: Int = 0,
    val pending: Int = 0,
    val closed: Int = 0,
    val all: Int = 0,
)

@Serializable
data class Page<T>(
    val items: List<T> = emptyList(),
    val page: Int = 1,
    @SerialName("last_page") val lastPage: Int = 1,
    val total: Int = 0,
    val counts: Counts? = null,
)

@Serializable
data class SentBy(
    val type: String = "system",
    val label: String = "",
    @SerialName("user_name") val userName: String? = null,
)

@Serializable
data class Message(
    val id: Long,
    val direction: String = "inbound",
    val type: String = "text",
    val body: String? = null,
    val status: String? = null,
    @SerialName("media_filename") val mediaFilename: String? = null,
    @SerialName("has_media") val hasMedia: Boolean = false,
    /** Signed, expiring link to the file (no token needed). */
    @SerialName("media_url") val mediaUrl: String? = null,
    @SerialName("mime_type") val mimeType: String? = null,
    val template: String? = null,
    val error: String? = null,
    @SerialName("sent_by") val sentBy: SentBy? = null,
    @SerialName("created_at") val createdAt: String? = null,
) {
    val outbound: Boolean get() = direction == "outbound"
}

@Serializable
data class Messages(
    val items: List<Message> = emptyList(),
    @SerialName("has_more") val hasMore: Boolean = false,
)

@Serializable
data class Template(
    val id: Long,
    val name: String,
    val language: String? = null,
    val category: String? = null,
    val body: String = "",
    val variables: Int = 0,
)

@Serializable
data class ContactDetail(
    val id: Long,
    val name: String = "",
    @SerialName("saved_name") val savedName: String? = null,
    @SerialName("whatsapp_name") val whatsappName: String? = null,
    val phone: String = "",
    val email: String? = null,
    val blocked: Boolean = false,
    val lists: List<String> = emptyList(),
    val conversations: List<Conversation> = emptyList(),
)

@Serializable
data class CampaignStats(
    val recipients: Int = 0,
    val sent: Int = 0,
    val delivered: Int = 0,
    val read: Int = 0,
    val failed: Int = 0,
)

@Serializable
data class Campaign(
    val id: Long,
    val name: String,
    val description: String? = null,
    val status: String = "draft",
    val template: String? = null,
    val number: String? = null,
    val lists: List<String> = emptyList(),
    @SerialName("can_send") val canSend: Boolean = false,
    val stats: CampaignStats = CampaignStats(),
    @SerialName("scheduled_at") val scheduledAt: String? = null,
    @SerialName("started_at") val startedAt: String? = null,
    @SerialName("completed_at") val completedAt: String? = null,
    @SerialName("created_at") val createdAt: String? = null,
    @SerialName("template_body") val templateBody: String? = null,
)

@Serializable
data class Recipient(
    val id: Long,
    val name: String = "",
    val phone: String = "",
    val delivery: String? = null,
    val error: String? = null,
)

@Serializable
data class ContactList(val id: Long, val name: String, val contacts: Int = 0)

/** A contact read from the phone's address book (never stored on the server until the user picks it). */
data class PhoneContact(val name: String, val phone: String)

@Serializable
data class ContactSyncResult(
    val created: Int = 0,
    val updated: Int = 0,
    val unchanged: Int = 0,
    val invalid: Int = 0,
    @SerialName("over_limit") val overLimit: Int = 0,
) {
    operator fun plus(other: ContactSyncResult) = ContactSyncResult(
        created + other.created, updated + other.updated, unchanged + other.unchanged,
        invalid + other.invalid, overLimit + other.overLimit,
    )
}
