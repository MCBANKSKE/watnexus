package com.example.watnexus.data

import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import com.russhwolf.settings.Settings

const val DEFAULT_SERVER = "https://wat-nexus.com"

/**
 * Who is signed in, kept on the device between launches. The token is a
 * personal access token for this device only; signing out revokes it.
 */
class Session(private val settings: Settings = Settings()) {
    var server by mutableStateOf(settings.getString(KEY_SERVER, DEFAULT_SERVER))
        private set

    var token by mutableStateOf(settings.getStringOrNull(KEY_TOKEN))
        private set

    /** Company to work in when the user belongs to more than one. */
    var companyId by mutableStateOf(settings.getLongOrNull(KEY_COMPANY))
        private set

    /** Loaded from /me after sign-in. */
    var profile by mutableStateOf<Profile?>(null)

    val signedIn: Boolean get() = token != null

    fun signIn(server: String, profile: Profile) {
        this.server = server
        this.token = profile.token
        this.companyId = profile.company.id
        this.profile = profile
        settings.putString(KEY_SERVER, server)
        profile.token?.let { settings.putString(KEY_TOKEN, it) }
        settings.putLong(KEY_COMPANY, profile.company.id)
    }

    fun switchCompany(id: Long) {
        companyId = id
        profile = null
        settings.putLong(KEY_COMPANY, id)
    }

    fun signOut() {
        token = null
        profile = null
        companyId = null
        settings.remove(KEY_TOKEN)
        settings.remove(KEY_COMPANY)
    }

    private companion object {
        const val KEY_SERVER = "server"
        const val KEY_TOKEN = "token"
        const val KEY_COMPANY = "company_id"
    }
}
