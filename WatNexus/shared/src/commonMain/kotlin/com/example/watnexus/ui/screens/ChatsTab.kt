package com.example.watnexus.ui.screens

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.LazyRow
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.FilterChip
import androidx.compose.material3.FloatingActionButton
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.pulltorefresh.PullToRefreshBox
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
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.example.watnexus.Navigator
import com.example.watnexus.Route
import com.example.watnexus.data.ApiException
import com.example.watnexus.data.Conversation
import com.example.watnexus.data.Counts
import com.example.watnexus.data.PhoneNumber
import com.example.watnexus.data.WatNexusApi
import com.example.watnexus.ui.AppIcons
import com.example.watnexus.ui.Avatar
import com.example.watnexus.ui.CountBadge
import com.example.watnexus.ui.EmptyState
import com.example.watnexus.ui.ErrorBar
import com.example.watnexus.ui.Format
import com.example.watnexus.ui.Loading
import com.example.watnexus.ui.Pill
import com.example.watnexus.ui.StatusPill
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.distinctUntilChanged
import kotlinx.coroutines.launch

private val filters = listOf("open" to "Open", "unread" to "Unread", "pending" to "Pending", "closed" to "Closed", "all" to "All")

/**
 * Chats from every WhatsApp number in one list, or from one number:
 * number chips on top, then status tabs and search.
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ChatsTab(api: WatNexusApi, home: HomeState, navigator: Navigator, modifier: Modifier) {
    var numbers by remember { mutableStateOf<List<PhoneNumber>>(emptyList()) }
    var chats by remember { mutableStateOf<List<Conversation>?>(null) }
    var counts by remember { mutableStateOf(Counts()) }
    var page by remember { mutableStateOf(1) }
    var lastPage by remember { mutableStateOf(1) }
    var refreshing by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    var newChat by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()
    val listState = rememberLazyListState()

    suspend fun load(reset: Boolean = true) {
        try {
            val next = if (reset) 1 else page + 1
            val result = api.conversations(home.numberId, home.filter, home.chatSearch, next)
            chats = if (reset) result.items else (chats.orEmpty() + result.items).distinctBy { it.id }
            counts = result.counts ?: counts
            page = result.page
            lastPage = result.lastPage
            numbers = api.numbers()
            error = null
        } catch (e: ApiException) {
            error = e.message
            if (chats == null) chats = emptyList()
        }
    }

    // Reload when a filter changes (search waits until typing pauses), then
    // refresh every 15 seconds while the list is on screen.
    LaunchedEffect(home.numberId, home.filter, home.chatSearch) {
        if (home.chatSearch.isNotEmpty()) delay(400)
        load()
        while (true) {
            delay(15_000)
            if (page == 1) load()
        }
    }

    // Load the next page near the end of the list.
    LaunchedEffect(listState) {
        snapshotFlow { listState.layoutInfo.visibleItemsInfo.lastOrNull()?.index ?: 0 }
            .distinctUntilChanged()
            .collect { last ->
                if (page < lastPage && last >= (chats?.size ?: 0) - 5) load(reset = false)
            }
    }

    Box(modifier.fillMaxSize()) {
        Column(Modifier.fillMaxSize()) {
            if (numbers.size > 1) {
                LazyRow(
                    contentPadding = PaddingValues(horizontal = 12.dp),
                    horizontalArrangement = Arrangement.spacedBy(8.dp),
                    modifier = Modifier.padding(top = 4.dp),
                ) {
                    item {
                        NumberChip("All numbers", numbers.sumOf { it.unreadChats }, home.numberId == null, connected = null) { home.numberId = null }
                    }
                    items(numbers, key = { it.id }) { n ->
                        NumberChip(n.label, n.unreadChats, home.numberId == n.id, connected = n.connected) { home.numberId = n.id }
                    }
                }
            }

            OutlinedTextField(
                value = home.chatSearch,
                onValueChange = { home.chatSearch = it },
                placeholder = { Text("Search name, number or message") },
                leadingIcon = { Icon(AppIcons.Search, contentDescription = null, modifier = Modifier.size(20.dp)) },
                singleLine = true,
                shape = RoundedCornerShape(14.dp),
                modifier = Modifier.fillMaxWidth().padding(horizontal = 12.dp, vertical = 8.dp),
            )

            LazyRow(contentPadding = PaddingValues(horizontal = 12.dp), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                items(filters) { (key, label) ->
                    val count = when (key) {
                        "open" -> counts.open; "unread" -> counts.unread; "pending" -> counts.pending; "closed" -> counts.closed; else -> counts.all
                    }
                    FilterChip(
                        selected = home.filter == key,
                        onClick = { home.filter = key },
                        label = { Text(if (count > 0) "$label  $count" else label) },
                    )
                }
            }

            ErrorBar(error) { error = null }

            PullToRefreshBox(
                isRefreshing = refreshing,
                onRefresh = {
                    scope.launch {
                        refreshing = true
                        load()
                        refreshing = false
                    }
                },
                modifier = Modifier.weight(1f),
            ) {
                val list = chats
                when {
                    list == null -> Loading()
                    list.isEmpty() -> EmptyState(
                        if (home.chatSearch.isNotBlank()) "No chats match “${home.chatSearch}”" else "No chats here",
                        if (home.filter != "all") "Try the All tab, or another number." else "Chats appear when a customer messages your WhatsApp number.",
                        action = if (home.filter != "all") "Show all" else null,
                    ) { home.filter = "all" }
                    else -> LazyColumn(state = listState, modifier = Modifier.fillMaxSize()) {
                        items(list, key = { it.id }) { chat ->
                            ChatRow(chat, showNumber = home.numberId == null && numbers.size > 1) {
                                navigator.open(Route.Chat(chat.id))
                            }
                            HorizontalDivider(Modifier.padding(start = 74.dp), color = MaterialTheme.colorScheme.outlineVariant)
                        }
                    }
                }
            }
        }

        FloatingActionButton(
            onClick = { newChat = true },
            modifier = Modifier.align(Alignment.BottomEnd).padding(16.dp),
        ) { Icon(AppIcons.Add, contentDescription = "New chat") }
    }

    if (newChat) {
        NewChatDialog(
            api = api,
            numbers = numbers,
            preferredNumber = home.numberId,
            onDismiss = { newChat = false },
            onOpened = {
                newChat = false
                navigator.open(Route.Chat(it.id))
            },
        )
    }
}

@Composable
private fun NumberChip(label: String, unread: Int, selected: Boolean, connected: Boolean?, onClick: () -> Unit) {
    FilterChip(
        selected = selected,
        onClick = onClick,
        leadingIcon = if (connected != null) {
            {
                Box(Modifier.size(8.dp).clip(CircleShape).background(if (connected) Color(0xFF22C55E) else Color.Gray))
            }
        } else null,
        label = {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(label, maxLines = 1, overflow = TextOverflow.Ellipsis)
                if (unread > 0) {
                    Spacer(Modifier.width(6.dp))
                    CountBadge(unread)
                }
            }
        },
    )
}

@Composable
private fun ChatRow(chat: Conversation, showNumber: Boolean, onClick: () -> Unit) {
    val name = chat.contact?.name ?: "Unknown"
    val unread = chat.unreadCount > 0

    Row(
        modifier = Modifier.fillMaxWidth().clickable(onClick = onClick).padding(horizontal = 14.dp, vertical = 10.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Avatar(name, chat.contact?.phone ?: name)
        Spacer(Modifier.width(12.dp))
        Column(Modifier.weight(1f)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                // Name and number tag take all the room the time leaves.
                Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.weight(1f)) {
                    Text(
                        name,
                        fontWeight = if (unread) FontWeight.Bold else FontWeight.SemiBold,
                        maxLines = 1,
                        overflow = TextOverflow.Ellipsis,
                        modifier = Modifier.weight(1f, fill = false),
                    )
                    if (showNumber && chat.number != null) {
                        Spacer(Modifier.width(6.dp))
                        Pill(chat.number.label)
                    }
                }
                Spacer(Modifier.width(8.dp))
                Text(
                    Format.short(chat.lastMessageAt),
                    style = MaterialTheme.typography.labelSmall,
                    color = if (unread) MaterialTheme.colorScheme.primary else MaterialTheme.colorScheme.onSurfaceVariant,
                    fontWeight = if (unread) FontWeight.Bold else FontWeight.Normal,
                )
            }
            Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(top = 3.dp)) {
                Text(
                    (if (chat.lastMessageOutbound) "You: " else "") + (chat.lastMessage ?: "No messages yet"),
                    style = MaterialTheme.typography.bodyMedium,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                    maxLines = 1,
                    overflow = TextOverflow.Ellipsis,
                    modifier = Modifier.weight(1f),
                )
                when {
                    unread -> CountBadge(chat.unreadCount)
                    chat.status != "open" -> StatusPill(chat.status)
                }
            }
        }
    }
}

/** Start a chat with any WhatsApp number (the first message must be a template). */
@Composable
fun NewChatDialog(
    api: WatNexusApi,
    numbers: List<PhoneNumber>,
    preferredNumber: Long?,
    contactId: Long? = null,
    onDismiss: () -> Unit,
    onOpened: (Conversation) -> Unit,
) {
    var phone by remember { mutableStateOf("") }
    var name by remember { mutableStateOf("") }
    var numberId by remember { mutableStateOf(preferredNumber ?: numbers.firstOrNull { it.isDefault }?.id ?: numbers.firstOrNull()?.id) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    val scope = rememberCoroutineScope()
    val connected = numbers.filter { it.connected }

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(if (contactId != null) "Message this contact" else "New chat") },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                if (contactId == null) {
                    OutlinedTextField(
                        value = phone,
                        onValueChange = { phone = it },
                        label = { Text("WhatsApp number") },
                        placeholder = { Text("0712 345 678 or +44…") },
                        singleLine = true,
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone),
                    )
                    OutlinedTextField(value = name, onValueChange = { name = it }, label = { Text("Name (optional)") }, singleLine = true)
                }
                if (connected.size > 1) {
                    Text("Send from", style = MaterialTheme.typography.labelLarge)
                    connected.forEach { n ->
                        FilterChip(selected = numberId == n.id, onClick = { numberId = n.id }, label = { Text("${n.label} · ${n.phoneNumber}") })
                    }
                }
                Text(
                    "WhatsApp needs an approved template to start a chat. Once the customer replies, you can chat freely for 24 hours.",
                    style = MaterialTheme.typography.bodySmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
                if (error != null) Text(error!!, color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.bodySmall)
            }
        },
        confirmButton = {
            TextButton(
                enabled = !busy && (contactId != null || phone.isNotBlank()),
                onClick = {
                    busy = true
                    scope.launch {
                        try {
                            onOpened(api.startChat(contactId = contactId, phone = phone.takeIf { contactId == null }, name = name, numberId = numberId))
                        } catch (e: ApiException) {
                            error = e.message
                        } finally {
                            busy = false
                        }
                    }
                },
            ) { Text("Open chat") }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Cancel") } },
    )
}
