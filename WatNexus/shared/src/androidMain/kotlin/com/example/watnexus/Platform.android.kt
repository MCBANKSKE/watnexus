package com.example.watnexus

import android.os.Build

class AndroidPlatform : Platform {
    override val name: String = "${Build.MANUFACTURER} ${Build.MODEL}".trim().ifBlank { "Android ${Build.VERSION.SDK_INT}" }
}

actual fun getPlatform(): Platform = AndroidPlatform()
