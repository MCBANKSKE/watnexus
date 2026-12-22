package com.example.watnexus.ui

import androidx.compose.runtime.Composable

// Not on iOS yet: the button is hidden there.
@Composable
actual fun rememberPhoneContactsReader(onResult: (PhoneContactsResult) -> Unit): (() -> Unit)? = null
