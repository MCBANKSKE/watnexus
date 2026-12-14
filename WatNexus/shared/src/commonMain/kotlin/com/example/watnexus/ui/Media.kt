package com.example.watnexus.ui

import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.aspectRatio
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawingPadding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.width
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.DropdownMenu
import androidx.compose.material3.DropdownMenuItem
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalUriHandler
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import com.example.watnexus.data.ApiException
import com.example.watnexus.data.Message
import com.example.watnexus.data.Upload
import com.example.watnexus.data.WatNexusApi
import io.github.vinceglb.filekit.FileKit
import io.github.vinceglb.filekit.ImageFormat
import io.github.vinceglb.filekit.PlatformFile
import io.github.vinceglb.filekit.compressImage
import io.github.vinceglb.filekit.dialogs.FileKitType
import io.github.vinceglb.filekit.dialogs.compose.rememberFilePickerLauncher
import io.github.vinceglb.filekit.extension
import io.github.vinceglb.filekit.name
import io.github.vinceglb.filekit.readBytes
import kotlinx.coroutines.launch
import org.jetbrains.compose.resources.ExperimentalResourceApi
import org.jetbrains.compose.resources.decodeToImageBitmap

/** Recently viewed images, so scrolling a chat doesn't download them again. */
object MediaCache {
    private const val MAX = 40
    private val images = LinkedHashMap<Long, ImageBitmap>()

    fun get(id: Long): ImageBitmap? = images[id]?.also {
        images.remove(id)
        images[id] = it
    }

    fun put(id: Long, image: ImageBitmap) {
        images[id] = image
        while (images.size > MAX) images.remove(images.keys.first())
    }
}

/** Open a link in the phone's browser, player or viewer. */
private fun androidx.compose.ui.platform.UriHandler.openSafely(url: String) {
    try {
        openUri(url)
    } catch (_: Exception) {
        // No app can open it; nothing else to do.
    }
}

@OptIn(ExperimentalResourceApi::class)
private fun decode(bytes: ByteArray): ImageBitmap? = runCatching { bytes.decodeToImageBitmap() }.getOrNull()

/**
 * The attachment inside a chat bubble: photos and stickers inline (tap for
 * full screen); video, voice notes and documents open in the phone's own
 * player or viewer.
 */
@Composable
fun MessageMedia(api: WatNexusApi, message: Message) {
    val url = message.mediaUrl
    val uri = LocalUriHandler.current

    if (url == null) {
        Format.mediaLabel(message.type)?.let {
            Text("$it · not available", style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
        return
    }

    when (message.type) {
        "image", "sticker" -> InlineImage(api, message, url, sticker = message.type == "sticker")
        else -> FileCard(
            icon = when (message.type) {
                "video", "audio" -> AppIcons.Play
                else -> AppIcons.Template
            },
            title = when (message.type) {
                "video" -> "Video"
                "audio" -> "Voice note"
                else -> message.mediaFilename ?: "Document"
            },
            subtitle = when (message.type) {
                "video" -> "Tap to play"
                "audio" -> "Tap to listen"
                else -> listOfNotNull(fileKind(message.mimeType, message.mediaFilename), "Tap to open").joinToString(" · ")
            },
        ) { uri.openSafely(url) }
    }
}

@Composable
private fun InlineImage(api: WatNexusApi, message: Message, url: String, sticker: Boolean) {
    var image by remember(message.id) { mutableStateOf(MediaCache.get(message.id)) }
    var failed by remember(message.id) { mutableStateOf<String?>(null) }
    var full by remember { mutableStateOf(false) }

    LaunchedEffect(message.id) {
        if (image != null) return@LaunchedEffect
        try {
            val decoded = decode(api.download(url))
            if (decoded != null) {
                MediaCache.put(message.id, decoded)
                image = decoded
            } else {
                failed = "Can't show this image"
            }
        } catch (e: ApiException) {
            failed = e.message
        }
    }

    val shown = image
    Box(
        modifier = Modifier
            .widthIn(max = if (sticker) 140.dp else 280.dp)
            .fillMaxWidth()
            .clip(RoundedCornerShape(10.dp))
            .background(if (sticker) Color.Transparent else MaterialTheme.colorScheme.surfaceVariant)
            .clickable(enabled = shown != null) { full = true },
        contentAlignment = Alignment.Center,
    ) {
        when {
            shown != null -> Image(
                bitmap = shown,
                contentDescription = message.body ?: "Photo",
                contentScale = ContentScale.Fit,
                modifier = Modifier.fillMaxWidth().aspectRatio(shown.width.toFloat() / shown.height.coerceAtLeast(1)).heightIn(max = 360.dp),
            )
            failed != null -> Text("📷 $failed", style = MaterialTheme.typography.bodySmall, modifier = Modifier.padding(16.dp))
            else -> Box(Modifier.fillMaxWidth().aspectRatio(4f / 3f), contentAlignment = Alignment.Center) {
                CircularProgressIndicator(strokeWidth = 2.dp, modifier = Modifier.size(28.dp))
            }
        }
    }

    if (full && shown != null) {
        FullScreenImage(shown, url, onClose = { full = false })
    }
}

@Composable
private fun FullScreenImage(image: ImageBitmap, url: String, onClose: () -> Unit) {
    val uri = LocalUriHandler.current

    Dialog(onDismissRequest = onClose, properties = DialogProperties(usePlatformDefaultWidth = false)) {
        Box(Modifier.fillMaxSize().background(Color.Black).safeDrawingPadding()) {
            Image(image, contentDescription = "Photo", contentScale = ContentScale.Fit, modifier = Modifier.fillMaxSize().clickable(onClick = onClose))
            Row(Modifier.align(Alignment.TopEnd).padding(8.dp)) {
                IconButton(onClick = { uri.openSafely(url) }) {
                    Icon(AppIcons.Open, contentDescription = "Open or save", tint = Color.White)
                }
                IconButton(onClick = onClose) { Icon(AppIcons.Close, contentDescription = "Close", tint = Color.White) }
            }
        }
    }
}

@Composable
private fun FileCard(icon: androidx.compose.ui.graphics.vector.ImageVector, title: String, subtitle: String, onClick: () -> Unit) {
    Row(
        modifier = Modifier
            .widthIn(min = 200.dp, max = 280.dp)
            .clip(RoundedCornerShape(10.dp))
            .background(MaterialTheme.colorScheme.onSurface.copy(alpha = 0.06f))
            .clickable(onClick = onClick)
            .padding(10.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        Box(
            Modifier.size(40.dp).clip(CircleShape).background(MaterialTheme.colorScheme.primary),
            contentAlignment = Alignment.Center,
        ) { Icon(icon, contentDescription = null, tint = MaterialTheme.colorScheme.onPrimary, modifier = Modifier.size(22.dp)) }
        Spacer(Modifier.width(10.dp))
        Column(Modifier.weight(1f, fill = false)) {
            Text(title, fontWeight = FontWeight.SemiBold, maxLines = 1, overflow = TextOverflow.Ellipsis, style = MaterialTheme.typography.bodyMedium)
            Text(subtitle, style = MaterialTheme.typography.labelSmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
        }
    }
}

private fun fileKind(mime: String?, filename: String?): String? {
    val ext = filename?.substringAfterLast('.', "")?.takeIf { it.isNotEmpty() && it.length <= 5 }
    return ext?.uppercase() ?: mime?.substringAfter('/')?.uppercase()
}

// ------------------------------------------------------------------ upload

private val mimeByExtension = mapOf(
    "jpg" to "image/jpeg", "jpeg" to "image/jpeg", "png" to "image/png", "webp" to "image/webp", "gif" to "image/gif",
    "heic" to "image/heic", "heif" to "image/heif",
    "mp4" to "video/mp4", "3gp" to "video/3gpp", "mov" to "video/quicktime",
    "mp3" to "audio/mpeg", "m4a" to "audio/mp4", "aac" to "audio/aac", "ogg" to "audio/ogg", "opus" to "audio/ogg", "amr" to "audio/amr",
    "pdf" to "application/pdf", "txt" to "text/plain", "csv" to "text/csv",
    "doc" to "application/msword", "docx" to "application/vnd.openxmlformats-officedocument.wordprocessingml.document",
    "xls" to "application/vnd.ms-excel", "xlsx" to "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
    "ppt" to "application/vnd.ms-powerpoint", "pptx" to "application/vnd.openxmlformats-officedocument.presentationml.presentation",
)

private const val MAX_BYTES = 16 * 1024 * 1024

/**
 * Read a picked file for upload. Photos are converted to JPEG and resized
 * (WhatsApp takes JPEG/PNG up to 5 MB; iPhone photos are often HEIC).
 */
suspend fun prepareUpload(file: PlatformFile): Upload {
    val ext = file.extension.lowercase()
    val mime = mimeByExtension[ext] ?: "application/octet-stream"
    val isPhoto = mime.startsWith("image/") && ext != "webp" && ext != "gif"

    if (isPhoto) {
        val jpeg = FileKit.compressImage(file.readBytes(), ImageFormat.JPEG, quality = 85, maxWidth = 2048, maxHeight = 2048)
        return Upload(file.name.substringBeforeLast('.') + ".jpg", "image/jpeg", jpeg)
    }

    val bytes = file.readBytes()
    if (bytes.size > MAX_BYTES) throw ApiException("WhatsApp allows files up to 16 MB. This one is ${bytes.size / 1024 / 1024} MB.")
    if (mime.startsWith("video/") && mime != "video/mp4" && mime != "video/3gpp") {
        // WhatsApp only plays MP4/3GP; other videos still arrive as a file.
        return Upload(file.name, "application/octet-stream", bytes)
    }
    return Upload(file.name, mime, bytes)
}

/** The 📎 button: photo/video, camera or document. */
@Composable
fun AttachButton(enabled: Boolean, onPicked: (PlatformFile) -> Unit) {
    var menu by remember { mutableStateOf(false) }
    val gallery = rememberFilePickerLauncher(type = FileKitType.ImageAndVideo) { it?.let(onPicked) }
    val documents = rememberFilePickerLauncher(type = FileKitType.File()) { it?.let(onPicked) }
    val camera = rememberCamera { it?.let(onPicked) }

    Box {
        IconButton(onClick = { menu = true }, enabled = enabled) { Icon(AppIcons.Attach, contentDescription = "Attach a file") }
        DropdownMenu(expanded = menu, onDismissRequest = { menu = false }) {
            DropdownMenuItem(
                text = { Text("Photo or video") },
                leadingIcon = { Icon(AppIcons.Image, contentDescription = null) },
                onClick = { menu = false; gallery.launch() },
            )
            if (camera != null) {
                DropdownMenuItem(
                    text = { Text("Camera") },
                    leadingIcon = { Icon(AppIcons.Camera, contentDescription = null) },
                    onClick = { menu = false; camera() },
                )
            }
            DropdownMenuItem(
                text = { Text("Document") },
                leadingIcon = { Icon(AppIcons.Template, contentDescription = null) },
                onClick = { menu = false; documents.launch() },
            )
        }
    }
}

/** Preview a picked file, add a caption and send it. */
@Composable
fun SendFileDialog(file: PlatformFile, onDismiss: () -> Unit, onSend: suspend (Upload, String) -> Unit) {
    var upload by remember(file) { mutableStateOf<Upload?>(null) }
    var preview by remember(file) { mutableStateOf<ImageBitmap?>(null) }
    var caption by remember { mutableStateOf("") }
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    val scope = rememberCoroutineScope()

    LaunchedEffect(file) {
        try {
            val prepared = prepareUpload(file)
            upload = prepared
            if (prepared.mimeType.startsWith("image/")) preview = decode(prepared.bytes)
        } catch (e: ApiException) {
            error = e.message
        } catch (e: Exception) {
            error = "Can't read this file."
        }
    }

    val ready = upload
    AlertDialog(
        onDismissRequest = { if (!busy) onDismiss() },
        title = { Text("Send file") },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                val image = preview
                when {
                    image != null -> Image(
                        image, contentDescription = null, contentScale = ContentScale.Fit,
                        modifier = Modifier.fillMaxWidth().heightIn(max = 260.dp).clip(RoundedCornerShape(10.dp)),
                    )
                    ready != null -> FileCard(
                        icon = if (ready.mimeType.startsWith("video/") || ready.mimeType.startsWith("audio/")) AppIcons.Play else AppIcons.Template,
                        title = ready.name,
                        subtitle = "${(ready.bytes.size / 1024).coerceAtLeast(1)} KB",
                    ) {}
                    error == null -> CircularProgressIndicator(Modifier.size(28.dp))
                }
                if (ready != null && !ready.mimeType.startsWith("audio/")) {
                    OutlinedTextField(
                        value = caption,
                        onValueChange = { caption = it },
                        label = { Text("Caption (optional)") },
                        maxLines = 4,
                        modifier = Modifier.fillMaxWidth(),
                    )
                }
                if (error != null) Text(error!!, color = MaterialTheme.colorScheme.error, style = MaterialTheme.typography.bodySmall)
            }
        },
        confirmButton = {
            TextButton(
                enabled = ready != null && !busy,
                onClick = {
                    val toSend = ready ?: return@TextButton
                    busy = true
                    error = null
                    scope.launch {
                        try {
                            onSend(toSend, caption)
                        } catch (e: ApiException) {
                            error = e.message
                        } finally {
                            busy = false
                        }
                    }
                },
            ) {
                if (busy) CircularProgressIndicator(strokeWidth = 2.dp, modifier = Modifier.size(18.dp)) else Text("Send")
            }
        },
        dismissButton = { TextButton(onClick = onDismiss, enabled = !busy) { Text("Cancel") } },
    )
}
