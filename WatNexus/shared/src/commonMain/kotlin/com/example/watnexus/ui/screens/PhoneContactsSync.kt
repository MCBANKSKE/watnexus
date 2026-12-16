package com.example.watnexus.ui.screens

import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.Checkbox
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import com.example.watnexus.data.ApiException
import com.example.watnexus.data.ContactSyncResult
import com.example.watnexus.data.PhoneContact
import com.example.watnexus.data.WatNexusApi
import com.example.watnexus.ui.AppIcons
import com.example.watnexus.ui.Avatar
import com.example.watnexus.ui.PhoneContactsResult
import com.example.watnexus.ui.rememberPhoneContactsReader
import kotlinx.coroutines.launch

/** Where the "add contacts from this phone" flow is. */
private sealed interface Step {
    data object Explain : Step
    data class Pick(val contacts: List<PhoneContact>, val country: String?) : Step
    data class Uploading(val done: Int, val total: Int) : Step
    data class Done(val result: ContactSyncResult) : Step
    data class Problem(val message: String) : Step
}

/**
 * State holder for adding phone contacts to WatNexus. [start] is null on
 * platforms that can't read contacts, so callers hide the button.
 */
class PhoneContactsSync internal constructor(val start: (() -> Unit)?)

/**
 * Shows, in order: what will happen (before Android asks for permission, as
 * Google Play requires), the phone's contacts to choose from, upload
 * progress and the result. Only the chosen contacts leave the phone, and
 * only when the user taps Add.
 */
@Composable
fun rememberPhoneContactsSync(api: WatNexusApi, companyName: String?, onAdded: () -> Unit): PhoneContactsSync {
    var step by remember { mutableStateOf<Step?>(null) }
    val scope = rememberCoroutineScope()

    val reader = rememberPhoneContactsReader { result ->
        step = when (result) {
            is PhoneContactsResult.Read ->
                if (result.contacts.isEmpty()) Step.Problem("No contacts with phone numbers were found on this phone.")
                else Step.Pick(dedupe(result.contacts), result.country)
            is PhoneContactsResult.Denied -> Step.Problem(
                if (result.permanently) "Contacts access is turned off for WatNexus. To use this, allow Contacts for WatNexus in your phone's Settings → Apps → WatNexus → Permissions."
                else "WatNexus needs Contacts access to show the contacts on this phone. Nothing was added.",
            )
        }
    }

    fun upload(chosen: List<PhoneContact>, country: String?) {
        step = Step.Uploading(0, chosen.size)
        scope.launch {
            var total = ContactSyncResult()
            var done = 0
            try {
                chosen.chunked(500).forEach { batch ->
                    total += api.syncContacts(country, batch)
                    done += batch.size
                    step = Step.Uploading(done, chosen.size)
                }
                step = Step.Done(total)
                onAdded()
            } catch (e: ApiException) {
                if (total.created + total.updated > 0) onAdded()
                step = Step.Problem((if (total.created > 0) "Added ${total.created} contacts, then stopped: " else "") + e.message)
            }
        }
    }

    when (val current = step) {
        null -> Unit
        Step.Explain -> AlertDialog(
            onDismissRequest = { step = null },
            icon = { Icon(AppIcons.Contacts, contentDescription = null) },
            title = { Text("Add contacts from this phone") },
            text = {
                Text(
                    "WatNexus will read the names and phone numbers saved on this phone so you can choose " +
                        "which ones to add to ${companyName ?: "your company"}'s contacts.\n\n" +
                        "Only the contacts you select are sent to WatNexus, and only when you tap Add. " +
                        "Nothing is synced in the background. Your phone will ask you to allow Contacts access.",
                )
            },
            confirmButton = { Button(onClick = { step = null; reader?.invoke() }) { Text("Continue") } },
            dismissButton = { TextButton(onClick = { step = null }) { Text("Not now") } },
        )
        is Step.Pick -> ContactPicker(
            contacts = current.contacts,
            onClose = { step = null },
            onAdd = { upload(it, current.country) },
        )
        is Step.Uploading -> AlertDialog(
            onDismissRequest = {},
            title = { Text("Adding contacts…") },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    LinearProgressIndicator(progress = { current.done.toFloat() / current.total.coerceAtLeast(1) }, modifier = Modifier.fillMaxWidth())
                    Text("${current.done} of ${current.total}")
                }
            },
            confirmButton = {},
        )
        is Step.Done -> AlertDialog(
            onDismissRequest = { step = null },
            title = { Text(if (current.result.created > 0) "Contacts added" else "No new contacts") },
            text = { Text(summary(current.result)) },
            confirmButton = { Button(onClick = { step = null }) { Text("Done") } },
        )
        is Step.Problem -> AlertDialog(
            onDismissRequest = { step = null },
            title = { Text("Couldn't add contacts") },
            text = { Text(current.message) },
            confirmButton = { TextButton(onClick = { step = null }) { Text("OK") } },
        )
    }

    return remember(reader) { PhoneContactsSync(reader?.let { { step = Step.Explain } }) }
}

internal fun summary(r: ContactSyncResult): String = buildList {
    add("${r.created} new contact${if (r.created == 1) "" else "s"} added.")
    if (r.updated > 0) add("${r.updated} existing contact${if (r.updated == 1) "" else "s"} got a name.")
    if (r.unchanged > 0) add("${r.unchanged} were already in WatNexus.")
    if (r.invalid > 0) add("${r.invalid} skipped: not valid WhatsApp numbers.")
    if (r.overLimit > 0) add("${r.overLimit} not added: your plan's contact limit is reached. Upgrade under Billing on the web to add more.")
}.joinToString(" ")

/** One entry per number, ignoring spaces and dashes; keeps the first name seen. */
internal fun dedupe(contacts: List<PhoneContact>): List<PhoneContact> =
    contacts.distinctBy { c -> c.phone.filter { it.isDigit() }.takeLast(9) }

@Composable
internal fun ContactPicker(contacts: List<PhoneContact>, onClose: () -> Unit, onAdd: (List<PhoneContact>) -> Unit) {
    var search by remember { mutableStateOf("") }
    var selected by remember { mutableStateOf(contacts.toSet()) }
    val shown = remember(search, contacts) {
        val q = search.trim().lowercase()
        if (q.isEmpty()) contacts
        else contacts.filter { it.name.lowercase().contains(q) || it.phone.filter(Char::isDigit).contains(q.filter(Char::isDigit).ifEmpty { "\u0000" }) }
    }
    val allShownSelected = shown.isNotEmpty() && shown.all { it in selected }

    Dialog(onDismissRequest = onClose, properties = DialogProperties(usePlatformDefaultWidth = false)) {
        Surface(Modifier.fillMaxSize()) {
            Column(Modifier.fillMaxSize().safeDrawingPadding()) {
                Row(Modifier.fillMaxWidth().padding(4.dp), verticalAlignment = Alignment.CenterVertically) {
                    IconButton(onClick = onClose) { Icon(AppIcons.Close, contentDescription = "Close") }
                    Column(Modifier.weight(1f)) {
                        Text("Choose contacts", style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.SemiBold)
                        Text("${selected.size} of ${contacts.size} selected", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    }
                }
                OutlinedTextField(
                    value = search,
                    onValueChange = { search = it },
                    placeholder = { Text("Search name or number") },
                    leadingIcon = { Icon(AppIcons.Search, contentDescription = null, modifier = Modifier.size(20.dp)) },
                    singleLine = true,
                    shape = RoundedCornerShape(14.dp),
                    modifier = Modifier.fillMaxWidth().padding(horizontal = 12.dp),
                )
                Row(
                    Modifier.fillMaxWidth().clickable {
                        selected = if (allShownSelected) selected - shown.toSet() else selected + shown
                    }.padding(horizontal = 6.dp, vertical = 2.dp),
                    verticalAlignment = Alignment.CenterVertically,
                ) {
                    Checkbox(checked = allShownSelected, onCheckedChange = null, modifier = Modifier.padding(10.dp))
                    Text(if (search.isBlank()) "Select all" else "Select all matching (${shown.size})", fontWeight = FontWeight.Medium)
                }
                HorizontalDivider()
                LazyColumn(Modifier.weight(1f)) {
                    items(shown, key = { it.phone + "|" + it.name }) { c ->
                        val checked = c in selected
                        Row(
                            Modifier.fillMaxWidth().clickable { selected = if (checked) selected - c else selected + c }
                                .padding(horizontal = 14.dp, vertical = 8.dp),
                            verticalAlignment = Alignment.CenterVertically,
                        ) {
                            Checkbox(checked = checked, onCheckedChange = null)
                            Spacer(Modifier.width(10.dp))
                            Avatar(c.name.ifBlank { c.phone }, c.phone)
                            Spacer(Modifier.width(12.dp))
                            Column(Modifier.weight(1f)) {
                                Text(c.name.ifBlank { "No name" }, fontWeight = FontWeight.SemiBold, maxLines = 1, overflow = TextOverflow.Ellipsis)
                                Text(c.phone, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                            }
                        }
                    }
                }
                HorizontalDivider()
                Button(
                    onClick = { onAdd(contacts.filter { it in selected }) },
                    enabled = selected.isNotEmpty(),
                    modifier = Modifier.fillMaxWidth().padding(12.dp).height(50.dp),
                ) {
                    Text(if (selected.isEmpty()) "Select contacts to add" else "Add ${selected.size} contact${if (selected.size == 1) "" else "s"} to WatNexus", fontWeight = FontWeight.SemiBold)
                }
            }
        }
    }
}
