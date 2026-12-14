package com.example.watnexus

import com.example.watnexus.data.Conversation
import com.example.watnexus.data.Page
import com.example.watnexus.ui.Format
import kotlinx.serialization.json.Json
import kotlin.test.Test
import kotlin.test.assertEquals
import kotlin.test.assertNull
import kotlin.test.assertTrue

class SharedCommonTest {
    private val json = Json { ignoreUnknownKeys = true; explicitNulls = false; coerceInputValues = true }

    @Test
    fun initials() {
        assertEquals("JW", Format.initials("Jane Wanjiku"))
        assertEquals("O", Format.initials("otieno"))
        assertEquals("#", Format.initials("+254711000001"))
    }

    @Test
    fun parsesServerTimes() {
        assertTrue(Format.instant("2026-12-14T10:38:18+00:00") != null)
        assertNull(Format.remaining("2020-01-01T00:00:00+00:00"))
        assertEquals("", Format.short(null))
    }

    @Test
    fun readsTheConversationsPage() {
        val page = json.decodeFromString(
            Page.serializer(Conversation.serializer()),
            """{"items":[{"id":7,"status":"open","unread_count":2,"last_message":"Hi","contact":{"id":3,"name":"Jane","phone":"+254711000001"},"number":{"id":2,"label":"Support","phone_number":"+254 700 000002"}}],"page":1,"last_page":3,"total":61,"counts":{"open":5,"unread":2,"pending":0,"closed":1,"all":6},"extra":true}""",
        )
        assertEquals(1, page.items.size)
        assertEquals("Support", page.items[0].number?.label)
        assertEquals(2, page.counts?.unread)
        assertEquals(3, page.lastPage)
    }
}
