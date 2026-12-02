package com.bulaoji.app

import android.app.DatePickerDialog
import android.app.TimePickerDialog
import android.net.Uri
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.grid.GridCells
import androidx.compose.foundation.lazy.grid.GridItemSpan
import androidx.compose.foundation.lazy.grid.LazyVerticalGrid
import androidx.compose.foundation.lazy.grid.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.Chat
import androidx.compose.material.icons.automirrored.filled.Logout
import androidx.compose.material.icons.filled.*
import androidx.compose.material.icons.outlined.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import kotlinx.coroutines.delay
import org.json.JSONObject
import java.util.Calendar

sealed interface CS {
    data object Login : CS
    data object Signup : CS
    data class Main(val tab: String = "home") : CS
    data class Request(val catId: Int, val catName: String) : CS
    data class Ride(val id: Int) : CS
    data class Chat(val id: Int, val name: String) : CS
    data object Notifications : CS
    data object Wallet : CS
    data object EditProfile : CS
}

@Composable
fun RoleRoot() {
    val nav = rememberNav<CS>(if (Session.loggedIn) CS.Main() else CS.Login)
    LaunchedEffect(Session.loggedIn) { if (!Session.loggedIn && nav.top != CS.Signup) nav.reset(CS.Login) }
    if (Session.loggedIn) PollEffect()
    val done: (JSONObject) -> Unit = { r ->
        Api.token = r.str("token"); Api.userName = r.optJSONObject("user")?.str("name").orEmpty()
        Session.loggedIn = true; nav.reset(CS.Main())
        r.optJSONObject("user")?.optInt("open_order")?.takeIf { it > 0 }?.let { nav.go(CS.Ride(it)) }
    }
    when (val s = nav.top) {
        CS.Login -> LoginScreen("customer", "BulaoJi", "Mechanic, electrician, plumber and more. At your door.", "New here? It takes 30 seconds.", { nav.go(CS.Signup) }, done)
        CS.Signup -> SignupScreen(onBack = { nav.back() }, onDone = done)
        is CS.Main -> CustomerMain(s.tab, nav)
        is CS.Request -> RequestScreen(s.catId, s.catName, onBack = { nav.back() }, onCreated = { nav.replace(CS.Ride(it)) })
        is CS.Ride -> RideScreen(s.id, nav)
        is CS.Chat -> ChatScreen(s.id, s.name, onBack = { nav.back() })
        CS.Notifications -> NotificationsScreen { nav.back() }
        CS.Wallet -> WalletScreen { nav.back() }
        CS.EditProfile -> EditProfileScreen { nav.back() }
    }
}

// ---------------------------------------------------------------- sign up
@Composable
fun SignupScreen(onBack: () -> Unit, onDone: (JSONObject) -> Unit) {
    val cfg = rememberLoader { Cfg.load() }
    var name by remember { mutableStateOf("") }
    var phone by remember { mutableStateOf("") }
    var email by remember { mutableStateOf("") }
    var pw by remember { mutableStateOf("") }
    var ref by remember { mutableStateOf("") }
    var otp by remember { mutableStateOf("") }
    var otpMsg by remember { mutableStateOf<String?>(null) }
    val run = rememberRunner()
    val sendRun = rememberRunner()
    val needOtp = cfg.data?.optBoolean("otp_signup_required") == true
    Column(Modifier.fillMaxSize().background(Color.White)) {
        TopBar("Create account", "Only 30 seconds", onBack = onBack)
        Column(Modifier.verticalScroll(rememberScrollState()).padding(20.dp).navigationBarsPadding().imePadding(), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            Field(name, { name = it }, "Full name", icon = Icons.Filled.Person, placeholder = "Ali Raza")
            Field(phone, { phone = it.filter { c -> c.isDigit() }.take(11) }, "Mobile number", icon = Icons.Filled.PhoneAndroid, keyboard = KeyboardType.Phone, placeholder = "03XXXXXXXXX")
            if (needOtp) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Field(otp, { otp = it.filter(Char::isDigit).take(6) }, "Phone code", Modifier.weight(1f), icon = Icons.Filled.Pin, keyboard = KeyboardType.NumberPassword)
                    Spacer(Modifier.width(8.dp))
                    SoftButton("Send code", busy = sendRun.busy) {
                        sendRun.run {
                            val r = Api.post("api/app.php?action=otp_send", mapOf("as" to "customer", "phone" to phone, "purpose" to "signup"))
                            otpMsg = r.str("message") + (r.strOrNull("test_code")?.let { " Code: $it" } ?: "")
                        }
                    }
                }
                otpMsg?.let { Text(it, color = C.Green, fontSize = 13.sp, fontWeight = FontWeight.Bold) }
            }
            Field(email, { email = it.trim() }, "Email (optional)", icon = Icons.Filled.Email, keyboard = KeyboardType.Email)
            Field(pw, { pw = it }, "Password (at least 8 characters)", icon = Icons.Filled.Lock, password = true)
            Field(ref, { ref = it.uppercase().take(20) }, "Referral code (optional)", icon = Icons.Filled.CardGiftcard)
            Spacer(Modifier.height(6.dp))
            PrimaryButton("Create account", busy = run.busy, icon = Icons.Filled.CheckCircle) {
                run.run {
                    onDone(Api.post("api/app.php?action=register", mapOf("name" to name, "phone" to phone, "email" to email, "password" to pw, "ref" to ref, "otp" to otp, "device" to Api.device)))
                }
            }
            val ctx = LocalContext.current
            Text("By signing up you agree to the privacy policy.", color = C.Soft, fontSize = 12.sp, textAlign = TextAlign.Center,
                modifier = Modifier.fillMaxWidth().clickable { cfg.data?.str("privacy_url")?.let { openUrl(ctx, it) } })
        }
    }
}

// ---------------------------------------------------------------- main tabs
@Composable
fun CustomerMain(tab: String, nav: Nav<CS>) {
    var cur by remember { mutableStateOf(tab) }
    Scaffold(
        containerColor = C.Bg,
        bottomBar = {
            BottomTabs(listOf(Tab("home", "Home", Icons.Filled.Home), Tab("orders", "Orders", Icons.Filled.ReceiptLong), Tab("profile", "Profile", Icons.Filled.Person, Session.unread)), cur) { cur = it }
        },
    ) { pad ->
        Box(Modifier.padding(bottom = pad.calculateBottomPadding()).fillMaxSize()) {
            when (cur) {
                "home" -> HomeTab(nav)
                "orders" -> Column {
                    TopBar("My orders")
                    OrdersList(onOpen = { id, _ -> nav.go(CS.Ride(id)) })
                }
                else -> ProfileTab(nav)
            }
        }
    }
}

@Composable
fun HomeTab(nav: Nav<CS>) {
    val cfg = rememberLoader { Cfg.load() }
    val me = rememberLoader(poll = 15000) { Api.get("api/app.php", mapOf("action" to "me")).getJSONObject("user") }
    val hour = Calendar.getInstance().get(Calendar.HOUR_OF_DAY)
    val greet = if (hour < 12) "Good morning" else if (hour < 17) "Good afternoon" else "Good evening"
    LazyVerticalGrid(GridCells.Fixed(2), Modifier.fillMaxSize(), contentPadding = PaddingValues(bottom = 24.dp), horizontalArrangement = Arrangement.spacedBy(12.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
        item(span = { GridItemSpan(2) }) {
            Column {
                HeroHeader("$greet, ${(me.data?.str("name") ?: Api.userName).substringBefore(' ').ifBlank { "there" }} 👋", "Assalam o Alaikum") {
                    Spacer(Modifier.height(14.dp))
                    Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(16.dp)).background(Color.White.copy(alpha = .12f)).padding(14.dp), verticalAlignment = Alignment.CenterVertically) {
                        Icon(Icons.Filled.VerifiedUser, null, tint = C.Brand)
                        Spacer(Modifier.width(10.dp))
                        Text("Verified technicians · You choose the price · Live tracking", color = Color.White, fontSize = 13.sp, fontWeight = FontWeight.SemiBold)
                    }
                }
                val open = me.data?.optInt("open_order") ?: 0
                if (open > 0) {
                    Box(Modifier.padding(16.dp)) {
                        BjCard(onClick = { nav.go(CS.Ride(open)) }) {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                IconBubble(Icons.Filled.Route, Tone(C.Green, C.GreenBg))
                                Spacer(Modifier.width(12.dp))
                                Column(Modifier.weight(1f)) {
                                    Text("Your order #$open is running", fontWeight = FontWeight.ExtraBold, color = C.Ink)
                                    Text("Tap to see offers and live location", color = C.Muted, fontSize = 13.sp)
                                }
                                Icon(Icons.Filled.ChevronRight, null, tint = C.Soft)
                            }
                        }
                    }
                }
                Text("What do you need?", fontWeight = FontWeight.ExtraBold, fontSize = 18.sp, color = C.Ink, modifier = Modifier.padding(start = 16.dp, top = if (open > 0) 0.dp else 18.dp))
            }
        }
        val cats = cfg.data?.optJSONArray("categories").objects()
        if (cfg.data == null) item(span = { GridItemSpan(2) }) { if (cfg.error != null) ErrorBox(cfg.error!!) { cfg.load() } else LoadingBox() }
        items(cats) { c ->
            val idx = cats.indexOf(c)
            Box(Modifier.padding(start = if (idx % 2 == 0) 16.dp else 0.dp, end = if (idx % 2 == 1) 16.dp else 0.dp)) {
                BjCard(onClick = { nav.go(CS.Request(c.optInt("id"), c.str("name"))) }, pad = 14) {
                    IconBubble(faIcon(c.str("icon")), Tone(C.Ink, C.Brand.copy(alpha = .35f)), 48)
                    Spacer(Modifier.height(12.dp))
                    Text(c.str("name"), fontWeight = FontWeight.ExtraBold, color = C.Ink, fontSize = 15.sp, maxLines = 2, minLines = 2)
                    Text("From ${money(c.optDouble("min_fare").takeIf { it > 0 } ?: c.optDouble("base_fare"))}", color = C.Muted, fontSize = 12.sp)
                }
            }
        }
    }
}

@Composable
fun ProfileTab(nav: Nav<CS>) {
    val me = rememberLoader { Api.get("api/app.php", mapOf("action" to "me")).getJSONObject("user") }
    val ctx = LocalContext.current
    val run = rememberRunner()
    var askDelete by remember { mutableStateOf(false) }
    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState())) {
        HeroHeader(me.data?.str("name") ?: Api.userName, me.data?.str("phone") ?: "") {
            Spacer(Modifier.height(14.dp))
            Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                Chip("Wallet ${money(me.data?.optDouble("wallet") ?: 0.0)}", Tone(C.Ink, C.Brand), Icons.Filled.AccountBalanceWallet)
                me.data?.optInt("loyalty_points")?.takeIf { it > 0 }?.let { Chip("$it points", Tone(Color.White, Color.White.copy(alpha = .15f)), Icons.Filled.Stars) }
            }
        }
        Column(Modifier.padding(16.dp)) {
            BjCard(pad = 8) {
                ListRow("Notifications", if (Session.unread > 0) "${Session.unread} new" else "All caught up", Icons.Filled.Notifications) { nav.go(CS.Notifications) }
                ListRow("Wallet", "Balance and history", Icons.Filled.AccountBalanceWallet, Tone(C.Green, C.GreenBg)) { nav.go(CS.Wallet) }
                ListRow("Edit profile", "Name, email, emergency contact", Icons.Filled.ManageAccounts) { nav.go(CS.EditProfile) }
            }
            Spacer(Modifier.height(12.dp))
            me.data?.strOrNull("referral_code")?.let { code ->
                BjCard {
                    Text("Invite friends", fontWeight = FontWeight.ExtraBold, color = C.Ink)
                    Text("Share your code. You both get a reward on their first order.", color = C.Muted, fontSize = 13.sp)
                    Spacer(Modifier.height(10.dp))
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Text(code, fontWeight = FontWeight.ExtraBold, fontSize = 22.sp, color = C.Indigo, modifier = Modifier.weight(1f))
                        SoftButton("Share", icon = Icons.Filled.Share) {
                            val i = android.content.Intent(android.content.Intent.ACTION_SEND).setType("text/plain")
                                .putExtra(android.content.Intent.EXTRA_TEXT, "Get any technician at your door with BulaoJi. Use my code $code when you sign up.")
                            ctx.startActivity(android.content.Intent.createChooser(i, "Share"))
                        }
                    }
                }
                Spacer(Modifier.height(12.dp))
            }
            BjCard(pad = 8) {
                val cfg = Cfg.data
                ListRow("Help and support", cfg?.str("support_phone"), Icons.Filled.SupportAgent, Tone(C.Blue, C.BlueBg)) { cfg?.str("support_phone")?.takeIf { it.isNotBlank() }?.let { dial(ctx, it) } }
                ListRow("Privacy policy", null, Icons.Filled.Policy, Tone(C.Muted, Color(0xFFF1F5F9))) { cfg?.str("privacy_url")?.let { openUrl(ctx, it) } }
                ListRow("Log out", null, Icons.AutoMirrored.Filled.Logout, Tone(C.Red, C.RedBg)) {
                    run.run { runCatching { Api.post("api/app.php?action=logout") }; Api.token = null; Session.loggedIn = false }
                }
                ListRow("Delete my account", "Removes your data for ever", Icons.Filled.DeleteForever, Tone(C.Red, C.RedBg)) { askDelete = true }
            }
            Text("BulaoJi ${BuildConfig.VERSION_NAME}", color = C.Soft, fontSize = 12.sp, modifier = Modifier.fillMaxWidth().padding(16.dp), textAlign = TextAlign.Center)
        }
    }
    if (askDelete) AskDialog("Delete account?", "Your password", "Delete for ever", required = true, onDismiss = { askDelete = false }) { pw ->
        askDelete = false
        run.run("Account deleted.") { Api.post("api/app.php?action=delete_account", mapOf("password" to pw)); Api.token = null; Session.loggedIn = false }
    }
}

@Composable
fun EditProfileScreen(onBack: () -> Unit) {
    val me = rememberLoader { Api.get("api/app.php", mapOf("action" to "me")).getJSONObject("user") }
    Column(Modifier.fillMaxSize().background(Color.White)) {
        TopBar("Edit profile", onBack = onBack)
        LoadView(me) { u ->
            var name by remember { mutableStateOf(u.str("name")) }
            var email by remember { mutableStateOf(u.str("email")) }
            var em by remember { mutableStateOf(u.str("emergency_contact")) }
            val run = rememberRunner()
            Column(Modifier.padding(20.dp).imePadding(), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                Field(name, { name = it }, "Full name", icon = Icons.Filled.Person)
                Field(email, { email = it.trim() }, "Email", icon = Icons.Filled.Email, keyboard = KeyboardType.Email)
                Field(em, { em = it.filter(Char::isDigit).take(11) }, "Emergency contact (for SOS)", icon = Icons.Filled.ContactPhone, keyboard = KeyboardType.Phone)
                PrimaryButton("Save", busy = run.busy) {
                    run.run("Saved.") { Api.post("api/app.php?action=profile", mapOf("name" to name, "email" to email, "emergency_contact" to em)); Api.userName = name; onBack() }
                }
            }
        }
    }
}

// ---------------------------------------------------------------- book a service
@Composable
fun RequestScreen(catId: Int, catName: String, onBack: () -> Unit, onCreated: (Int) -> Unit) {
    val ctx = LocalContext.current
    val withLoc = rememberWithLocation()
    var lat by remember { mutableDoubleStateOf(24.8607) }
    var lng by remember { mutableDoubleStateOf(67.0011) }
    var located by remember { mutableStateOf(false) }
    var center by remember { mutableStateOf(24.8607 to 67.0011) }
    var address by remember { mutableStateOf("") }
    var problem by remember { mutableStateOf("") }
    var price by remember { mutableIntStateOf(0) }
    var est by remember { mutableStateOf<JSONObject?>(null) }
    var estErr by remember { mutableStateOf<String?>(null) }
    var later by remember { mutableStateOf(false) }
    var when_ by remember { mutableStateOf<Calendar?>(null) }
    var promo by remember { mutableStateOf("") }
    var photo by remember { mutableStateOf<Uri?>(null) }
    val run = rememberRunner()
    val (pickGallery, takePhoto) = rememberPhotoPicker { photo = it }
    val locate = {
        withLoc { ok ->
            if (ok) run.run {
                val l = currentLocation(ctx)
                if (l != null) { lat = l.latitude; lng = l.longitude; center = lat to lng; located = true } else Toast.show("Turn on location (GPS) and try again.", false)
            } else Toast.show("Allow location so the technician can find you. You can also move the map.", false)
        }
    }
    LaunchedEffect(Unit) { locate() }
    LaunchedEffect(lat, lng) {
        delay(400)
        try {
            val r = Api.get("api/app.php", mapOf("action" to "estimate", "category_id" to catId, "lat" to lat, "lng" to lng))
            val old = est
            est = r; estErr = null
            if (old == null || price < r.optInt("min_allowed") || price == old.optInt("suggested")) price = r.optInt("suggested")
        } catch (e: Exception) { estErr = e.message }
    }
    Column(Modifier.fillMaxSize().background(C.Bg)) {
        TopBar(catName, "Book a technician", onBack = onBack)
        Column(Modifier.weight(1f).verticalScroll(rememberScrollState())) {
            Box {
                OsmMap(Modifier.fillMaxWidth().height(250.dp), center.first, center.second, pickMode = true, onMoved = { a, b -> lat = a; lng = b })
                SmallFloatingActionButton(onClick = { locate() }, containerColor = Color.White, contentColor = C.Ink, modifier = Modifier.align(Alignment.BottomEnd).padding(12.dp)) {
                    Icon(Icons.Filled.MyLocation, "My location")
                }
                Surface(shape = RoundedCornerShape(50), color = Color.White, shadowElevation = 4.dp, modifier = Modifier.align(Alignment.TopCenter).padding(10.dp)) {
                    Text(if (located) "Move the map to your exact spot" else "Move the map to your location", fontSize = 12.sp, fontWeight = FontWeight.Bold, color = C.Ink, modifier = Modifier.padding(horizontal = 12.dp, vertical = 6.dp))
                }
            }
            Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                Field(address, { address = it }, "Address / landmark (optional)", icon = Icons.Filled.Place, placeholder = "House 12, Street 4, near masjid")
                Field(problem, { problem = it }, "What is the problem?", icon = Icons.Filled.Edit, lines = 3, placeholder = "e.g. Front tyre is flat")
                Row(horizontalArrangement = Arrangement.spacedBy(10.dp), verticalAlignment = Alignment.CenterVertically) {
                    if (photo != null) {
                        NetImage(photo.toString(), Modifier.size(56.dp).clip(RoundedCornerShape(12.dp)))
                        Text("Photo added", color = C.Green, fontWeight = FontWeight.Bold, modifier = Modifier.weight(1f))
                        TextButton(onClick = { photo = null }) { Text("Remove", color = C.Red) }
                    } else {
                        SoftButton("Take photo", icon = Icons.Filled.PhotoCamera, onClick = takePhoto)
                        SoftButton("Gallery", icon = Icons.Filled.Image, onClick = pickGallery)
                    }
                }
                BjCard {
                    Text("Your price", fontWeight = FontWeight.ExtraBold, color = C.Ink)
                    val e = est
                    if (e == null) {
                        if (estErr != null) Text(estErr!!, color = C.Red, fontSize = 13.sp) else LinearProgressIndicator(Modifier.fillMaxWidth().padding(vertical = 12.dp), color = C.Ink)
                    } else {
                        Row(verticalAlignment = Alignment.CenterVertically, modifier = Modifier.padding(vertical = 8.dp)) {
                            FilledIconButton(onClick = { price = (price - 50).coerceAtLeast(e.optInt("min_allowed")) }, colors = IconButtonDefaults.filledIconButtonColors(containerColor = Color(0xFFF1F5F9), contentColor = C.Ink)) { Icon(Icons.Filled.Remove, "Less") }
                            Text(money(price.toDouble()), fontSize = 30.sp, fontWeight = FontWeight.ExtraBold, color = C.Ink, textAlign = TextAlign.Center, modifier = Modifier.weight(1f))
                            FilledIconButton(onClick = { price += 50 }, colors = IconButtonDefaults.filledIconButtonColors(containerColor = C.Brand, contentColor = C.Ink)) { Icon(Icons.Filled.Add, "More") }
                        }
                        Text("Suggested ${money(e.optDouble("suggested"))} · lowest ${money(e.optDouble("min_allowed"))}" + (e.strOrNull("surge_label")?.let { " · $it" } ?: ""), color = C.Muted, fontSize = 13.sp)
                        Spacer(Modifier.height(6.dp))
                        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            Chip("${e.optInt("tech_count")} nearby", Tone(C.Green, C.GreenBg), Icons.Filled.Engineering)
                            Chip("~${e.optInt("eta_min")} min", Tone(C.Blue, C.BlueBg), Icons.Filled.Schedule)
                        }
                        Text("Technicians can accept your price or send their own offer. You choose.", color = C.Soft, fontSize = 12.sp, modifier = Modifier.padding(top = 8.dp))
                    }
                }
                BjCard {
                    Text("When?", fontWeight = FontWeight.ExtraBold, color = C.Ink)
                    Spacer(Modifier.height(8.dp))
                    FilterChips(listOf("now" to "Now", "later" to "Later"), if (later) "later" else "now") { later = it == "later" }
                    if (later) {
                        Spacer(Modifier.height(8.dp))
                        val label = when_?.let { String.format("%1\$td %1\$tb, %1\$tI:%1\$tM %1\$Tp", it) } ?: "Choose date and time"
                        SoftButton(label, icon = Icons.Filled.Event) {
                            val now = Calendar.getInstance()
                            DatePickerDialog(ctx, { _, y, m, d ->
                                TimePickerDialog(ctx, { _, h, min ->
                                    when_ = Calendar.getInstance().apply { set(y, m, d, h, min, 0) }
                                }, 10, 0, false).show()
                            }, now.get(Calendar.YEAR), now.get(Calendar.MONTH), now.get(Calendar.DAY_OF_MONTH)).apply {
                                datePicker.minDate = now.timeInMillis; datePicker.maxDate = now.timeInMillis + 7L * 86400000
                            }.show()
                        }
                    }
                }
                Field(promo, { promo = it.uppercase().take(30) }, "Promo code (optional)", icon = Icons.Filled.LocalOffer)
            }
        }
        Surface(color = Color.White, shadowElevation = 10.dp) {
            Box(Modifier.navigationBarsPadding().padding(16.dp)) {
                PrimaryButton(if (later) "Book for later" else "Find technicians", busy = run.busy, enabled = est != null, icon = Icons.Filled.Search) {
                    if (later && when_ == null) { Toast.show("Choose date and time.", false); return@PrimaryButton }
                    run.run {
                        val sched = when_?.let { String.format("%1\$tY-%1\$tm-%1\$td %1\$tH:%1\$tM", it) }
                        val r = Api.post("api/customer.php", mapOf(
                            "action" to "create", "category_id" to catId, "lat" to lat, "lng" to lng, "problem" to problem, "address" to address,
                            "price" to price, "when" to if (later) "later" else "now", "scheduled_at" to sched, "promo" to promo,
                        ), photo?.let { listOf(FilePart("photo", it)) } ?: emptyList())
                        onCreated(r.optInt("id"))
                    }
                }
            }
        }
    }
}

// ---------------------------------------------------------------- live order
@Composable
fun RideScreen(id: Int, nav: Nav<CS>) {
    val ctx = LocalContext.current
    val st = rememberLoader(id, poll = 4000) { Api.get("api/customer.php", mapOf("action" to "state", "booking_id" to id)).getJSONObject("state") }
    val run = rememberRunner()
    var counterFor by remember { mutableStateOf<JSONObject?>(null) }
    var askCancel by remember { mutableStateOf(false) }
    var askRaise by remember { mutableStateOf(false) }
    var askSos by remember { mutableStateOf(false) }
    val act: (Map<String, Any?>, String?) -> Unit = { p, ok -> run.run(ok) { Api.post("api/customer.php", p + ("booking_id" to id)); st.load(quiet = true) } }
    Column(Modifier.fillMaxSize().background(C.Bg)) {
        TopBar("Order #$id", st.data?.str("status_label"), onBack = { if (!nav.back()) nav.reset(CS.Main()) }) {
            if (st.data?.optBoolean("closed") == false) IconButton(onClick = { askSos = true }) { Icon(Icons.Filled.Warning, "SOS", tint = C.Red) }
        }
        LoadView(st) { s ->
            val status = s.str("status")
            val cust = s.optJSONObject("customer")
            val tech = s.optJSONObject("tech")
            LazyColumn(contentPadding = PaddingValues(bottom = 24.dp)) {
                item {
                    val pins = buildList {
                        cust?.let { add(Pin(it.optDouble("pickup_lat"), it.optDouble("pickup_lng"), "You", android.graphics.Color.parseColor("#E11D48"))) }
                        if (tech != null && !tech.isNull("lat")) add(Pin(tech.optDouble("lat"), tech.optDouble("lng"), tech.str("name"), android.graphics.Color.parseColor("#1E1B4B")))
                    }
                    if (cust != null) OsmMap(Modifier.fillMaxWidth().height(220.dp), cust.optDouble("pickup_lat"), cust.optDouble("pickup_lng"), pins = pins)
                }
                item {
                    Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                        StatusCard(s)
                        when (status) {
                            "searching" -> {
                                val offers = s.optJSONArray("offers").objects()
                                SectionTitle(if (offers.isEmpty()) "Waiting for offers" else "Offers (${offers.size})")
                                if (offers.isEmpty()) BjCard {
                                    Row(verticalAlignment = Alignment.CenterVertically) {
                                        CircularProgressIndicator(Modifier.size(28.dp), color = C.Ink, strokeWidth = 3.dp)
                                        Spacer(Modifier.width(14.dp))
                                        Column {
                                            Text("Asking ${s.optInt("nearby")} technicians near you", fontWeight = FontWeight.Bold, color = C.Ink)
                                            Text("Offers appear here. Raise your price to get one faster.", color = C.Muted, fontSize = 13.sp)
                                        }
                                    }
                                }
                                offers.forEach { o -> OfferCard(o, run.busy, onAccept = { act(mapOf("action" to "accept", "offer_id" to o.optInt("id")), "Technician is coming!") }, onCounter = { counterFor = o }, onReject = { act(mapOf("action" to "reject", "offer_id" to o.optInt("id")), null) }) }
                                Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                                    SoftButton("Raise price", Modifier.weight(1f), Icons.Filled.TrendingUp, Tone(C.Ink, C.Brand)) { askRaise = true }
                                    SoftButton("Cancel", Modifier.weight(1f), Icons.Filled.Close, Tone(C.Red, C.RedBg)) { askCancel = true }
                                }
                            }
                            "booked", "accepted", "arrived", "in_progress" -> {
                                if (tech != null) BjCard {
                                    Row(verticalAlignment = Alignment.CenterVertically) {
                                        Avatar(tech.str("name"), 52)
                                        Spacer(Modifier.width(12.dp))
                                        Column(Modifier.weight(1f)) {
                                            Text(tech.str("name"), fontWeight = FontWeight.ExtraBold, color = C.Ink, fontSize = 17.sp)
                                            Text("★ ${"%.1f".format(tech.optDouble("rating"))} (${tech.optInt("rating_count")}) · ${tech.str("level").replaceFirstChar { it.uppercase() }}", color = C.Muted, fontSize = 13.sp)
                                            if (tech.has("eta") && status == "accepted") Text("${tech.optDouble("km")} km away · about ${tech.optInt("eta")} min", color = C.Green, fontWeight = FontWeight.Bold, fontSize = 13.sp)
                                        }
                                    }
                                    Spacer(Modifier.height(12.dp))
                                    Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                                        val unread = s.optInt("unread_chat")
                                        SoftButton(if (unread > 0) "Chat ($unread)" else "Chat", Modifier.weight(1f), Icons.AutoMirrored.Filled.Chat, Tone(C.Ink, C.Brand)) { nav.go(CS.Chat(id, tech.str("name"))) }
                                        if (status == "accepted" || status == "booked") SoftButton("Cancel", Modifier.weight(1f), Icons.Filled.Close, Tone(C.Red, C.RedBg)) { askCancel = true }
                                    }
                                }
                                PriceCard(s)
                            }
                            "completed" -> {
                                PriceCard(s)
                                if (!s.optBoolean("rated")) RateCard(run.busy) { stars, text -> act(mapOf("action" to "rate", "rating" to stars, "comment" to text), "Thank you for the rating!") }
                                else BjCard { ListRow("Thank you!", "You rated this order.", Icons.Filled.ThumbUp, Tone(C.Green, C.GreenBg)) }
                                PrimaryButton("Book again", icon = Icons.Filled.Replay) { nav.reset(CS.Main()) }
                            }
                            else -> {
                                BjCard { ListRow("This order was cancelled", s.strOrNull("cancel_reason"), Icons.Filled.Cancel, Tone(C.Red, C.RedBg)) }
                                PrimaryButton("Back to home", icon = Icons.Filled.Home) { nav.reset(CS.Main()) }
                            }
                        }
                        val ph = s.optJSONObject("photos")
                        val all = ph?.optJSONArray("before").strings() + ph?.optJSONArray("after").strings()
                        if (all.isNotEmpty()) {
                            SectionTitle("Job photos")
                            Row(horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.horizontalScrollCompat()) {
                                all.forEach { NetImage(it, Modifier.size(96.dp).clip(RoundedCornerShape(14.dp))) }
                            }
                        }
                    }
                }
            }
        }
    }
    counterFor?.let { o ->
        AskDialog("Your price to ${o.str("tech_name")}", "Price (Rs)", "Send", KeyboardType.Number, required = true, onDismiss = { counterFor = null }) { v ->
            counterFor = null; act(mapOf("action" to "counter", "offer_id" to o.optInt("id"), "price" to v), "Sent. Waiting for the technician.")
        }
    }
    if (askRaise) AskDialog("Raise your price", "New price (Rs)", "Raise", KeyboardType.Number, initial = ((st.data?.optDouble("price") ?: 0.0).toInt() + 100).toString(), required = true, onDismiss = { askRaise = false }) { v ->
        askRaise = false; act(mapOf("action" to "raise", "price" to v), "Price raised. Nearby technicians were told.")
    }
    if (askCancel) AskDialog("Cancel this order?", "Reason (optional)", "Cancel order", onDismiss = { askCancel = false }) { v ->
        askCancel = false; act(mapOf("action" to "cancel", "reason" to v), "Order cancelled.")
    }
    if (askSos) ConfirmDialog("Send SOS?", "Our team and your emergency contact get your live location right now.", "Send SOS", danger = true, onDismiss = { askSos = false }) {
        askSos = false
        run.run("SOS sent. Help is on the way.") {
            val l = currentLocation(ctx)
            Api.post("api/sos.php", mapOf("booking_id" to id, "lat" to l?.latitude, "lng" to l?.longitude, "message" to "SOS from the app"))
        }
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

@Composable
fun OfferCard(o: JSONObject, busy: Boolean, onAccept: () -> Unit, onCounter: () -> Unit, onReject: () -> Unit) {
    BjCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Avatar(o.str("tech_name"))
            Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(o.str("tech_name"), fontWeight = FontWeight.ExtraBold, color = C.Ink)
                Text("★ ${"%.1f".format(o.optDouble("rating"))} · ${o.optInt("jobs")} jobs" + (if (!o.isNull("km")) " · ${o.optDouble("km")} km · ${o.optInt("eta")} min" else ""), color = C.Muted, fontSize = 12.sp)
            }
            Text(money(o.optDouble("price")), fontWeight = FontWeight.ExtraBold, fontSize = 20.sp, color = C.Ink)
        }
        if (!o.isNull("counter")) Text("You offered ${money(o.optDouble("counter"))}. Waiting for reply.", color = C.Amber, fontSize = 12.sp, fontWeight = FontWeight.Bold, modifier = Modifier.padding(top = 6.dp))
        Spacer(Modifier.height(12.dp))
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            SoftButton("Accept", Modifier.weight(1.3f), Icons.Filled.Check, Tone(C.Ink, C.Brand), busy, onAccept)
            SoftButton("My price", Modifier.weight(1f), null, busy = busy, onClick = onCounter)
            IconButton(onClick = onReject, enabled = !busy) { Icon(Icons.Filled.Close, "Reject", tint = C.Red) }
        }
    }
}

@Composable
fun PriceCard(s: JSONObject) {
    BjCard {
        Text("Payment", fontWeight = FontWeight.ExtraBold, color = C.Ink)
        Spacer(Modifier.height(4.dp))
        InfoRow("Price", money(if (s.isNull("final_price")) s.optDouble("price") else s.optDouble("final_price")))
        if (s.optDouble("discount") > 0) InfoRow("Discount", "- " + money(s.optDouble("discount")))
        if (s.optDouble("wallet_used") > 0) InfoRow("From wallet", "- " + money(s.optDouble("wallet_used")))
        if (s.optDouble("emergency_fee") > 0) InfoRow("Emergency fee", money(s.optDouble("emergency_fee")))
        HorizontalDivider(color = C.Line, modifier = Modifier.padding(vertical = 6.dp))
        Row { Text("Pay in cash", fontWeight = FontWeight.ExtraBold, color = C.Ink, modifier = Modifier.weight(1f)); Text(money(s.optDouble("cash_due")), fontWeight = FontWeight.ExtraBold, color = C.Ink, fontSize = 18.sp) }
    }
}

@Composable
fun RateCard(busy: Boolean, onRate: (Int, String) -> Unit) {
    var stars by remember { mutableIntStateOf(5) }
    var text by remember { mutableStateOf("") }
    BjCard {
        Text("How was the service?", fontWeight = FontWeight.ExtraBold, color = C.Ink, fontSize = 17.sp)
        Row(Modifier.padding(vertical = 8.dp)) {
            (1..5).forEach { i -> IconButton(onClick = { stars = i }) { Icon(if (i <= stars) Icons.Filled.Star else Icons.Filled.StarBorder, null, tint = C.BrandDark, modifier = Modifier.size(34.dp)) } }
        }
        Field(text, { text = it }, "Comment (optional)", lines = 2)
        Spacer(Modifier.height(10.dp))
        PrimaryButton("Send rating", busy = busy) { onRate(stars, text) }
    }
}
