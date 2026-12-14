package com.example.watnexus

import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import com.example.watnexus.data.ApiException
import com.example.watnexus.data.Session
import com.example.watnexus.data.WatNexusApi
import com.example.watnexus.ui.EmptyState
import com.example.watnexus.ui.Loading
import com.example.watnexus.ui.WatNexusTheme
import com.example.watnexus.ui.screens.CampaignScreen
import com.example.watnexus.ui.screens.ChatScreen
import com.example.watnexus.ui.screens.ContactScreen
import com.example.watnexus.ui.screens.HomeScreen
import com.example.watnexus.ui.screens.HomeState
import com.example.watnexus.ui.screens.LoginScreen
import com.example.watnexus.ui.screens.NewCampaignScreen

/** Screens above the home tabs. */
sealed interface Route {
    data class Chat(val id: Long) : Route
    data class Contact(val id: Long) : Route
    data class Campaign(val id: Long) : Route
    data object NewCampaign : Route
}

/** A tiny back stack; Android's back button pops it (see MainActivity). */
class Navigator {
    val stack = mutableStateListOf<Route>()

    fun open(route: Route) {
        stack.add(route)
    }

    /** Replace the top screen (e.g. after creating a campaign, show it). */
    fun replace(route: Route) {
        if (stack.isNotEmpty()) stack.removeAt(stack.lastIndex)
        stack.add(route)
    }

    fun back(): Boolean {
        if (stack.isEmpty()) return false
        stack.removeAt(stack.lastIndex)
        return true
    }
}

/** Lets the platform's back button reach the shared navigator. */
object BackPress {
    var handler: (() -> Boolean)? = null

    /** True if the app handled the back press. */
    fun handle(): Boolean = handler?.invoke() == true
}

@Composable
fun App() {
    WatNexusTheme {
        val session = remember { Session() }
        val api = remember { WatNexusApi(session).also { it.onSignedOut = { session.signOut() } } }

        if (!session.signedIn) {
            LoginScreen(api = api, session = session)
        } else {
            SignedIn(api, session)
        }
    }
}

@Composable
private fun SignedIn(api: WatNexusApi, session: Session) {
    val navigator = remember { Navigator() }
    val home = remember(session.companyId) { HomeState() }
    var error by remember { mutableStateOf<String?>(null) }
    var attempt by remember { mutableStateOf(0) }

    DisposableEffect(navigator) {
        BackPress.handler = { navigator.back() }
        onDispose { BackPress.handler = null }
    }

    LaunchedEffect(session.companyId, attempt) {
        if (session.profile == null) {
            error = null
            try {
                session.profile = api.me()
            } catch (e: ApiException) {
                error = e.message
            }
        }
    }

    val profile = session.profile

    if (profile == null) {
        if (error != null) {
            EmptyState("Couldn't load your account", error, action = "Try again") { attempt++ }
        } else {
            Loading()
        }
        return
    }

    when (val top = navigator.stack.lastOrNull()) {
        null -> HomeScreen(api, session, profile, navigator, home)
        is Route.Chat -> ChatScreen(api, top.id, navigator)
        is Route.Contact -> ContactScreen(api, top.id, navigator)
        is Route.Campaign -> CampaignScreen(api, top.id, navigator)
        Route.NewCampaign -> NewCampaignScreen(api, navigator)
    }
}
