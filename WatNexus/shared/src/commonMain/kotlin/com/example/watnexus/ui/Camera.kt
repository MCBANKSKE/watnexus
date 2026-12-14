package com.example.watnexus.ui

import androidx.compose.runtime.Composable
import io.github.vinceglb.filekit.PlatformFile

/**
 * Take a photo with the phone's camera. Returns a function that opens the
 * camera, or null where there is none.
 */
@Composable
expect fun rememberCamera(onResult: (PlatformFile?) -> Unit): (() -> Unit)?
