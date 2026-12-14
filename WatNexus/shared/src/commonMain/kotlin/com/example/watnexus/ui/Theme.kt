package com.example.watnexus.ui

import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.darkColorScheme
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Color

object Brand {
    val Green = Color(0xFF25D366)
    val GreenDark = Color(0xFF128C4A)
    val Blue = Color(0xFF3B82F6)
    val Navy = Color(0xFF0B1424)
    val Tick = Color(0xFF53BDEB)
    val Danger = Color(0xFFE11D48)
    val Warning = Color(0xFFF59E0B)
}

private val Light = lightColorScheme(
    primary = Brand.GreenDark,
    onPrimary = Color.White,
    primaryContainer = Color(0xFFD9FBE6),
    onPrimaryContainer = Color(0xFF053B21),
    secondary = Brand.Blue,
    onSecondary = Color.White,
    secondaryContainer = Color(0xFFDCE8FF),
    onSecondaryContainer = Color(0xFF0B2A5C),
    background = Color(0xFFF7F8FA),
    surface = Color.White,
    surfaceVariant = Color(0xFFEEF1F4),
    onSurfaceVariant = Color(0xFF5B6472),
    outlineVariant = Color(0xFFE1E5EA),
    error = Brand.Danger,
)

private val Dark = darkColorScheme(
    primary = Brand.Green,
    onPrimary = Color(0xFF032612),
    primaryContainer = Color(0xFF0F3D26),
    onPrimaryContainer = Color(0xFFC9F7DA),
    secondary = Color(0xFF8AB4FF),
    onSecondary = Color(0xFF0B2A5C),
    secondaryContainer = Color(0xFF1B2F55),
    onSecondaryContainer = Color(0xFFDCE8FF),
    background = Brand.Navy,
    surface = Color(0xFF101B2E),
    surfaceVariant = Color(0xFF1A2639),
    onSurfaceVariant = Color(0xFF9AA6B8),
    outlineVariant = Color(0xFF243247),
    error = Color(0xFFFB7185),
)

@Composable
fun WatNexusTheme(content: @Composable () -> Unit) {
    MaterialTheme(colorScheme = if (isSystemInDarkTheme()) Dark else Light, content = content)
}

/** Bubble colours like WhatsApp's: green for us, neutral for the customer. */
object Bubble {
    @Composable
    fun outgoing(): Color = if (isSystemInDarkTheme()) Color(0xFF005C4B) else Color(0xFFD9FDD3)

    @Composable
    fun incoming(): Color = if (isSystemInDarkTheme()) Color(0xFF1F2C3F) else Color.White

    @Composable
    fun chatBackground(): Color = if (isSystemInDarkTheme()) Color(0xFF0B141A) else Color(0xFFEFEAE2)
}
