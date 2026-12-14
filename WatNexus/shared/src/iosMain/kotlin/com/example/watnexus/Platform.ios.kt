package com.example.watnexus

import platform.UIKit.UIDevice

class IOSPlatform : Platform {
    override val name: String = UIDevice.currentDevice.name.ifBlank { UIDevice.currentDevice.systemName() + " " + UIDevice.currentDevice.systemVersion }
}

actual fun getPlatform(): Platform = IOSPlatform()
