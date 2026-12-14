package com.example.watnexus.ui.screens

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.PaddingValues
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.Checkbox
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.FilterChip
import androidx.compose.material3.FloatingActionButton
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBar
import androidx.compose.material3.pulltorefresh.PullToRefreshBox
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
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
import com.example.watnexus.Navigator
import com.example.watnexus.Route
import com.example.watnexus.data.ApiException
import com.example.watnexus.data.Campaign
import com.example.watnexus.data.ContactList
import com.example.watnexus.data.PhoneNumber
import com.example.watnexus.data.Recipient
import com.example.watnexus.data.Template
import com.example.watnexus.data.WatNexusApi
import com.example.watnexus.ui.AppIcons
import com.example.watnexus.ui.EmptyState
import com.example.watnexus.ui.ErrorBar
import com.example.watnexus.ui.Format
import com.example.watnexus.ui.Loading
import com.example.watnexus.ui.StatusPill
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun CampaignsTab(api: WatNexusApi, navigator: Navigator, modifier: Modifier) {
    var campaigns by remember { mutableStateOf<List<Campaign>?>(null) }
    var refreshing by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    val scope = rememberCoroutineScope()

    suspend fun load() {
        try {
            campaigns = api.campaigns().items
            error = null
        } catch (e: ApiException) {
            error = e.message
            if (campaigns == null) campaigns = emptyList()
        }
    }

    LaunchedEffect(Unit) {
        while (true) {
            load()
            delay(20_000)
        }
    }

    Box(modifier.fillMaxSize()) {
        Column(Modifier.fillMaxSize()) {
            ErrorBar(error) { error = null }
            PullToRefreshBox(
                isRefreshing = refreshing,
                onRefresh = { scope.launch { refreshing = true; load(); refreshing = false } },
                modifier = Modifier.weight(1f),
            ) {
                val list = campaigns
                when {
                    list == null -> Loading()
                    list.isEmpty() -> EmptyState("No campaigns yet", "Send an approved template to a contact list. Tap + to create your first campaign.")
                    else -> LazyColumn(contentPadding = PaddingValues(12.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        items(list, key = { it.id }) { campaign -> CampaignCard(campaign) { navigator.open(Route.Campaign(campaign.id)) } }
                    }
                }
            }
        }
        FloatingActionButton(onClick = { navigator.open(Route.NewCampaign) }, modifier = Modifier.align(Alignment.BottomEnd).padding(16.dp)) {
            Icon(AppIcons.Add, contentDescription = "New campaign")
        }
    }
}

@Composable
private fun CampaignCard(campaign: Campaign, onClick: () -> Unit) {
    val s = campaign.stats
    Card(onClick = onClick, modifier = Modifier.fillMaxWidth()) {
        Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
            Row(verticalAlignment = Alignment.CenterVertically) {
                Text(campaign.name, fontWeight = FontWeight.SemiBold, maxLines = 1, overflow = TextOverflow.Ellipsis, modifier = Modifier.weight(1f))
                StatusPill(campaign.status)
            }
            Text(
                listOfNotNull(campaign.template, campaign.lists.takeIf { it.isNotEmpty() }?.joinToString(", "), Format.short(campaign.startedAt ?: campaign.createdAt))
                    .joinToString(" · "),
                style = MaterialTheme.typography.bodySmall,
                color = MaterialTheme.colorScheme.onSurfaceVariant,
                maxLines = 1,
                overflow = TextOverflow.Ellipsis,
            )
            if (s.recipients > 0) {
                LinearProgressIndicator(
                    progress = { ((s.sent + s.failed).toFloat() / s.recipients).coerceIn(0f, 1f) },
                    modifier = Modifier.fillMaxWidth().padding(top = 4.dp),
                )
                Text(
                    "${s.recipients} recipients · ${s.delivered} delivered · ${s.read} read" + if (s.failed > 0) " · ${s.failed} failed" else "",
                    style = MaterialTheme.typography.labelSmall,
                    color = MaterialTheme.colorScheme.onSurfaceVariant,
                )
            }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun CampaignScreen(api: WatNexusApi, id: Long, navigator: Navigator) {
    var campaign by remember { mutableStateOf<Campaign?>(null) }
    var recipients by remember { mutableStateOf<List<Recipient>>(emptyList()) }
    var error by remember { mutableStateOf<String?>(null) }
    var confirm by remember { mutableStateOf(false) }
    var busy by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()

    LaunchedEffect(id) {
        while (true) {
            try {
                campaign = api.campaign(id)
                recipients = api.recipients(id).items
                error = null
            } catch (e: ApiException) {
                error = e.message
            }
            delay(10_000)
        }
    }

    Scaffold(
        topBar = {
            TopAppBar(
                navigationIcon = { IconButton(onClick = { navigator.back() }) { Icon(AppIcons.Back, contentDescription = "Back") } },
                title = { Text(campaign?.name ?: "Campaign", maxLines = 1, overflow = TextOverflow.Ellipsis) },
                actions = { campaign?.let { StatusPill(it.status); Spacer(Modifier.width(12.dp)) } },
            )
        },
    ) { padding ->
        Column(Modifier.padding(padding).fillMaxSize()) {
            ErrorBar(error) { error = null }
            val c = campaign ?: run {
                if (error == null) Loading()
                return@Column
            }

            LazyColumn(contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                item {
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        Stat("Recipients", c.stats.recipients, Modifier.weight(1f))
                        Stat("Delivered", c.stats.delivered, Modifier.weight(1f))
                        Stat("Read", c.stats.read, Modifier.weight(1f))
                        Stat("Failed", c.stats.failed, Modifier.weight(1f))
                    }
                }
                item {
                    Card(Modifier.fillMaxWidth()) {
                        Column(Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                            Text("Template · ${c.template ?: "—"}", fontWeight = FontWeight.SemiBold)
                            c.templateBody?.let { Text(it, style = MaterialTheme.typography.bodyMedium) }
                            Text(
                                listOfNotNull(
                                    c.number?.let { "From $it" },
                                    c.lists.takeIf { it.isNotEmpty() }?.let { "To ${it.joinToString(", ")}" },
                                    c.startedAt?.let { "Started ${Format.full(it)}" },
                                ).joinToString("\n"),
                                style = MaterialTheme.typography.bodySmall,
                                color = MaterialTheme.colorScheme.onSurfaceVariant,
                            )
                        }
                    }
                }
                if (c.canSend) {
                    item {
                        Button(onClick = { confirm = true }, enabled = !busy, modifier = Modifier.fillMaxWidth().height(48.dp)) {
                            Text(if (c.status == "scheduled") "Send now instead" else "Send campaign")
                        }
                    }
                }
                if (recipients.isNotEmpty()) {
                    item { Text("Recipients", style = MaterialTheme.typography.titleSmall) }
                    items(recipients, key = { it.id }) { r ->
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Column(Modifier.weight(1f)) {
                                Text(r.name, maxLines = 1, overflow = TextOverflow.Ellipsis)
                                Text(r.error ?: r.phone, style = MaterialTheme.typography.labelSmall, color = if (r.error != null) MaterialTheme.colorScheme.error else MaterialTheme.colorScheme.onSurfaceVariant)
                            }
                            StatusPill(r.delivery ?: "pending")
                        }
                        HorizontalDivider(Modifier.padding(top = 8.dp), color = MaterialTheme.colorScheme.outlineVariant)
                    }
                }
            }
        }
    }

    if (confirm) {
        val c = campaign
        AlertDialog(
            onDismissRequest = { confirm = false },
            title = { Text("Send this campaign?") },
            text = { Text("“${c?.name}” will be sent to everyone on ${c?.lists?.joinToString(", ")?.ifBlank { null } ?: "its lists"}. This can't be undone.") },
            confirmButton = {
                TextButton(onClick = {
                    confirm = false
                    busy = true
                    scope.launch {
                        try {
                            campaign = api.sendCampaign(id)
                        } catch (e: ApiException) {
                            error = e.message
                        } finally {
                            busy = false
                        }
                    }
                }) { Text("Send") }
            },
            dismissButton = { TextButton(onClick = { confirm = false }) { Text("Cancel") } },
        )
    }
}

@Composable
private fun Stat(label: String, value: Int, modifier: Modifier) {
    Card(modifier) {
        Column(Modifier.padding(vertical = 12.dp).fillMaxWidth(), horizontalAlignment = Alignment.CenterHorizontally) {
            Text(value.toString(), style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
            Text(label, style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
}

/** Create a campaign: template, sending number, lists; save as draft or send now. */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun NewCampaignScreen(api: WatNexusApi, navigator: Navigator) {
    var templates by remember { mutableStateOf<List<Template>?>(null) }
    var lists by remember { mutableStateOf<List<ContactList>>(emptyList()) }
    var numbers by remember { mutableStateOf<List<PhoneNumber>>(emptyList()) }
    var name by remember { mutableStateOf("") }
    var template by remember { mutableStateOf<Template?>(null) }
    var values by remember { mutableStateOf(listOf<String>()) }
    var numberId by remember { mutableStateOf<Long?>(null) }
    var chosenLists by remember { mutableStateOf(setOf<Long>()) }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    val scope = rememberCoroutineScope()

    LaunchedEffect(Unit) {
        try {
            templates = api.templates()
            lists = api.contactLists()
            numbers = api.numbers().filter { it.connected }
            numberId = numbers.firstOrNull { it.isDefault }?.id ?: numbers.firstOrNull()?.id
        } catch (e: ApiException) {
            error = e.message
            templates = emptyList()
        }
    }

    fun save(sendNow: Boolean) {
        val t = template ?: return
        busy = true
        error = null
        scope.launch {
            try {
                val created = api.createCampaign(name, t.id, numberId, chosenLists.toList(), values, sendNow)
                navigator.replace(Route.Campaign(created.id))
            } catch (e: ApiException) {
                error = e.message
            } finally {
                busy = false
            }
        }
    }

    Scaffold(
        topBar = {
            TopAppBar(
                navigationIcon = { IconButton(onClick = { navigator.back() }) { Icon(AppIcons.Back, contentDescription = "Back") } },
                title = { Text("New campaign") },
            )
        },
    ) { padding ->
        Column(Modifier.padding(padding).fillMaxSize()) {
            ErrorBar(error) { error = null }
            if (templates == null) {
                Loading()
                return@Column
            }

            Column(
                Modifier.fillMaxSize().verticalScroll(rememberScrollState()).padding(16.dp),
                verticalArrangement = Arrangement.spacedBy(12.dp),
            ) {
                OutlinedTextField(value = name, onValueChange = { name = it }, label = { Text("Campaign name") }, singleLine = true, modifier = Modifier.fillMaxWidth())

                Text("Template", style = MaterialTheme.typography.titleSmall)
                if (templates.orEmpty().isEmpty()) {
                    Text("No approved templates yet. Create one in the dashboard under Templates.", style = MaterialTheme.typography.bodySmall)
                }
                templates.orEmpty().forEach { t ->
                    FilterChip(
                        selected = template?.id == t.id,
                        onClick = { template = t; values = List(t.variables) { "" } },
                        label = { Text(t.name) },
                    )
                }
                template?.let { t ->
                    Card(Modifier.fillMaxWidth()) { Text(t.body, Modifier.padding(12.dp), style = MaterialTheme.typography.bodySmall) }
                    values.forEachIndexed { index, value ->
                        OutlinedTextField(
                            value = value,
                            onValueChange = { v -> values = values.toMutableList().also { it[index] = v } },
                            label = { Text("Value for {{${index + 1}}}") },
                            supportingText = if (index == 0) ({ Text("Use {{contact.first_name}} for each customer's name.") }) else null,
                            singleLine = true,
                            modifier = Modifier.fillMaxWidth(),
                        )
                    }
                }

                if (numbers.size > 1) {
                    Text("Send from", style = MaterialTheme.typography.titleSmall)
                    numbers.forEach { n ->
                        FilterChip(selected = numberId == n.id, onClick = { numberId = n.id }, label = { Text("${n.label} · ${n.phoneNumber}") })
                    }
                }

                Text("Send to", style = MaterialTheme.typography.titleSmall)
                if (lists.isEmpty()) {
                    Text("No contact lists yet. Create one in the dashboard under Contact lists.", style = MaterialTheme.typography.bodySmall)
                }
                lists.forEach { list ->
                    Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.fillMaxWidth()) {
                        Checkbox(
                            checked = list.id in chosenLists,
                            onCheckedChange = { on -> chosenLists = if (on) chosenLists + list.id else chosenLists - list.id },
                        )
                        Text("${list.name} (${list.contacts})")
                    }
                }

                val ready = name.isNotBlank() && template != null && chosenLists.isNotEmpty() && values.all { it.isNotBlank() } && !busy
                Button(onClick = { save(sendNow = true) }, enabled = ready, modifier = Modifier.fillMaxWidth().height(48.dp)) { Text("Send now") }
                OutlinedButton(onClick = { save(sendNow = false) }, enabled = ready, modifier = Modifier.fillMaxWidth()) { Text("Save as draft") }
            }
        }
    }
}
