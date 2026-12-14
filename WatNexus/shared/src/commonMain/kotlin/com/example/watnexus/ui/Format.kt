package com.example.watnexus.ui

import kotlinx.datetime.LocalDateTime
import kotlinx.datetime.TimeZone
import kotlinx.datetime.toLocalDateTime
import kotlin.time.Clock
import kotlin.time.ExperimentalTime
import kotlin.time.Instant

/** Dates and labels shown in the app. */
@OptIn(ExperimentalTime::class)
object Format {
    private val months = listOf("Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec")

    fun instant(iso: String?): Instant? = iso?.let { runCatching { Instant.parse(it) }.getOrNull() }

    private fun local(iso: String?): LocalDateTime? = instant(iso)?.toLocalDateTime(TimeZone.currentSystemDefault())

    private fun two(n: Int) = n.toString().padStart(2, '0')

    /** "14:05" today, otherwise "3 Dec". For chat lists. */
    fun short(iso: String?): String {
        val time = local(iso) ?: return ""
        val today = Clock.System.now().toLocalDateTime(TimeZone.currentSystemDefault()).date

        return if (time.date == today) clock(time) else "${time.date.day} ${months[time.date.month.ordinal]}"
    }

    /** "14:05" */
    fun time(iso: String?): String = local(iso)?.let { clock(it) } ?: ""

    /** "3 Dec 2026, 14:05" */
    fun full(iso: String?): String {
        val t = local(iso) ?: return ""
        return "${t.date.day} ${months[t.date.month.ordinal]} ${t.date.year}, ${clock(t)}"
    }

    /** Day header in a chat: "Today", "Yesterday" or "3 Dec 2026". */
    fun day(iso: String?): String {
        val t = local(iso) ?: return ""
        val now = Clock.System.now()
        val zone = TimeZone.currentSystemDefault()
        val today = now.toLocalDateTime(zone).date
        val yesterday = (now - kotlin.time.Duration.parse("24h")).toLocalDateTime(zone).date

        return when (t.date) {
            today -> "Today"
            yesterday -> "Yesterday"
            else -> "${t.date.day} ${months[t.date.month.ordinal]} ${t.date.year}"
        }
    }

    /** "5 h 20 min" until [iso], or null if it has passed. */
    fun remaining(iso: String?): String? {
        val end = instant(iso) ?: return null
        val left = end - Clock.System.now()

        if (left.isNegative()) return null

        val minutes = left.inWholeMinutes
        return if (minutes >= 60) "${minutes / 60} h ${minutes % 60} min" else "$minutes min"
    }

    private fun clock(t: LocalDateTime) = "${two(t.hour)}:${two(t.minute)}"

    fun initials(name: String): String {
        val parts = name.trim().removePrefix("+").split(Regex("\\s+")).filter { it.isNotEmpty() }
        if (parts.isEmpty()) return "#"
        if (parts[0].first().isDigit()) return "#"
        return (parts[0].take(1) + (parts.getOrNull(1)?.take(1) ?: "")).uppercase()
    }

    /** A stable hue per phone number, for avatar colours. */
    fun hue(key: String): Float = ((key.hashCode() % 360 + 360) % 360).toFloat()

    fun mediaLabel(type: String): String? = when (type) {
        "image" -> "📷 Photo"
        "video" -> "🎬 Video"
        "audio" -> "🎵 Voice note"
        "document" -> "📄 Document"
        "sticker" -> "🙂 Sticker"
        "location" -> "📍 Location"
        else -> null
    }

    fun status(status: String): String = when (status) {
        "open" -> "Open"
        "pending" -> "Pending"
        "closed" -> "Closed"
        "draft" -> "Draft"
        "scheduled" -> "Scheduled"
        "running", "sending", "processing" -> "Sending"
        "completed" -> "Completed"
        "failed" -> "Failed"
        "cancelled" -> "Cancelled"
        "paused" -> "Paused"
        else -> status.replaceFirstChar { it.uppercase() }
    }
}
