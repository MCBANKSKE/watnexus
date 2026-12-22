package com.example.watnexus.data

import io.ktor.client.HttpClient
import io.ktor.client.engine.HttpClientEngine
import io.ktor.client.plugins.HttpTimeout
import io.ktor.client.request.forms.MultiPartFormDataContent
import io.ktor.client.request.forms.formData
import io.ktor.client.request.get
import io.ktor.client.request.header
import io.ktor.client.request.parameter
import io.ktor.client.request.request
import io.ktor.client.request.setBody
import io.ktor.client.statement.bodyAsBytes
import io.ktor.client.statement.bodyAsText
import io.ktor.http.ContentType
import io.ktor.http.Headers
import io.ktor.http.HttpHeaders
import io.ktor.http.HttpMethod
import io.ktor.http.content.TextContent
import kotlinx.coroutines.CancellationException
import kotlinx.serialization.KSerializer
import kotlinx.serialization.builtins.ListSerializer
import kotlinx.serialization.json.Json
import kotlinx.serialization.json.JsonArray
import kotlinx.serialization.json.JsonElement
import kotlinx.serialization.json.JsonNull
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.JsonPrimitive
import kotlinx.serialization.json.add
import kotlinx.serialization.json.buildJsonObject
import kotlinx.serialization.json.contentOrNull
import kotlinx.serialization.json.jsonObject
import kotlinx.serialization.json.jsonPrimitive
import kotlinx.serialization.json.put
import kotlinx.serialization.json.putJsonArray

/** A file picked on the phone, ready to upload. */
class Upload(val name: String, val mimeType: String, val bytes: ByteArray)

/** A failure with a message that can be shown to the user as is. */
class ApiException(message: String, val status: Int = 0) : Exception(message)

/**
 * Client for the WatNexus mobile API. Every response is
 * `{ success, message, data, errors? }`.
 */
class WatNexusApi(
    private val session: Session,
    /** Only for tests and previews; the app uses the platform's default engine. */
    engine: HttpClientEngine? = null,
) {
    /** Called when the token is no longer valid (revoked or expired). */
    var onSignedOut: () -> Unit = {}

    private val json = Json {
        ignoreUnknownKeys = true
        explicitNulls = false
        coerceInputValues = true
    }

    private val http = engine?.let { HttpClient(it) { configure() } } ?: HttpClient { configure() }

    private fun io.ktor.client.HttpClientConfig<*>.configure() {
        expectSuccess = false
        install(HttpTimeout) {
            connectTimeoutMillis = 15_000
            // Long enough to upload or download a 16 MB video on a slow line.
            requestTimeoutMillis = 180_000
        }
    }

    // ---------------------------------------------------------------- auth

    suspend fun login(email: String, password: String, device: String): Profile =
        call(
            HttpMethod.Post, "auth/login", Profile.serializer(),
            body = buildJsonObject {
                put("email", email.trim())
                put("password", password)
                put("device_name", device)
            },
            authenticated = false,
        )

    suspend fun me(): Profile = call(HttpMethod.Get, "me", Profile.serializer())

    suspend fun logout() {
        try {
            call(HttpMethod.Post, "auth/logout", JsonElement.serializer())
        } catch (_: ApiException) {
            // Signing out locally still works when offline.
        }
    }

    // --------------------------------------------------------------- inbox

    suspend fun numbers(): List<PhoneNumber> =
        call(HttpMethod.Get, "numbers", ListSerializer(PhoneNumber.serializer()))

    suspend fun conversations(numberId: Long?, filter: String, search: String, page: Int = 1): Page<Conversation> =
        call(
            HttpMethod.Get, "conversations", Page.serializer(Conversation.serializer()),
            query = mapOf("number" to numberId, "filter" to filter, "search" to search.ifBlank { null }, "page" to page),
        )

    suspend fun conversation(id: Long): Conversation =
        call(HttpMethod.Get, "conversations/$id", Conversation.serializer())

    suspend fun messages(id: Long, before: Long? = null): Messages =
        call(HttpMethod.Get, "conversations/$id/messages", Messages.serializer(), query = mapOf("before" to before))

    suspend fun markRead(id: Long) {
        call(HttpMethod.Post, "conversations/$id/read", JsonElement.serializer())
    }

    suspend fun setStatus(id: Long, status: String): Conversation =
        call(HttpMethod.Patch, "conversations/$id", Conversation.serializer(), body = buildJsonObject { put("status", status) })

    suspend fun reply(id: Long, text: String): Message =
        call(HttpMethod.Post, "conversations/$id/messages", Message.serializer(), body = buildJsonObject { put("body", text) })

    suspend fun sendTemplate(id: Long, templateId: Long, variables: List<String>): Message =
        call(
            HttpMethod.Post, "conversations/$id/template", Message.serializer(),
            body = buildJsonObject {
                put("template_id", templateId)
                putJsonArray("variables") { variables.forEach { add(JsonPrimitive(it)) } }
            },
        )

    /** Send a photo, video, voice note or document; returns the queued message(s). */
    suspend fun sendMedia(id: Long, file: Upload, caption: String): List<Message> =
        call(
            HttpMethod.Post, "conversations/$id/media", ListSerializer(Message.serializer()),
            form = MultiPartFormDataContent(
                formData {
                    if (caption.isNotBlank()) append("caption", caption.trim())
                    append(
                        "file",
                        file.bytes,
                        Headers.build {
                            append(HttpHeaders.ContentType, file.mimeType)
                            append(HttpHeaders.ContentDisposition, "filename=\"${file.name.replace("\"", "")}\"")
                        },
                    )
                },
            ),
        )

    /** Download an attachment from its signed `media_url`. */
    suspend fun download(url: String): ByteArray {
        val response = try {
            http.get(url)
        } catch (e: CancellationException) {
            throw e
        } catch (e: Throwable) {
            throw ApiException("Can't download the file. Check your internet connection.")
        }
        if (response.status.value == 410) throw ApiException("This file is no longer available on WhatsApp.", 410)
        if (response.status.value >= 400) throw ApiException("Can't open the file (error ${response.status.value}).", response.status.value)
        return response.bodyAsBytes()
    }

    suspend fun templates(): List<Template> =
        call(HttpMethod.Get, "templates", ListSerializer(Template.serializer()))

    /** Open a chat with a saved contact or any number (on [numberId], or the default number). */
    suspend fun startChat(contactId: Long? = null, phone: String? = null, name: String? = null, numberId: Long? = null): Conversation =
        call(
            HttpMethod.Post, "conversations", Conversation.serializer(),
            body = buildJsonObject {
                contactId?.let { put("contact_id", it) }
                phone?.let { put("phone", it) }
                name?.takeIf { it.isNotBlank() }?.let { put("name", it) }
                numberId?.let { put("number_id", it) }
            },
        )

    // ------------------------------------------------------------ contacts

    suspend fun contacts(search: String, page: Int = 1): Page<Contact> =
        call(HttpMethod.Get, "contacts", Page.serializer(Contact.serializer()), query = mapOf("search" to search.ifBlank { null }, "page" to page))

    suspend fun contact(id: Long): ContactDetail = call(HttpMethod.Get, "contacts/$id", ContactDetail.serializer())

    suspend fun saveContact(phone: String, name: String, email: String): Contact =
        call(
            HttpMethod.Post, "contacts", Contact.serializer(),
            body = buildJsonObject {
                put("phone", phone)
                if (name.isNotBlank()) put("name", name.trim())
                if (email.isNotBlank()) put("email", email.trim())
            },
        )

    /** Add contacts picked from the phone (the server takes up to 500 per call). */
    suspend fun syncContacts(country: String?, contacts: List<PhoneContact>): ContactSyncResult =
        call(
            HttpMethod.Post, "contacts/sync", ContactSyncResult.serializer(),
            body = buildJsonObject {
                if (!country.isNullOrBlank()) put("country", country.uppercase())
                putJsonArray("contacts") {
                    contacts.forEach { c ->
                        add(buildJsonObject {
                            put("phone", c.phone)
                            if (c.name.isNotBlank()) put("name", c.name.take(255))
                        })
                    }
                }
            },
        )

    suspend fun setBlocked(id: Long, blocked: Boolean): Contact =
        call(HttpMethod.Patch, "contacts/$id", Contact.serializer(), body = buildJsonObject { put("blocked", blocked) })

    // ----------------------------------------------------------- campaigns

    suspend fun campaigns(page: Int = 1): Page<Campaign> =
        call(HttpMethod.Get, "campaigns", Page.serializer(Campaign.serializer()), query = mapOf("page" to page))

    suspend fun campaign(id: Long): Campaign = call(HttpMethod.Get, "campaigns/$id", Campaign.serializer())

    suspend fun recipients(id: Long, page: Int = 1): Page<Recipient> =
        call(HttpMethod.Get, "campaigns/$id/recipients", Page.serializer(Recipient.serializer()), query = mapOf("page" to page))

    suspend fun contactLists(): List<ContactList> =
        call(HttpMethod.Get, "campaign-lists", ListSerializer(ContactList.serializer()))

    suspend fun createCampaign(
        name: String,
        templateId: Long,
        numberId: Long?,
        listIds: List<Long>,
        variables: List<String>,
        sendNow: Boolean,
    ): Campaign = call(
        HttpMethod.Post, "campaigns", Campaign.serializer(),
        body = buildJsonObject {
            put("name", name.trim())
            put("message_template_id", templateId)
            numberId?.let { put("phone_number_id", it) }
            putJsonArray("contact_list_ids") { listIds.forEach { add(JsonPrimitive(it)) } }
            putJsonArray("template_variables") { variables.forEach { add(JsonPrimitive(it)) } }
            put("send_now", sendNow)
        },
    )

    suspend fun sendCampaign(id: Long): Campaign = call(HttpMethod.Post, "campaigns/$id/send", Campaign.serializer())

    // ------------------------------------------------------------ plumbing

    private suspend fun <T> call(
        method: HttpMethod,
        path: String,
        serializer: KSerializer<T>,
        body: JsonObject? = null,
        form: MultiPartFormDataContent? = null,
        query: Map<String, Any?> = emptyMap(),
        authenticated: Boolean = true,
    ): T {
        val url = session.server + "/api/mobile/v1/" + path

        val response = try {
            http.request(url) {
                this.method = method
                header(HttpHeaders.Accept, "application/json")
                if (authenticated) {
                    session.token?.let { header(HttpHeaders.Authorization, "Bearer $it") }
                    session.companyId?.let { header("X-Company-Id", it.toString()) }
                }
                query.forEach { (key, value) -> if (value != null) parameter(key, value) }
                if (body != null) setBody(TextContent(body.toString(), ContentType.Application.Json))
                if (form != null) setBody(form)
            }
        } catch (e: CancellationException) {
            throw e
        } catch (e: Throwable) {
            throw ApiException("Can't reach WatNexus. Check your internet connection and try again.")
        }

        val status = response.status.value
        val payload = runCatching { json.parseToJsonElement(response.bodyAsText()).jsonObject }.getOrNull()

        if (status == 401 && authenticated) {
            onSignedOut()
            throw ApiException("Your session has ended. Please sign in again.", status)
        }

        if (payload == null) {
            throw ApiException(
                if (status == 404) "The WatNexus service is unavailable right now. Try again shortly." else "Something went wrong (error $status). Try again.",
                status,
            )
        }

        val success = payload["success"]?.jsonPrimitive?.contentOrNull == "true"

        if (status >= 400 || !success) {
            throw ApiException(errorMessage(payload, status), status)
        }

        return json.decodeFromJsonElement(serializer, payload["data"] ?: JsonNull)
    }

    private fun errorMessage(payload: JsonObject, status: Int): String {
        val firstFieldError = (payload["errors"] as? JsonObject)
            ?.values?.firstOrNull()
            ?.let { (it as? JsonArray)?.firstOrNull()?.jsonPrimitive?.contentOrNull }

        val message = payload["message"]?.jsonPrimitive?.contentOrNull

        return when {
            firstFieldError != null && message == "The given data was invalid." -> firstFieldError
            !message.isNullOrBlank() -> message
            else -> "Something went wrong (error $status). Try again."
        }
    }
}
