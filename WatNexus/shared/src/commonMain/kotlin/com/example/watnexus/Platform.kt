package com.example.watnexus

interface Platform {
    val name: String
}

expect fun getPlatform(): Platform
