package com.example.watnexus

import com.example.watnexus.data.ContactSyncResult
import com.example.watnexus.data.PhoneContact
import com.example.watnexus.ui.screens.dedupe
import com.example.watnexus.ui.screens.summary
import kotlin.test.Test
import kotlin.test.assertEquals
import kotlin.test.assertTrue

class PhoneContactsTest {
    @Test
    fun sameNumberSavedTwiceIsShownOnce() {
        val contacts = dedupe(
            listOf(
                PhoneContact("Grace Mwangi", "0701 334 870"),
                PhoneContact("Grace (work)", "+254701334870"),
                PhoneContact("Brian", "0733-912-450"),
            ),
        )
        assertEquals(listOf("Grace Mwangi", "Brian"), contacts.map { it.name })
    }

    @Test
    fun resultsAddUpAcrossBatches() {
        val total = ContactSyncResult(created = 2, overLimit = 1) + ContactSyncResult(created = 3, unchanged = 4)
        assertEquals(5, total.created)
        assertTrue(summary(total).contains("5 new contacts added."))
        assertTrue(summary(total).contains("contact limit"))
    }
}
