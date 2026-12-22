package com.example.watnexus.ui.screens

import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.FloatingActionButton
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBar
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.runtime.snapshotFlow
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.example.watnexus.Navigator
import com.example.watnexus.Route
import com.example.watnexus.data.ApiException
import com.example.watnexus.data.Contact
import com.example.watnexus.data.ContactDetail
import com.example.watnexus.data.PhoneNumber
import com.example.watnexus.data.WatNexusApi
import com.example.watnexus.ui.AppIcons
import com.example.watnexus.ui.Avatar
import com.example.watnexus.ui.EmptyState
import com.example.watnexus.ui.ErrorBar
import com.example.watnexus.ui.Format
import com.example.watnexus.ui.Loading
import com.example.watnexus.ui.Pill
import com.example.watnexus.ui.StatusPill
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.distinctUntilChanged
import kotlinx.coroutines.launch

@Composable
fun ContactsTab(api: WatNexusApi, home: HomeState, navigator: Navigator, modifier: Modifier, companyName: String? = null) {
    var contacts by remember { mutableStateOf<List<Contact>?>(null) }
    var total by remember { mutableStateOf(0) }
    var page by remember { mutableStateOf(1) }
    var lastPage by remember { mutableStateOf(1) }
    var error by remember { mutableStateOf<String?>(null) }
    var adding by remember { mutableStateOf(false) }
    val listState = rememberLazyListState()

    suspend fun load(reset: Boolean = true) {
        try {
            val result = api.contacts(home.contactSearch, if (reset) 1 else page + 1)
            contacts = if (reset) result.items else (contacts.orEmpty() + result.items).distinctBy { it.id }
            page = result.page
            lastPage = result.lastPage
            total = result.total
            error = null
        } catch (e: ApiException) {
            error = e.message
            if (contacts == null) contacts = emptyList()
        }
    }

    var reloads by remember { mutableStateOf(0) }
    val phoneSync = rememberPhoneContactsSync(api, companyName) { reloads++ }

    LaunchedEffect(home.contactSearch, reloads) {
        if (home.contactSearch.isNotEmpty()) delay(400)
        load()
    }

    LaunchedEffect(listState) {
        snapshotFlow { listState.layoutInfo.visibleItemsInfo.lastOrNull()?.index ?: 0 }
            .distinctUntilChanged()
            .collect { last -> if (page < lastPage && last >= (contacts?.size ?: 0) - 5) load(reset = false) }
    }

    Box(modifier.fillMaxSize()) {
        Column(Modifier.fillMaxSize()) {
            OutlinedTextField(
                value = home.contactSearch,
                onValueChange = { home.contactSearch = it },
                placeholder = { Text(if (total > 0) "Search $total contacts" else "Search contacts") },
                leadingIcon = { Icon(AppIcons.Search, contentDescription = null, modifier = Modifier.size(20.dp)) },
                singleLine = true,
                shape = RoundedCornerShape(14.dp),
                modifier = Modifier.fillMaxWidth().padding(horizontal = 12.dp, vertical = 8.dp),
            )
            phoneSync.start?.let { start ->
                TextButton(onClick = start, modifier = Modifier.padding(horizontal = 4.dp)) {
                    Icon(AppIcons.Contacts, contentDescription = null, modifier = Modifier.size(18.dp))
                    Spacer(Modifier.width(8.dp))
                    Text("Add contacts from this phone")
                }
            }
            ErrorBar(error) { error = null }

            val list = contacts
            when {
                list == null -> Loading()
                list.isEmpty() -> EmptyState(
                    if (home.contactSearch.isNotBlank()) "No contacts match “${home.contactSearch}”" else "No contacts yet",
                    if (phoneSync.start != null) "Contacts are added when customers message you. Tap + to save one, or add them from this phone." else "Contacts are added when customers message you, or tap + to save one.",
                )
                else -> LazyColumn(state = listState, modifier = Modifier.fillMaxSize()) {
                    items(list, key = { it.id }) { contact ->
                        Row(
                            Modifier.fillMaxWidth().clickable { navigator.open(Route.Contact(contact.id)) }.padding(horizontal = 14.dp, vertical = 10.dp),
                            verticalAlignment = Alignment.CenterVertically,
                        ) {
                            Avatar(contact.name, contact.phone)
                            Spacer(Modifier.width(12.dp))
                            Column(Modifier.weight(1f)) {
                                Text(contact.name, fontWeight = FontWeight.SemiBold, maxLines = 1, overflow = TextOverflow.Ellipsis)
                                Text(contact.phone, style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                            }
                            if (contact.blocked) Pill("Opted out", MaterialTheme.colorScheme.error, MaterialTheme.colorScheme.errorContainer)
                        }
                        HorizontalDivider(Modifier.padding(start = 74.dp), color = MaterialTheme.colorScheme.outlineVariant)
                    }
                }
            }
        }

        FloatingActionButton(onClick = { adding = true }, modifier = Modifier.align(Alignment.BottomEnd).padding(16.dp)) {
            Icon(AppIcons.Add, contentDescription = "Add contact")
        }
    }

    if (adding) {
        AddContactDialog(api, onDismiss = { adding = false }) { saved ->
            adding = false
            navigator.open(Route.Contact(saved.id))
        }
    }
}

@Composable
private fun AddContactDialog(api: WatNexusApi, onDismiss: () -> Unit, onSaved: (Contact) -> Unit) {
    var phone by remember { mutableStateOf("") }
    var name by remember { mutableStateOf("") }
    var email by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    val scope = rememberCoroutineScope()

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Add contact") },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                OutlinedTextField(
                    value = phone, onValueChange = { phone = it }, label = { Text("WhatsApp number") },
                    placeholder = { Text("0712 345 678 or +44…") }, singleLine = true,
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone),
                )
                OutlinedTextField(value = name, onValueChange = { name = it }, label = { Text("Name") }, singleLine = true)
                OutlinedTextField(
                    value = email, onValueChange = { email = it }, label = { Text("Email (optional)") }, singleLine = true,
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email),
                )
                if (error != null) Text(error!!, color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.bodySmall)
            }
        },
        confirmButton = {
            TextButton(enabled = !busy && phone.isNotBlank(), onClick = {
                busy = true
                scope.launch {
                    try {
                        onSaved(api.saveContact(phone, name, email))
                    } catch (e: ApiException) {
                        error = e.message
                    } finally {
                        busy = false
                    }
                }
            }) { Text("Save") }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Cancel") } },
    )
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ContactScreen(api: WatNexusApi, id: Long, navigator: Navigator) {
    var contact by remember { mutableStateOf<ContactDetail?>(null) }
    var numbers by remember { mutableStateOf<List<PhoneNumber>>(emptyList()) }
    var error by remember { mutableStateOf<String?>(null) }
    var messaging by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()

    LaunchedEffect(id) {
        try {
            contact = api.contact(id)
            numbers = api.numbers()
        } catch (e: ApiException) {
            error = e.message
        }
    }

    Scaffold(
        topBar = {
            TopAppBar(
                navigationIcon = { IconButton(onClick = { navigator.back() }) { Icon(AppIcons.Back, contentDescription = "Back") } },
                title = { Text("Contact") },
            )
        },
    ) { padding ->
        Column(Modifier.padding(padding).fillMaxSize()) {
            ErrorBar(error) { error = null }
            val c = contact ?: run {
                if (error == null) Loading()
                return@Column
            }

            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp),
                horizontalAlignment = Alignment.CenterHorizontally,
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                Avatar(c.name, c.phone, size = 84.dp)
                Text(c.name, style = MaterialTheme.typography.headlineSmall, fontWeight = FontWeight.Bold)
                Text(c.phone, color = MaterialTheme.colorScheme.onSurfaceVariant)
                if (c.whatsappName != null && c.whatsappName != c.name) {
                    Text("On WhatsApp as “${c.whatsappName}”", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
                c.email?.let { Text(it, style = MaterialTheme.typography.bodySmall) }
                if (c.lists.isNotEmpty()) {
                    Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) { c.lists.take(4).forEach { Pill(it) } }
                }

                Button(onClick = { messaging = true }, enabled = !c.blocked, modifier = Modifier.fillMaxWidth().height(48.dp)) {
                    Icon(AppIcons.Chats, contentDescription = null, modifier = Modifier.size(18.dp))
                    Spacer(Modifier.width(8.dp))
                    Text("Message")
                }

                OutlinedButton(
                    onClick = {
                        scope.launch {
                            try {
                                val updated = api.setBlocked(c.id, !c.blocked)
                                contact = c.copy(blocked = updated.blocked)
                            } catch (e: ApiException) {
                                error = e.message
                            }
                        }
                    },
                    modifier = Modifier.fillMaxWidth(),
                ) { Text(if (c.blocked) "Allow messages again" else "Opt out (stop messages)") }

                if (c.conversations.isNotEmpty()) {
                    Text("Chats", style = MaterialTheme.typography.titleSmall, modifier = Modifier.fillMaxWidth().padding(top = 8.dp))
                    c.conversations.forEach { chat ->
                        Card(onClick = { navigator.open(Route.Chat(chat.id)) }, modifier = Modifier.fillMaxWidth()) {
                            Row(Modifier.padding(14.dp), verticalAlignment = Alignment.CenterVertically) {
                                Column(Modifier.weight(1f)) {
                                    Text("via ${chat.number?.label ?: "—"}", fontWeight = FontWeight.SemiBold)
                                    Text(
                                        chat.lastMessage ?: "No messages yet",
                                        style = MaterialTheme.typography.bodySmall,
                                        maxLines = 1,
                                        overflow = TextOverflow.Ellipsis,
                                        color = MaterialTheme.colorScheme.onSurfaceVariant,
                                    )
                                }
                                Column(horizontalAlignment = Alignment.End) {
                                    Text(Format.short(chat.lastMessageAt), style = MaterialTheme.typography.labelSmall)
                                    StatusPill(chat.status)
                                }
                            }
                        }
                    }
                }
            }
        }
    }

    if (messaging) {
        val c = contact
        if (c != null) {
            NewChatDialog(
                api = api,
                numbers = numbers,
                preferredNumber = null,
                contactId = c.id,
                onDismiss = { messaging = false },
                onOpened = {
                    messaging = false
                    navigator.open(Route.Chat(it.id))
                },
            )
        }
    }
}
