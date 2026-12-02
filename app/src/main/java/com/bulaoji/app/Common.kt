package com.bulaoji.app

import android.Manifest
import android.annotation.SuppressLint
import android.app.Application
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.graphics.drawable.GradientDrawable
import android.location.Location
import android.location.LocationListener
import android.location.LocationManager
import android.media.AudioAttributes
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import androidx.activity.ComponentActivity
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.rememberLazyListState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.Send
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.core.app.NotificationCompat
import androidx.core.app.NotificationManagerCompat
import androidx.core.content.ContextCompat
import androidx.core.content.FileProvider
import coil.compose.AsyncImage
import coil.request.ImageRequest
import kotlinx.coroutines.delay
import kotlinx.coroutines.suspendCancellableCoroutine
import kotlinx.coroutines.withTimeoutOrNull
import org.json.JSONObject
import org.osmdroid.config.Configuration
import org.osmdroid.tileprovider.tilesource.TileSourceFactory
import org.osmdroid.util.GeoPoint
import org.osmdroid.views.MapView
import org.osmdroid.views.overlay.Marker
import java.io.File
import kotlin.coroutines.resume

// ---------------------------------------------------------------- application + activity
class App : Application() {
    override fun onCreate() {
        super.onCreate()
        Api.init(this)
        Notif.channels(this)
        Configuration.getInstance().apply {
            load(this@App, getSharedPreferences("osm", MODE_PRIVATE))
            userAgentValue = packageName
        }
    }
}

object Session {
    var loggedIn by mutableStateOf(false)
    var unread by mutableIntStateOf(0)
}

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        Session.loggedIn = Api.token != null
        Api.onLoggedOut = { runOnUiThread { Session.loggedIn = false } }
        setContent {
            BjTheme {
                Box(Modifier.fillMaxSize().background(C.Bg)) {
                    RoleRoot()
                    ToastHost()
                }
            }
        }
    }
}

/** Screen stack with a working Android back button. */
class Nav<T>(start: T) {
    val stack = mutableStateListOf(start)
    val top: T get() = stack.last()
    fun go(s: T) { stack.add(s) }
    fun back(): Boolean = if (stack.size > 1) { stack.removeAt(stack.lastIndex); true } else false
    fun reset(s: T) { stack.clear(); stack.add(s) }
    fun replace(s: T) { stack[stack.lastIndex] = s }
}

@Composable
fun <T> rememberNav(start: T): Nav<T> {
    val n = remember { Nav(start) }
    BackHandler(enabled = n.stack.size > 1) { n.back() }
    return n
}

// ---------------------------------------------------------------- notifications
object Notif {
    const val ORDERS = "orders2"
    const val GENERAL = "general2"
    fun channels(ctx: Context) {
        if (Build.VERSION.SDK_INT < 26) return
        val nm = ctx.getSystemService(NotificationManager::class.java)
        val attrs = AudioAttributes.Builder().setUsage(AudioAttributes.USAGE_NOTIFICATION).setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION).build()
        nm.createNotificationChannel(NotificationChannel(ORDERS, "Orders", NotificationManager.IMPORTANCE_HIGH).apply {
            description = "New requests, offers and order updates"
            setSound(Uri.parse("android.resource://${ctx.packageName}/${R.raw.cha_ching}"), attrs)
            enableVibration(true)
        })
        nm.createNotificationChannel(NotificationChannel(GENERAL, "Messages and updates", NotificationManager.IMPORTANCE_DEFAULT).apply {
            setSound(Uri.parse("android.resource://${ctx.packageName}/${R.raw.ding}"), attrs)
        })
    }

    @SuppressLint("MissingPermission")
    fun show(ctx: Context, id: Int, title: String, text: String, type: String = "") {
        if (Build.VERSION.SDK_INT >= 33 && ContextCompat.checkSelfPermission(ctx, Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) return
        val open = PendingIntent.getActivity(ctx, 0, Intent(ctx, MainActivity::class.java).addFlags(Intent.FLAG_ACTIVITY_SINGLE_TOP),
            PendingIntent.FLAG_IMMUTABLE or PendingIntent.FLAG_UPDATE_CURRENT)
        val orders = type in listOf("request", "offer", "booking", "order", "call", "payment")
        val n = NotificationCompat.Builder(ctx, if (orders) ORDERS else GENERAL)
            .setSmallIcon(R.drawable.ic_stat).setColor(0xFF1E1B4B.toInt())
            .setContentTitle(title).setContentText(text).setStyle(NotificationCompat.BigTextStyle().bigText(text))
            .setAutoCancel(true).setContentIntent(open)
            .setPriority(if (orders) NotificationCompat.PRIORITY_HIGH else NotificationCompat.PRIORITY_DEFAULT)
            .build()
        NotificationManagerCompat.from(ctx).notify(id, n)
    }
}

/** Polls the server for new notifications while the app is open (customer + partner). */
@Composable
fun PollEffect(onItem: (JSONObject) -> Unit = {}) {
    val ctx = LocalContext.current
    val perm = rememberLauncherForActivityResult(ActivityResultContracts.RequestPermission()) {}
    LaunchedEffect(Unit) {
        if (Build.VERSION.SDK_INT >= 33 && ContextCompat.checkSelfPermission(ctx, Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED) {
            perm.launch(Manifest.permission.POST_NOTIFICATIONS)
        }
        var since = 0L
        while (true) {
            try {
                val r = Api.get("api/poll.php", mapOf("since" to since))
                Session.unread = r.optInt("unread")
                for (it in r.optJSONArray("items").objects()) {
                    val id = it.optLong("id")
                    if (since > 0 && it.str("title").isNotBlank()) {
                        Notif.show(ctx, id.toInt(), it.str("title"), it.str("message"), it.str("type"))
                        onItem(it)
                    }
                    if (id > since) since = id
                }
            } catch (_: Exception) {
            }
            delay(8000)
        }
    }
}

// ---------------------------------------------------------------- location
fun hasLocation(ctx: Context) = ContextCompat.checkSelfPermission(ctx, Manifest.permission.ACCESS_FINE_LOCATION) == PackageManager.PERMISSION_GRANTED ||
    ContextCompat.checkSelfPermission(ctx, Manifest.permission.ACCESS_COARSE_LOCATION) == PackageManager.PERMISSION_GRANTED

@SuppressLint("MissingPermission")
suspend fun currentLocation(ctx: Context): Location? {
    if (!hasLocation(ctx)) return null
    val lm = ctx.getSystemService(Context.LOCATION_SERVICE) as LocationManager
    val providers = listOf(LocationManager.GPS_PROVIDER, LocationManager.NETWORK_PROVIDER).filter { runCatching { lm.isProviderEnabled(it) }.getOrDefault(false) }
    val last = providers.mapNotNull { runCatching { lm.getLastKnownLocation(it) }.getOrNull() }.maxByOrNull { it.time }
    if (last != null && System.currentTimeMillis() - last.time < 60_000) return last
    if (providers.isEmpty()) return last
    val fresh = withTimeoutOrNull(12_000) {
        suspendCancellableCoroutine<Location?> { cont ->
            val main = Handler(Looper.getMainLooper())
            val listener = object : LocationListener {
                override fun onLocationChanged(l: Location) { lm.removeUpdates(this); if (cont.isActive) cont.resume(l) }
                @Deprecated("old api") override fun onStatusChanged(p: String?, s: Int, e: Bundle?) {}
                override fun onProviderEnabled(p: String) {}
                override fun onProviderDisabled(p: String) {}
            }
            providers.forEach { runCatching { lm.requestLocationUpdates(it, 0L, 0f, listener, main.looper) } }
            cont.invokeOnCancellation { lm.removeUpdates(listener) }
        }
    }
    return fresh ?: last
}

/** Asks for location permission when needed, then runs the block. */
@Composable
fun rememberWithLocation(): ((Boolean) -> Unit) -> Unit {
    val ctx = LocalContext.current
    var pending by remember { mutableStateOf<((Boolean) -> Unit)?>(null) }
    val launcher = rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) { res ->
        pending?.invoke(res.values.any { it }); pending = null
    }
    return { cb ->
        if (hasLocation(ctx)) cb(true) else {
            pending = cb
            launcher.launch(arrayOf(Manifest.permission.ACCESS_FINE_LOCATION, Manifest.permission.ACCESS_COARSE_LOCATION))
        }
    }
}

// ---------------------------------------------------------------- map (OpenStreetMap)
data class Pin(val lat: Double, val lng: Double, val title: String, val color: Int)

@Composable
fun OsmMap(
    modifier: Modifier, lat: Double, lng: Double, zoom: Double = 15.5, pins: List<Pin> = emptyList(),
    pickMode: Boolean = false, onMoved: (Double, Double) -> Unit = { _, _ -> },
) {
    val ctx = LocalContext.current
    val map = remember {
        MapView(ctx).apply {
            setTileSource(TileSourceFactory.MAPNIK)
            setMultiTouchControls(true)
            zoomController.setVisibility(org.osmdroid.views.CustomZoomButtonsController.Visibility.NEVER)
            controller.setZoom(zoom)
            controller.setCenter(GeoPoint(lat, lng))
        }
    }
    DisposableEffect(Unit) { map.onResume(); onDispose { map.onPause(); map.onDetach() } }
    LaunchedEffect(lat, lng) { if (pickMode) map.controller.animateTo(GeoPoint(lat, lng)) }
    LaunchedEffect(pins) {
        map.overlays.removeAll { it is Marker }
        pins.forEach { p ->
            map.overlays.add(Marker(map).apply {
                position = GeoPoint(p.lat, p.lng); title = p.title
                icon = GradientDrawable().apply { shape = GradientDrawable.OVAL; setColor(p.color); setStroke(6, android.graphics.Color.WHITE); setSize(46, 46) }
                setAnchor(Marker.ANCHOR_CENTER, Marker.ANCHOR_CENTER)
            })
        }
        if (!pickMode && pins.isNotEmpty()) {
            if (pins.size == 1) map.controller.setCenter(GeoPoint(pins[0].lat, pins[0].lng))
            else {
                val box = org.osmdroid.util.BoundingBox.fromGeoPoints(pins.map { GeoPoint(it.lat, it.lng) })
                map.post { runCatching { map.zoomToBoundingBox(box.increaseByScale(1.6f), false) } }
            }
        }
        map.invalidate()
    }
    if (pickMode) {
        DisposableEffect(Unit) {
            val l = object : org.osmdroid.events.MapListener {
                override fun onScroll(e: org.osmdroid.events.ScrollEvent?): Boolean { val c = map.mapCenter; onMoved(c.latitude, c.longitude); return false }
                override fun onZoom(e: org.osmdroid.events.ZoomEvent?): Boolean = false
            }
            map.addMapListener(org.osmdroid.events.DelayedMapListener(l, 250))
            onDispose { map.removeMapListener(l) }
        }
    }
    Box(modifier) {
        AndroidView({ map }, Modifier.fillMaxSize())
        if (pickMode) {
            Icon(Icons.Filled.LocationOn, null, tint = C.Red, modifier = Modifier.size(44.dp).align(Alignment.Center).offset(y = (-20).dp))
        }
        Text("© OpenStreetMap", fontSize = 9.sp, color = C.Muted, modifier = Modifier.align(Alignment.BottomEnd).background(Color.White.copy(alpha = .7f)).padding(horizontal = 4.dp))
    }
}

fun openMaps(ctx: Context, lat: Double, lng: Double, label: String = "") {
    val i = Intent(Intent.ACTION_VIEW, Uri.parse("google.navigation:q=$lat,$lng"))
    val fallback = Intent(Intent.ACTION_VIEW, Uri.parse("geo:$lat,$lng?q=$lat,$lng(${Uri.encode(label)})"))
    runCatching { ctx.startActivity(i) }.onFailure { runCatching { ctx.startActivity(fallback) } }
}

fun openUrl(ctx: Context, url: String) { runCatching { ctx.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(url))) } }
fun dial(ctx: Context, phone: String) { runCatching { ctx.startActivity(Intent(Intent.ACTION_DIAL, Uri.parse("tel:$phone"))) } }

// ---------------------------------------------------------------- images and photos
@Composable
fun NetImage(url: String, modifier: Modifier, auth: Boolean = false) {
    val ctx = LocalContext.current
    AsyncImage(
        model = ImageRequest.Builder(ctx).data(url).crossfade(true).apply { if (auth) addHeader("X-BJ-Token", Api.authHeader) }.build(),
        contentDescription = null, contentScale = ContentScale.Crop, modifier = modifier.background(Color(0xFFF1F5F9)),
    )
}

/** Pick a photo from the gallery or take one with the camera. */
@Composable
fun rememberPhotoPicker(onPicked: (Uri) -> Unit): Pair<() -> Unit, () -> Unit> {
    val ctx = LocalContext.current
    var camUri by remember { mutableStateOf<Uri?>(null) }
    val gallery = rememberLauncherForActivityResult(ActivityResultContracts.GetContent()) { if (it != null) onPicked(it) }
    val camera = rememberLauncherForActivityResult(ActivityResultContracts.TakePicture()) { ok -> if (ok) camUri?.let(onPicked) }
    val pickGallery = { gallery.launch("image/*") }
    val takePhoto = {
        val dir = File(ctx.cacheDir, "camera").apply { mkdirs() }
        val f = File(dir, "p${System.currentTimeMillis()}.jpg")
        val u = FileProvider.getUriForFile(ctx, ctx.packageName + ".files", f)
        camUri = u
        runCatching { camera.launch(u) }.onFailure { gallery.launch("image/*") }
        Unit
    }
    return pickGallery to takePhoto
}

// ---------------------------------------------------------------- shared screens
@Composable
fun ChatScreen(bookingId: Int, title: String, onBack: () -> Unit) {
    val msgs = remember { mutableStateListOf<JSONObject>() }
    var locked by remember { mutableStateOf(false) }
    var text by remember { mutableStateOf("") }
    var err by remember { mutableStateOf<String?>(null) }
    val run = rememberRunner()
    val list = rememberLazyListState()
    LaunchedEffect(bookingId) {
        while (true) {
            try {
                val after = msgs.lastOrNull()?.optInt("id") ?: 0
                val r = Api.get("api/chat.php", mapOf("booking_id" to bookingId, "after" to after))
                val new = r.optJSONArray("messages").objects().filter { m -> msgs.none { it.optInt("id") == m.optInt("id") } }
                if (new.isNotEmpty()) { msgs.addAll(new); list.animateScrollToItem(msgs.size - 1) }
                locked = r.optBoolean("locked"); err = null
            } catch (e: ApiError) {
                if (e.code == 410) locked = true else err = e.message
            }
            delay(3000)
        }
    }
    Column(Modifier.fillMaxSize().background(C.Bg)) {
        TopBar(title, "Order #$bookingId · numbers are hidden for safety", onBack = onBack)
        LazyColumn(Modifier.weight(1f).fillMaxWidth(), state = list, contentPadding = PaddingValues(14.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            if (msgs.isEmpty()) item { EmptyBox(Icons.Filled.Forum, "No messages yet", "Say salam 👋") }
            items(msgs, key = { it.optInt("id") }) { m ->
                val mine = m.optBoolean("mine")
                Row(Modifier.fillMaxWidth(), horizontalArrangement = if (mine) Arrangement.End else Arrangement.Start) {
                    Column(
                        Modifier.widthIn(max = 290.dp).clip(RoundedCornerShape(18.dp, 18.dp, if (mine) 4.dp else 18.dp, if (mine) 18.dp else 4.dp))
                            .background(if (mine) C.Ink else Color.White).padding(horizontal = 14.dp, vertical = 9.dp),
                    ) {
                        Text(m.str("text"), color = if (mine) Color.White else C.Ink, fontSize = 15.sp)
                        Text(m.str("time"), color = if (mine) Color(0xFFC7D2FE) else C.Soft, fontSize = 11.sp, modifier = Modifier.align(Alignment.End))
                    }
                }
            }
        }
        if (err != null) Text(err!!, color = C.Red, fontSize = 12.sp, modifier = Modifier.padding(horizontal = 16.dp))
        Surface(color = Color.White, shadowElevation = 6.dp) {
            if (locked) Text("This order is closed. The chat is closed too.", color = C.Muted, modifier = Modifier.fillMaxWidth().navigationBarsPadding().imePadding().padding(18.dp))
            else Row(Modifier.fillMaxWidth().navigationBarsPadding().imePadding().padding(10.dp), verticalAlignment = Alignment.CenterVertically) {
                OutlinedTextField(text, { text = it }, Modifier.weight(1f), placeholder = { Text("Write a message") }, shape = RoundedCornerShape(24.dp), maxLines = 4,
                    colors = OutlinedTextFieldDefaults.colors(focusedBorderColor = C.Ink, unfocusedBorderColor = C.Line))
                Spacer(Modifier.width(8.dp))
                FilledIconButton(onClick = {
                    val t = text.trim(); if (t.isEmpty()) return@FilledIconButton
                    run.run { Api.post("api/chat.php", mapOf("booking_id" to bookingId, "message" to t)); text = "" }
                }, enabled = !run.busy, colors = IconButtonDefaults.filledIconButtonColors(containerColor = C.Brand, contentColor = C.Ink), modifier = Modifier.size(50.dp)) {
                    Icon(Icons.AutoMirrored.Filled.Send, "Send")
                }
            }
        }
    }
}

@Composable
fun NotificationsScreen(onBack: () -> Unit) {
    val l = rememberLoader { Api.get("api/app.php", mapOf("action" to "notifications")).optJSONArray("items").objects() }
    LaunchedEffect(l.data) { if (l.data != null) Session.unread = 0 }
    Column(Modifier.fillMaxSize()) {
        TopBar("Notifications", onBack = onBack)
        LoadView(l) { items ->
            LazyColumn(contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                if (items.isEmpty()) item { EmptyBox(Icons.Filled.NotificationsNone, "No notifications yet") }
                items(items) { n ->
                    BjCard(pad = 12) {
                        ListRow(n.str("title"), n.str("message") + " · " + n.str("ago"), Icons.Filled.Notifications,
                            if (n.optBoolean("read")) Tone(C.Soft, Color(0xFFF1F5F9)) else Tone(C.Indigo, Color(0xFFEEF2FF)))
                    }
                }
            }
        }
    }
}

@Composable
fun WalletScreen(onBack: () -> Unit) {
    val l = rememberLoader { Api.get("api/app.php", mapOf("action" to "wallet")) }
    Column(Modifier.fillMaxSize()) {
        TopBar("Wallet", onBack = onBack)
        LoadView(l) { w ->
            LazyColumn(contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                item {
                    Box(Modifier.fillMaxWidth().clip(RoundedCornerShape(24.dp)).background(androidx.compose.ui.graphics.Brush.linearGradient(listOf(C.Ink, C.Indigo))).padding(22.dp)) {
                        Column {
                            Text("Balance", color = Color(0xFFC7D2FE), fontWeight = FontWeight.Bold)
                            Text(money(w.optDouble("balance")), color = Color.White, fontSize = 34.sp, fontWeight = FontWeight.ExtraBold)
                        }
                    }
                }
                item { SectionTitle("History") }
                val items = w.optJSONArray("items").objects()
                if (items.isEmpty()) item { EmptyBox(Icons.Filled.AccountBalanceWallet, "No wallet history yet") }
                items(items) { t ->
                    val a = t.optDouble("amount")
                    BjCard(pad = 12) {
                        ListRow(t.str("label"), listOfNotNull(t.strOrNull("note"), t.str("ago")).joinToString(" · "),
                            if (a >= 0) Icons.Filled.SouthWest else Icons.Filled.NorthEast, if (a >= 0) Tone(C.Green, C.GreenBg) else Tone(C.Red, C.RedBg),
                            trailing = { Text((if (a >= 0) "+" else "") + money(a), fontWeight = FontWeight.ExtraBold, color = if (a >= 0) C.Green else C.Red) })
                    }
                }
            }
        }
    }
}

@Composable
fun OrdersList(onOpen: (Int, String) -> Unit, forTech: Boolean = false) {
    val l = rememberLoader { Api.get("api/app.php", mapOf("action" to "orders")).optJSONArray("orders").objects() }
    LoadView(l) { orders ->
        LazyColumn(contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
            if (orders.isEmpty()) item { EmptyBox(Icons.Filled.ReceiptLong, "No orders yet", if (forTech) "Go online to get requests." else "Book your first service from Home.") }
            items(orders) { o ->
                BjCard(onClick = { onOpen(o.optInt("id"), o.str("status")) }, pad = 14) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        IconBubble(faIcon(o.str("icon")))
                        Spacer(Modifier.width(12.dp))
                        Column(Modifier.weight(1f)) {
                            Text(o.str("service").ifBlank { "Service" }, fontWeight = FontWeight.ExtraBold, color = C.Ink)
                            Text("#${o.optInt("id")} · ${o.str("ago")}" + (if (forTech) " · ${o.str("customer")}" else o.strOrNull("tech")?.let { " · $it" } ?: ""), color = C.Muted, fontSize = 13.sp)
                        }
                        Column(horizontalAlignment = Alignment.End) {
                            Text(money(o.optDouble("price")), fontWeight = FontWeight.ExtraBold, color = C.Ink)
                            Spacer(Modifier.height(4.dp))
                            StatusChip(o.str("status"), o.str("status_label"))
                        }
                    }
                }
            }
        }
    }
}

/** Login + sign-up entry for the customer and partner apps. */
@Composable
fun AuthHero(title: String, sub: String) {
    Column(
        Modifier.fillMaxWidth().background(androidx.compose.ui.graphics.Brush.linearGradient(listOf(C.Ink, C.Ink2, C.Indigo)))
            .statusBarsPadding().padding(horizontal = 24.dp).padding(top = 28.dp, bottom = 48.dp),
    ) {
        Box(Modifier.size(56.dp).clip(RoundedCornerShape(18.dp)).background(C.Brand), contentAlignment = Alignment.Center) {
            Icon(Icons.Filled.Bolt, null, tint = C.Ink, modifier = Modifier.size(34.dp))
        }
        Spacer(Modifier.height(18.dp))
        Text(title, color = Color.White, fontSize = 28.sp, fontWeight = FontWeight.ExtraBold)
        Text(sub, color = Color(0xFFC7D2FE), fontSize = 15.sp, modifier = Modifier.padding(top = 4.dp))
    }
}

@Composable
fun StatusCard(s: JSONObject) {
    val status = s.str("status")
    val (icon, tone) = when (status) {
        "searching" -> Icons.Filled.TravelExplore to Tone(C.Amber, C.AmberBg)
        "booked" -> Icons.Filled.EventAvailable to Tone(C.Blue, C.BlueBg)
        "accepted" -> Icons.Filled.DirectionsRun to Tone(C.Blue, C.BlueBg)
        "arrived" -> Icons.Filled.WhereToVote to Tone(C.Green, C.GreenBg)
        "in_progress" -> Icons.Filled.Handyman to Tone(C.Indigo, Color(0xFFEEF2FF))
        "completed" -> Icons.Filled.CheckCircle to Tone(C.Green, C.GreenBg)
        else -> Icons.Filled.Cancel to Tone(C.Red, C.RedBg)
    }
    val steps = listOf("accepted" to "Coming", "arrived" to "Arrived", "in_progress" to "Working", "completed" to "Done")
    val idx = steps.indexOfFirst { it.first == status }
    BjCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            IconBubble(icon, tone, 48)
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(s.str("status_label"), fontWeight = FontWeight.ExtraBold, fontSize = 18.sp, color = C.Ink)
                s.strOrNull("scheduled_label")?.let { Text("Scheduled: $it", color = C.Muted, fontSize = 13.sp) }
                if (s.optBoolean("emergency")) Text("Emergency order", color = C.Red, fontWeight = FontWeight.Bold, fontSize = 13.sp)
            }
        }
        if (idx >= 0) {
            Spacer(Modifier.height(14.dp))
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                steps.forEachIndexed { i, (_, l) ->
                    Column(Modifier.weight(1f)) {
                        Box(Modifier.fillMaxWidth().height(6.dp).clip(RoundedCornerShape(3.dp)).background(if (i <= idx) C.Green else C.Line))
                        Text(l, fontSize = 11.sp, fontWeight = FontWeight.Bold, color = if (i <= idx) C.Ink else C.Soft, modifier = Modifier.padding(top = 4.dp))
                    }
                }
            }
        }
    }
}

