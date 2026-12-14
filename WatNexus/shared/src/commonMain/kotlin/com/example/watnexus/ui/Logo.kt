package com.example.watnexus.ui

import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.runtime.Composable
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.draw.shadow
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import com.example.watnexus.generated.resources.Res
import com.example.watnexus.generated.resources.logo_mark
import com.example.watnexus.generated.resources.logo_wordmark_dark
import org.jetbrains.compose.resources.painterResource

/** The WatNexus mark on a white disc, the same look as the app icon. */
@Composable
fun LogoBadge(size: Dp, modifier: Modifier = Modifier) {
    Box(
        modifier = modifier
            .size(size)
            .shadow(elevation = size / 8, shape = CircleShape, ambientColor = Brand.Green, spotColor = Brand.Green)
            .clip(CircleShape)
            .background(Color.White),
        contentAlignment = Alignment.Center,
    ) {
        Image(
            painter = painterResource(Res.drawable.logo_mark),
            contentDescription = "WatNexus",
            modifier = Modifier.padding(size * 0.16f),
        )
    }
}

/** "WatNexus" wordmark for dark backgrounds. */
@Composable
fun Wordmark(height: Dp, modifier: Modifier = Modifier) {
    Image(
        painter = painterResource(Res.drawable.logo_wordmark_dark),
        contentDescription = "WatNexus",
        contentScale = ContentScale.Fit,
        modifier = modifier.height(height),
    )
}

/** The navy backdrop shared by the splash, welcome and sign-in screens. */
val BrandBackdrop = androidx.compose.ui.graphics.Brush.verticalGradient(listOf(Brand.Navy, Color(0xFF0E2233)))
