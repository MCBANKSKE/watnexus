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
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.DropdownMenu
import androidx.compose.material3.DropdownMenuItem
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.FilledIconButton
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TextField
import androidx.compose.material3.TextFieldDefaults
import androidx.compose.material3.TopAppBar
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontStyle
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.example.watnexus.Navigator
import com.example.watnexus.Route
import com.example.watnexus.data.ApiException
import com.example.watnexus.data.Conversation
import com.example.watnexus.data.Message
import com.example.watnexus.data.Template
import com.example.watnexus.data.WatNexusApi
import com.example.watnexus.ui.AppIcons
import com.example.watnexus.ui.AttachButton
import com.example.watnexus.ui.MessageMedia
import com.example.watnexus.ui.SendFileDialog
import io.github.vinceglb.filekit.PlatformFile
import com.example.watnexus.ui.Avatar
import com.example.watnexus.ui.Brand
import com.example.watnexus.ui.Bubble
import com.example.watnexus.ui.ErrorBar
import com.example.watnexus.ui.Format
import com.example.watnexus.ui.Loading
import com.example.watnexus.ui.StatusPill
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ChatScreen(api: WatNexusApi, id: Long, navigator: Navigator) {
    var chat by remember { mutableStateOf<Conversation?>(null) }
    var messages by remember { mutableStateOf<List<Message>>(emptyList()) }
    var hasMore by remember { mutableStateOf(false) }
    var loaded by remember { mutableStateOf(false) }
    var text by remember { mutableStateOf("") }
    var sending by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    var menu by remember { mutableStateOf(false) }
    var templates by remember { mutableStateOf(false) }
    var picked by remember { mutableStateOf<PlatformFile?>(null) }
    val listState = rememberLazyListState()
    val scope = rememberCoroutineScope()

    /** Fetch the chat and the newest messages, keeping older pages already loaded. */
    suspend fun refresh() {
        try {
            val latest = api.messages(id)
            val fresh = api.conversation(id)
            val olderLoaded = messages.filter { m -> latest.items.none { it.id == m.id } && m.id < (latest.items.firstOrNull()?.id ?: 0) }
            val newInbound = latest.items.any { m -> m.direction == "inbound" && messages.none { it.id == m.id } }
            if (!loaded) hasMore = latest.hasMore
            messages = olderLoaded + latest.items
            chat = fresh
            loaded = true
            error = null
            if (fresh.unreadCount > 0 || newInbound) {
                try {
                    api.markRead(id)
                } catch (_: ApiException) {
                    // Read receipts are best effort.
                }
            }
        } catch (e: ApiException) {
            error = e.message
            loaded = true
        }
    }

    LaunchedEffect(id) {
        refresh()
        while (true) {
            delay(5_000)
            refresh()
        }
    }

    // Messages with a date header whenever the day changes.
    val rows = remember(messages) {
        buildList<Triple<String, String, Message?>> {
            var lastDay = ""
            messages.forEach { m ->
                val day = Format.day(m.createdAt)
                if (day != lastDay) {
                    lastDay = day
                    add(Triple("day-${m.id}", day, null))
                }
                add(Triple("m-${m.id}", day, m))
            }
        }
    }

    // Keep the newest message in view.
    LaunchedEffect(messages.lastOrNull()?.id) {
        if (rows.isNotEmpty()) listState.animateScrollToItem(rows.size - 1 + if (hasMore) 1 else 0)
    }

    val contact = chat?.contact
    val name = contact?.name ?: "Chat"

    Scaffold(
        topBar = {
            TopAppBar(
                navigationIcon = {
                    IconButton(onClick = { navigator.back() }) { Icon(AppIcons.Back, contentDescription = "Back") }
                },
                title = {
                    Row(
                        verticalAlignment = Alignment.CenterVertically,
                        modifier = Modifier.clickable(enabled = contact != null) { contact?.let { navigator.open(Route.Contact(it.id)) } },
                    ) {
                        Avatar(name, contact?.phone ?: name, size = 38.dp)
                        Spacer(Modifier.width(10.dp))
                        Column {
                            Text(name, maxLines = 1, overflow = TextOverflow.Ellipsis, style = MaterialTheme.typography.titleMedium)
                            Text(
                                listOfNotNull(contact?.phone?.takeIf { it != name }, chat?.number?.let { "via ${it.label}" }).joinToString(" · "),
                                maxLines = 1,
                                overflow = TextOverflow.Ellipsis,
                                style = MaterialTheme.typography.labelSmall,
                                color = MaterialTheme.colorScheme.onSurfaceVariant,
                            )
                        }
                    }
                },
                actions = {
                    chat?.let { StatusPill(it.status) }
                    IconButton(onClick = { menu = true }) { Icon(AppIcons.More, contentDescription = "Chat options") }
                    DropdownMenu(expanded = menu, onDismissRequest = { menu = false }) {
                        listOf("open" to "Mark as open", "pending" to "Mark as pending", "closed" to "Close chat").forEach { (status, label) ->
                            DropdownMenuItem(
                                text = { Text(label) },
                                enabled = chat?.status != status,
                                onClick = {
                                    menu = false
                                    scope.launch {
                                        try {
                                            val updated = api.setStatus(id, status)
                                            chat = chat?.copy(status = updated.status)
                                        } catch (e: ApiException) {
                                            error = e.message
                                        }
                                    }
                                },
                            )
                        }
                        HorizontalDivider()
                        DropdownMenuItem(text = { Text("Send a template") }, onClick = { menu = false; templates = true })
                        contact?.let { c ->
                            DropdownMenuItem(text = { Text("View contact") }, onClick = { menu = false; navigator.open(Route.Contact(c.id)) })
                        }
                    }
                },
            )
        },
    ) { padding ->
        Column(Modifier.padding(padding).fillMaxSize().background(Bubble.chatBackground()).imePadding()) {
            ErrorBar(error) { error = null }

            Box(Modifier.weight(1f)) {
                if (!loaded) {
                    Loading()
                } else {
                    LazyColumn(
                        state = listState,
                        contentPadding = PaddingValues(horizontal = 10.dp, vertical = 8.dp),
                        verticalArrangement = Arrangement.spacedBy(4.dp),
                        modifier = Modifier.fillMaxSize(),
                    ) {
                        if (hasMore) {
                            item(key = "older") {
                                Box(Modifier.fillMaxWidth(), contentAlignment = Alignment.Center) {
                                    TextButton(onClick = {
                                        scope.launch {
                                            try {
                                                val older = api.messages(id, before = messages.firstOrNull()?.id)
                                                messages = older.items + messages
                                                hasMore = older.hasMore
                                            } catch (e: ApiException) {
                                                error = e.message
                                            }
                                        }
                                    }) { Text("Load older messages") }
                                }
                            }
                        }
                        items(rows, key = { it.first }) { (_, day, message) ->
                            if (message == null) DayHeader(day) else MessageBubble(api, message)
                        }
                    }
                }
            }

            chat?.let { c ->
                Composer(
                    chat = c,
                    text = text,
                    onText = { text = it },
                    sending = sending,
                    onSend = {
                        val body = text.trim()
                        if (body.isEmpty() || sending) return@Composer
                        sending = true
                        scope.launch {
                            try {
                                val sent = api.reply(id, body)
                                messages = messages + sent
                                text = ""
                            } catch (e: ApiException) {
                                error = e.message
                            } finally {
                                sending = false
                            }
                        }
                    },
                    onTemplate = { templates = true },
                    onFile = { picked = it },
                )
            }
        }
    }

    picked?.let { file ->
        SendFileDialog(
            file = file,
            onDismiss = { picked = null },
            onSend = { upload, caption ->
                val sent = api.sendMedia(id, upload, caption)
                messages = messages + sent
                picked = null
            },
        )
    }

    if (templates) {
        TemplateDialog(
            api = api,
            onDismiss = { templates = false },
            onSend = { template, values ->
                val sent = api.sendTemplate(id, template.id, values)
                messages = messages + sent
                templates = false
            },
        )
    }
}

@Composable
private fun DayHeader(day: String) {
    Box(Modifier.fillMaxWidth().padding(vertical = 6.dp), contentAlignment = Alignment.Center) {
        Text(
            day,
            style = MaterialTheme.typography.labelSmall,
            color = MaterialTheme.colorScheme.onSurfaceVariant,
            modifier = Modifier.clip(RoundedCornerShape(8.dp)).background(MaterialTheme.colorScheme.surface).padding(horizontal = 10.dp, vertical = 4.dp),
        )
    }
}

@Composable
private fun MessageBubble(api: WatNexusApi, message: Message) {
    val outbound = message.outbound

    Row(Modifier.fillMaxWidth(), horizontalArrangement = if (outbound) Arrangement.End else Arrangement.Start) {
        Surface(
            color = if (outbound) Bubble.outgoing() else Bubble.incoming(),
            shape = RoundedCornerShape(
                topStart = 14.dp, topEnd = 14.dp,
                bottomStart = if (outbound) 14.dp else 4.dp,
                bottomEnd = if (outbound) 4.dp else 14.dp,
            ),
            shadowElevation = 0.5.dp,
            modifier = Modifier.widthIn(max = 310.dp),
        ) {
            Column(Modifier.padding(horizontal = 10.dp, vertical = 6.dp)) {
                if (outbound && message.sentBy != null) {
                    Text(
                        senderLabel(message),
                        style = MaterialTheme.typography.labelSmall,
                        fontWeight = FontWeight.SemiBold,
                        color = MaterialTheme.colorScheme.primary,
                    )
                }
                if (message.template != null) {
                    Text("📄 Template · ${message.template}", style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
                if (message.hasMedia) {
                    MessageMedia(api, message)
                    Spacer(Modifier.height(4.dp))
                } else if (message.type == "location") {
                    Text("📍 Location", style = MaterialTheme.typography.bodySmall, fontStyle = FontStyle.Italic, color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
                val body = message.body
                if (!body.isNullOrBlank()) {
                    Text(body, style = MaterialTheme.typography.bodyMedium)
                } else if (!message.hasMedia && Format.mediaLabel(message.type) == null && message.template == null) {
                    Text("Unsupported message", style = MaterialTheme.typography.bodySmall, fontStyle = FontStyle.Italic, color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
                Row(Modifier.align(Alignment.End), verticalAlignment = Alignment.CenterVertically) {
                    Text(Format.time(message.createdAt), style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    if (outbound) {
                        Spacer(Modifier.width(4.dp))
                        Ticks(message.status)
                    }
                }
                message.error?.let {
                    Text("⚠ $it", style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.error)
                }
            }
        }
    }
}

private fun senderLabel(message: Message): String {
    val by = message.sentBy ?: return ""
    return when (by.type) {
        "user" -> by.userName ?: by.label
        "phone_app" -> "📱 Phone app"
        "imported" -> "Imported"
        "campaign" -> "📣 ${by.label}"
        "api" -> "⚙️ ${by.label}"
        "otp" -> "🔐 OTP"
        else -> by.label
    }
}

@Composable
private fun Ticks(status: String?) {
    val (symbol, color) = when (status) {
        "read" -> "✓✓" to Brand.Tick
        "delivered" -> "✓✓" to MaterialTheme.colorScheme.onSurfaceVariant
        "sent" -> "✓" to MaterialTheme.colorScheme.onSurfaceVariant
        "failed" -> "!" to MaterialTheme.colorScheme.error
        else -> "🕓" to MaterialTheme.colorScheme.onSurfaceVariant
    }
    Text(symbol, style = MaterialTheme.typography.labelSmall, fontWeight = FontWeight.Bold, color = color)
}

/**
 * Reply box. WhatsApp only allows free text within 24 hours of the
 * customer's last message; otherwise offer a template.
 */
@Composable
private fun Composer(
    chat: Conversation,
    text: String,
    onText: (String) -> Unit,
    sending: Boolean,
    onSend: () -> Unit,
    onTemplate: () -> Unit,
    onFile: (PlatformFile) -> Unit,
) {
    Surface(color = MaterialTheme.colorScheme.surface, modifier = Modifier.fillMaxWidth().navigationBarsPadding()) {
        Column {
            if (chat.canReply) {
                val left = Format.remaining(chat.windowClosesAt)
                val closingSoon = Format.instant(chat.windowClosesAt)?.let { (it - kotlin.time.Clock.System.now()).inWholeMinutes < 180 } == true
                if (closingSoon && left != null) {
                    Text(
                        "Free replies end in $left — after that, a template restarts the chat.",
                        style = MaterialTheme.typography.labelSmall,
                        color = Color(0xFF92400E),
                        modifier = Modifier.fillMaxWidth().background(Color(0xFFFEF3C7)).padding(horizontal = 12.dp, vertical = 6.dp),
                    )
                }
                Row(verticalAlignment = Alignment.Bottom, modifier = Modifier.padding(8.dp)) {
                    AttachButton(enabled = !sending, onPicked = onFile)
                    IconButton(onClick = onTemplate) { Icon(AppIcons.Template, contentDescription = "Send a template") }
                    TextField(
                        value = text,
                        onValueChange = onText,
                        placeholder = { Text("Message") },
                        maxLines = 5,
                        shape = RoundedCornerShape(22.dp),
                        colors = TextFieldDefaults.colors(
                            focusedIndicatorColor = Color.Transparent,
                            unfocusedIndicatorColor = Color.Transparent,
                        ),
                        modifier = Modifier.weight(1f).heightIn(min = 48.dp),
                    )
                    Spacer(Modifier.width(6.dp))
                    FilledIconButton(onClick = onSend, enabled = text.isNotBlank() && !sending, modifier = Modifier.size(48.dp), shape = CircleShape) {
                        Icon(AppIcons.Send, contentDescription = "Send")
                    }
                }
            } else {
                Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    Text(
                        if (chat.customerHasWritten) "The 24-hour reply window has closed." else "Start this chat with a template.",
                        fontWeight = FontWeight.SemiBold,
                    )
                    Text(
                        "WhatsApp only allows free messages within 24 hours of the customer's last message. Send an approved template — once they reply, you chat freely again.",
                        style = MaterialTheme.typography.bodySmall,
                        color = MaterialTheme.colorScheme.onSurfaceVariant,
                    )
                    if (chat.onBusinessApp) {
                        Text(
                            "Tip: you can also reply from the WhatsApp Business app on your phone — it has no 24-hour limit, and the message shows here.",
                            style = MaterialTheme.typography.bodySmall,
                            color = MaterialTheme.colorScheme.primary,
                        )
                    }
                    Button(onClick = onTemplate, modifier = Modifier.fillMaxWidth()) {
                        Icon(AppIcons.Template, contentDescription = null, modifier = Modifier.size(18.dp))
                        Spacer(Modifier.width(8.dp))
                        Text("Send a template")
                    }
                }
            }
        }
    }
}

/** Pick an approved template, fill its variables and send it. */
@Composable
fun TemplateDialog(api: WatNexusApi, onDismiss: () -> Unit, onSend: suspend (Template, List<String>) -> Unit) {
    var templates by remember { mutableStateOf<List<Template>?>(null) }
    var chosen by remember { mutableStateOf<Template?>(null) }
    var values by remember { mutableStateOf(listOf<String>()) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    val scope = rememberCoroutineScope()

    LaunchedEffect(Unit) {
        try {
            templates = api.templates()
        } catch (e: ApiException) {
            error = e.message
            templates = emptyList()
        }
    }

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(chosen?.name ?: "Choose a template") },
        text = {
            Column(Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                val t = chosen
                val list = templates
                when {
                    list == null -> Loading(Modifier.fillMaxWidth().heightIn(min = 80.dp))
                    t == null && list.isEmpty() -> Text("No approved templates yet. Create one in the WatNexus dashboard under Templates.")
                    t == null -> list.forEach { template ->
                        OutlinedButton(
                            onClick = { chosen = template; values = List(template.variables) { "" } },
                            modifier = Modifier.fillMaxWidth(),
                            shape = RoundedCornerShape(12.dp),
                        ) {
                            Column(Modifier.fillMaxWidth()) {
                                Text(template.name, fontWeight = FontWeight.SemiBold)
                                Text(template.body, style = MaterialTheme.typography.bodySmall, maxLines = 2, overflow = TextOverflow.Ellipsis, color = MaterialTheme.colorScheme.onSurfaceVariant)
                            }
                        }
                    }
                    else -> {
                        Text(t.body, style = MaterialTheme.typography.bodyMedium)
                        values.forEachIndexed { index, value ->
                            OutlinedTextField(
                                value = value,
                                onValueChange = { v -> values = values.toMutableList().also { it[index] = v } },
                                label = { Text("Value for {{${index + 1}}}") },
                                singleLine = true,
                                modifier = Modifier.fillMaxWidth(),
                            )
                        }
                        if (t.variables > 0) {
                            Text("Tip: type {{contact.first_name}} to use the customer's name.", style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                        }
                    }
                }
                if (error != null) Text(error!!, color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.bodySmall)
            }
        },
        confirmButton = {
            val t = chosen
            if (t != null) {
                TextButton(
                    enabled = !busy && values.all { it.isNotBlank() },
                    onClick = {
                        busy = true
                        scope.launch {
                            try {
                                onSend(t, values)
                            } catch (e: ApiException) {
                                error = e.message
                            } finally {
                                busy = false
                            }
                        }
                    },
                ) { Text("Send") }
            }
        },
        dismissButton = {
            TextButton(onClick = { if (chosen != null) chosen = null else onDismiss() }) { Text(if (chosen != null) "Back" else "Cancel") }
        },
    )
}
