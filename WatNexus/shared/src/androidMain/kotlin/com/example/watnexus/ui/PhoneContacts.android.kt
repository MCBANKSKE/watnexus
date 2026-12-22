package com.example.watnexus.ui

import android.Manifest
import android.app.Activity
import android.content.Context
import android.content.ContextWrapper
import android.content.pm.PackageManager
import android.provider.ContactsContract
import android.telephony.TelephonyManager
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.runtime.Composable
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.rememberUpdatedState
import androidx.compose.ui.platform.LocalContext
import androidx.core.content.ContextCompat
import com.example.watnexus.data.PhoneContact
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import java.util.Locale

@Composable
actual fun rememberPhoneContactsReader(onResult: (PhoneContactsResult) -> Unit): (() -> Unit)? {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    val callback = rememberUpdatedState(onResult)

    fun read() {
        scope.launch {
            val contacts = withContext(Dispatchers.IO) { readContacts(context) }
            callback.value(PhoneContactsResult.Read(contacts, country(context)))
        }
    }

    val launcher = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) { granted ->
        if (granted) {
            read()
        } else {
            val activity = context.findActivity()
            // After "Don't ask again" Android stops showing the prompt.
            val permanently = activity != null && !activity.shouldShowRequestPermissionRationale(Manifest.permission.READ_CONTACTS)
            callback.value(PhoneContactsResult.Denied(permanently))
        }
    }

    return {
        if (ContextCompat.checkSelfPermission(context, Manifest.permission.READ_CONTACTS) == PackageManager.PERMISSION_GRANTED) {
            read()
        } else {
            launcher.launch(Manifest.permission.READ_CONTACTS)
        }
    }
}

private fun readContacts(context: Context): List<PhoneContact> {
    val projection = arrayOf(
        ContactsContract.CommonDataKinds.Phone.DISPLAY_NAME,
        ContactsContract.CommonDataKinds.Phone.NUMBER,
    )
    val result = ArrayList<PhoneContact>()
    context.contentResolver.query(
        ContactsContract.CommonDataKinds.Phone.CONTENT_URI,
        projection,
        null,
        null,
        ContactsContract.CommonDataKinds.Phone.DISPLAY_NAME + " COLLATE NOCASE ASC",
    )?.use { cursor ->
        val nameCol = cursor.getColumnIndex(ContactsContract.CommonDataKinds.Phone.DISPLAY_NAME)
        val numberCol = cursor.getColumnIndex(ContactsContract.CommonDataKinds.Phone.NUMBER)
        while (cursor.moveToNext()) {
            val number = if (numberCol >= 0) cursor.getString(numberCol)?.trim().orEmpty() else ""
            if (number.count { it.isDigit() } < 6) continue
            val name = if (nameCol >= 0) cursor.getString(nameCol)?.trim().orEmpty() else ""
            result.add(PhoneContact(name, number))
        }
    }
    return result
}

/** The SIM's country, else the network's, else the phone's language region. */
private fun country(context: Context): String? {
    val telephony = context.getSystemService(Context.TELEPHONY_SERVICE) as? TelephonyManager
    val iso = listOfNotNull(telephony?.simCountryIso, telephony?.networkCountryIso, Locale.getDefault().country)
        .firstOrNull { it.length == 2 }
    return iso?.uppercase()
}

private tailrec fun Context.findActivity(): Activity? = when (this) {
    is Activity -> this
    is ContextWrapper -> baseContext.findActivity()
    else -> null
}
