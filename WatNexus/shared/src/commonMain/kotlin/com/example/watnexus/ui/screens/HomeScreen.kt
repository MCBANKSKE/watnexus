package com.example.watnexus.ui.screens

import androidx.compose.foundation.layout.padding
import androidx.compose.material3.DropdownMenu
import androidx.compose.material3.DropdownMenuItem
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.NavigationBar
import androidx.compose.material3.NavigationBarItem
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TopAppBar
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.text.font.FontWeight
import com.example.watnexus.Navigator
import com.example.watnexus.data.Profile
import com.example.watnexus.data.Session
import com.example.watnexus.data.WatNexusApi
import com.example.watnexus.ui.AppIcons
import kotlinx.coroutines.launch

enum class Tab(val label: String, val icon: ImageVector) {
    Chats("Chats", AppIcons.Chats),
    Contacts("Contacts", AppIcons.Contacts),
    Campaigns("Campaigns", AppIcons.Campaigns),
}

/** What the home tabs remember while a chat or contact is open on top. */
class HomeState {
    var tab by mutableStateOf(Tab.Chats)

    /** null = chats from all numbers. */
    var numberId by mutableStateOf<Long?>(null)
    var filter by mutableStateOf("open")
    var chatSearch by mutableStateOf("")
    var contactSearch by mutableStateOf("")
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun HomeScreen(api: WatNexusApi, session: Session, profile: Profile, navigator: Navigator, home: HomeState) {
    val tabs = if (profile.user.canManage) Tab.entries else listOf(Tab.Chats, Tab.Contacts)
    if (home.tab !in tabs) home.tab = Tab.Chats

    var menu by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()

    Scaffold(
        topBar = {
            TopAppBar(
                title = {
                    androidx.compose.foundation.layout.Column {
                        Text(home.tab.label, fontWeight = FontWeight.Bold)
                        Text(profile.company.name, style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                    }
                },
                actions = {
                    IconButton(onClick = { menu = true }) { Icon(AppIcons.More, contentDescription = "Menu") }
                    DropdownMenu(expanded = menu, onDismissRequest = { menu = false }) {
                        DropdownMenuItem(
                            text = {
                                androidx.compose.foundation.layout.Column {
                                    Text(profile.user.name, fontWeight = FontWeight.SemiBold)
                                    Text(
                                        "${profile.user.email} · ${if (profile.user.role == "admin") "Admin" else "Agent"}",
                                        style = MaterialTheme.typography.labelSmall,
                                        color = MaterialTheme.colorScheme.onSurfaceVariant,
                                    )
                                }
                            },
                            onClick = {},
                            enabled = false,
                        )
                        if (profile.companies.size > 1) {
                            HorizontalDivider()
                            profile.companies.forEach { company ->
                                DropdownMenuItem(
                                    text = { Text((if (company.id == profile.company.id) "✓ " else "    ") + company.name) },
                                    onClick = {
                                        menu = false
                                        if (company.id != profile.company.id) session.switchCompany(company.id)
                                    },
                                )
                            }
                        }
                        HorizontalDivider()
                        DropdownMenuItem(
                            text = { Text("Sign out", color = MaterialTheme.colorScheme.error) },
                            onClick = {
                                menu = false
                                scope.launch {
                                    api.logout()
                                    session.signOut()
                                }
                            },
                        )
                    }
                },
            )
        },
        bottomBar = {
            NavigationBar {
                tabs.forEach { tab ->
                    NavigationBarItem(
                        selected = home.tab == tab,
                        onClick = { home.tab = tab },
                        icon = { Icon(tab.icon, contentDescription = null) },
                        label = { Text(tab.label) },
                    )
                }
            }
        },
    ) { padding ->
        val modifier = Modifier.padding(padding)
        when (home.tab) {
            Tab.Chats -> ChatsTab(api, home, navigator, modifier)
            Tab.Contacts -> ContactsTab(api, home, navigator, modifier, profile.company.name)
            Tab.Campaigns -> CampaignsTab(api, navigator, modifier)
        }
    }
}
