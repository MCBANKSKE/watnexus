package com.example.watnexus.ui

import androidx.compose.runtime.Composable
import com.example.watnexus.data.PhoneContact

/** What reading the phone's address book gave. */
sealed interface PhoneContactsResult {
    /** [country] is the phone's ISO country (e.g. "KE"), for numbers saved without a code. */
    data class Read(val contacts: List<PhoneContact>, val country: String?) : PhoneContactsResult

    /** The user said no to Contacts access; [permanently] means only Settings can change it. */
    data class Denied(val permanently: Boolean) : PhoneContactsResult
}

/**
 * Asks for Contacts permission (only when called) and reads names and phone
 * numbers. Returns null where the platform doesn't support it yet.
 */
@Composable
expect fun rememberPhoneContactsReader(onResult: (PhoneContactsResult) -> Unit): (() -> Unit)?
