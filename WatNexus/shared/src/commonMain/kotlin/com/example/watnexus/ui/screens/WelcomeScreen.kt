package com.example.watnexus.ui.screens

import androidx.compose.animation.core.Animatable
import androidx.compose.animation.core.FastOutSlowInEasing
import androidx.compose.animation.core.tween
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.platform.LocalUriHandler
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import com.example.watnexus.data.SERVER
import com.example.watnexus.ui.AppIcons
import com.example.watnexus.ui.Brand
import com.example.watnexus.ui.BrandBackdrop
import com.example.watnexus.ui.LogoBadge
import com.example.watnexus.ui.Wordmark
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

private class Feature(val icon: ImageVector, val tint: Color, val title: String, val body: String)

private val features = listOf(
    Feature(AppIcons.Chats, Brand.Green, "Every chat, every number", "Reply to customers from all your WhatsApp numbers in one inbox."),
    Feature(AppIcons.Contacts, Brand.Blue, "Contacts on hand", "Look people up, add notes and tags, and start new chats."),
    Feature(AppIcons.Campaigns, Color(0xFFF59E0B), "Campaigns on the go", "Send approved templates to your lists and watch the results."),
)

/** First screen for signed-out users: what the app does, then sign in. */
@Composable
fun WelcomeScreen(onSignIn: () -> Unit) {
    val uri = LocalUriHandler.current
    // hero, three features, buttons: each fades up a moment after the last
    val steps = remember { List(5) { Animatable(0f) } }
    LaunchedEffect(Unit) {
        steps.forEachIndexed { i, a ->
            launch {
                delay(110L * i)
                a.animateTo(1f, tween(480, easing = FastOutSlowInEasing))
            }
        }
    }
    fun Modifier.rise(i: Int) = graphicsLayer {
        alpha = steps[i].value
        translationY = (1f - steps[i].value) * 40f
    }

    Box(Modifier.fillMaxSize().background(BrandBackdrop).safeDrawingPadding(), contentAlignment = Alignment.TopCenter) {
        Column(
            modifier = Modifier
                .widthIn(max = 480.dp)
                .fillMaxSize()
                .verticalScroll(rememberScrollState())
                .padding(horizontal = 24.dp, vertical = 20.dp),
            horizontalAlignment = Alignment.CenterHorizontally,
        ) {
            Wordmark(height = 26.dp)
            Spacer(Modifier.height(36.dp))

            Column(horizontalAlignment = Alignment.CenterHorizontally, modifier = Modifier.rise(0)) {
                LogoBadge(size = 104.dp)
                Spacer(Modifier.height(24.dp))
                Text(
                    "Your team's WhatsApp inbox, in your pocket",
                    color = Color.White,
                    style = MaterialTheme.typography.headlineSmall,
                    fontWeight = FontWeight.Bold,
                    textAlign = TextAlign.Center,
                )
                Text(
                    "Keep up with customers wherever you are. Everything stays in sync with the WatNexus dashboard.",
                    color = Color(0xFFB6C2D1),
                    style = MaterialTheme.typography.bodyMedium,
                    textAlign = TextAlign.Center,
                    modifier = Modifier.padding(top = 10.dp),
                )
            }

            Spacer(Modifier.height(28.dp))
            Column(verticalArrangement = Arrangement.spacedBy(12.dp), modifier = Modifier.fillMaxWidth()) {
                features.forEachIndexed { i, f -> FeatureRow(f, Modifier.rise(i + 1)) }
            }

            Spacer(Modifier.height(32.dp))
            Column(horizontalAlignment = Alignment.CenterHorizontally, modifier = Modifier.fillMaxWidth().rise(4)) {
                Button(
                    onClick = onSignIn,
                    colors = ButtonDefaults.buttonColors(containerColor = Brand.Green, contentColor = Brand.Navy),
                    shape = RoundedCornerShape(14.dp),
                    modifier = Modifier.fillMaxWidth().height(52.dp),
                ) {
                    Text("Sign in", fontWeight = FontWeight.Bold, style = MaterialTheme.typography.titleMedium)
                }
                TextButton(onClick = { uri.openUri("$SERVER/register") }, modifier = Modifier.padding(top = 6.dp)) {
                    Text("New to WatNexus? Create an account", color = Color(0xFFB6C2D1))
                }
            }
        }
    }
}

@Composable
private fun FeatureRow(feature: Feature, modifier: Modifier) {
    Row(
        modifier = modifier
            .fillMaxWidth()
            .clip(RoundedCornerShape(16.dp))
            .background(Color.White.copy(alpha = 0.06f))
            .padding(14.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Box(
            modifier = Modifier.size(42.dp).clip(RoundedCornerShape(12.dp)).background(feature.tint.copy(alpha = 0.18f)),
            contentAlignment = Alignment.Center,
        ) {
            Icon(feature.icon, contentDescription = null, tint = feature.tint, modifier = Modifier.size(22.dp))
        }
        Column(Modifier.padding(start = 14.dp)) {
            Text(feature.title, color = Color.White, style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.SemiBold)
            Text(feature.body, color = Color(0xFFB6C2D1), style = MaterialTheme.typography.bodySmall)
        }
    }
}
