package com.example.watnexus.ui.screens

import androidx.compose.animation.core.Animatable
import androidx.compose.animation.core.FastOutSlowInEasing
import androidx.compose.animation.core.LinearEasing
import androidx.compose.animation.core.RepeatMode
import androidx.compose.animation.core.Spring
import androidx.compose.animation.core.animateFloat
import androidx.compose.animation.core.infiniteRepeatable
import androidx.compose.animation.core.rememberInfiniteTransition
import androidx.compose.animation.core.spring
import androidx.compose.animation.core.tween
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberUpdatedState
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.graphicsLayer
import androidx.compose.ui.unit.dp
import com.example.watnexus.ui.Brand
import com.example.watnexus.ui.BrandBackdrop
import com.example.watnexus.ui.LogoBadge
import com.example.watnexus.ui.Wordmark
import kotlinx.coroutines.async
import kotlinx.coroutines.delay

/**
 * Animated launch screen: the badge pops in with a spring, signal rings
 * ripple out from it, then the wordmark and tagline rise into place.
 * Calls [onFinished] after about 1.8 seconds.
 */
@Composable
fun SplashScreen(onFinished: () -> Unit) {
    val finished by rememberUpdatedState(onFinished)
    val badgeScale = remember { Animatable(0.55f) }
    val badgeAlpha = remember { Animatable(0f) }
    val badgeTurn = remember { Animatable(-25f) }
    val word = remember { Animatable(0f) }
    val tagline = remember { Animatable(0f) }

    LaunchedEffect(Unit) {
        val a = async { badgeAlpha.animateTo(1f, tween(280)) }
        val b = async { badgeScale.animateTo(1f, spring(dampingRatio = Spring.DampingRatioMediumBouncy, stiffness = 220f)) }
        val c = async { badgeTurn.animateTo(0f, tween(650, easing = FastOutSlowInEasing)) }
        delay(380)
        val d = async { word.animateTo(1f, tween(520, easing = FastOutSlowInEasing)) }
        delay(260)
        tagline.animateTo(1f, tween(420))
        a.await(); b.await(); c.await(); d.await()
        delay(550)
        finished()
    }

    val pulse = rememberInfiniteTransition(label = "pulse")
    val ring by pulse.animateFloat(0f, 1f, infiniteRepeatable(tween(1600, easing = LinearEasing), RepeatMode.Restart), label = "ring")

    Box(Modifier.fillMaxSize().background(BrandBackdrop), contentAlignment = Alignment.Center) {
        Column(horizontalAlignment = Alignment.CenterHorizontally) {
            Box(contentAlignment = Alignment.Center, modifier = Modifier.size(220.dp)) {
                // Two rings half a cycle apart, like a signal going out.
                listOf(ring, (ring + 0.5f) % 1f).forEachIndexed { i, t ->
                    Box(
                        Modifier
                            .size(120.dp)
                            .graphicsLayer {
                                val s = 1f + t * 0.8f
                                scaleX = s; scaleY = s
                                alpha = (1f - t) * 0.55f * badgeAlpha.value
                            }
                            .border(2.dp, if (i == 0) Brand.Green else Brand.Blue, CircleShape),
                    )
                }
                LogoBadge(
                    size = 120.dp,
                    modifier = Modifier.graphicsLayer {
                        scaleX = badgeScale.value; scaleY = badgeScale.value
                        alpha = badgeAlpha.value
                        rotationZ = badgeTurn.value
                    },
                )
            }
            Spacer(Modifier.height(8.dp))
            Wordmark(
                height = 44.dp,
                modifier = Modifier.graphicsLayer {
                    alpha = word.value
                    translationY = (1f - word.value) * 36f
                },
            )
            Text(
                "Your team's WhatsApp inbox",
                color = Color(0xFFB6C2D1),
                style = MaterialTheme.typography.bodyMedium,
                modifier = Modifier
                    .padding(top = 10.dp)
                    .graphicsLayer {
                        alpha = tagline.value
                        translationY = (1f - tagline.value) * 18f
                    },
            )
        }
    }
}
