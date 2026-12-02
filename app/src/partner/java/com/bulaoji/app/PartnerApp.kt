package com.bulaoji.app

import android.net.Uri
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.Chat
import androidx.compose.material.icons.automirrored.filled.Logout
import androidx.compose.material.icons.filled.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import kotlinx.coroutines.delay
import org.json.JSONObject

sealed interface PS {
    data object Login : PS
    data object Signup : PS
    data class Main(val tab: String = "jobs") : PS
    data class Job(val id: Int) : PS
    data class Chat(val id: Int, val name: String) : PS
    data object Notifications : PS
    data object Wallet : PS
}

@Composable
fun RoleRoot() {
    val nav = rememberNav<PS>(if (Session.loggedIn) PS.Main() else PS.Login)
    LaunchedEffect(Session.loggedIn) { if (!Session.loggedIn && nav.top != PS.Signup) nav.reset(PS.Login) }
    if (Session.loggedIn) PollEffect()
    val done: (JSONObject) -> Unit = { r ->
        Api.token = r.str("token"); Api.userName = r.optJSONObject("user")?.str("name").orEmpty()
        Session.loggedIn = true; nav.reset(PS.Main())
    }
    when (val s = nav.top) {
        PS.Login -> LoginScreen("technician", "BulaoJi Partner", "Get jobs near you and earn every day.", "New partner? Register in the app.", { nav.go(PS.Signup) }, done)
        PS.Signup -> PartnerSignup(onBack = { nav.back() }, onDone = { done(it) })
        is PS.Main -> PartnerMain(s.tab, nav)
        is PS.Job -> JobScreen(s.id, nav)
        is PS.Chat -> ChatScreen(s.id, s.name, onBack = { nav.back() })
        PS.Notifications -> NotificationsScreen { nav.back() }
        PS.Wallet -> WalletScreen { nav.back() }
    }
}

// ---------------------------------------------------------------- sign up (same checks as the website form)
@Composable
fun PartnerSignup(onBack: () -> Unit, onDone: (JSONObject) -> Unit) {
    val form = rememberLoader { Api.get("api/app.php", mapOf("action" to "tech_form")) }
    var name by remember { mutableStateOf("") }
    var phone by remember { mutableStateOf("") }
    var email by remember { mutableStateOf("") }
    var cnic by remember { mutableStateOf("") }
    var pw by remember { mutableStateOf("") }
    var father by remember { mutableStateOf("") }
    var dob by remember { mutableStateOf("") }
    var address by remember { mutableStateOf("") }
    var catId by remember { mutableIntStateOf(0) }
    var cityId by remember { mutableIntStateOf(0) }
    var otp by remember { mutableStateOf("") }
    val files = remember { mutableStateMapOf<String, Uri>() }
    var pickFor by remember { mutableStateOf<String?>(null) }
    val gallery = androidx.activity.compose.rememberLauncherForActivityResult(androidx.activity.result.contract.ActivityResultContracts.GetContent()) { u ->
        val f = pickFor; if (u != null && f != null) files[f] = u
    }
    val run = rememberRunner()
    Column(Modifier.fillMaxSize().background(Color.White)) {
        TopBar("Partner registration", "Admin checks your documents", onBack = onBack)
        LoadView(form) { f ->
            val tv = f.optBoolean("tv")
            val cities = f.optJSONArray("cities").objects()
            val cats = f.optJSONArray("categories").objects()
            val docs = f.optJSONArray("documents").objects()
            Column(Modifier.verticalScroll(rememberScrollState()).padding(20.dp).navigationBarsPadding().imePadding(), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                Field(name, { name = it }, "Full name (as on CNIC)", icon = Icons.Filled.Person)
                Field(phone, { phone = it.filter(Char::isDigit).take(11) }, "Mobile number", icon = Icons.Filled.PhoneAndroid, keyboard = KeyboardType.Phone)
                Field(email, { email = it.trim() }, "Email (for updates)", icon = Icons.Filled.Email, keyboard = KeyboardType.Email)
                Field(cnic, { cnic = it.filter(Char::isDigit).take(13) }, "CNIC (13 digits, no dashes)", icon = Icons.Filled.Badge, keyboard = KeyboardType.Number)
                if (tv) {
                    Field(father, { father = it }, "Father's name", icon = Icons.Filled.Person)
                    Field(dob, { dob = it.take(10) }, "Date of birth (YYYY-MM-DD)", icon = Icons.Filled.Cake)
                    Field(address, { address = it }, "Address", icon = Icons.Filled.Home, lines = 2)
                }
                Text("Your service", fontWeight = FontWeight.Bold, color = C.Ink)
                FilterChips(cats.map { it.optInt("id").toString() to it.str("name") }, catId.toString()) { catId = it.toInt() }
                if (cities.isNotEmpty()) {
                    Text("Your city", fontWeight = FontWeight.Bold, color = C.Ink)
                    FilterChips(cities.map { it.optInt("id").toString() to it.str("name") }, cityId.toString()) { cityId = it.toInt() }
                }
                Text("Documents (clear photos)", fontWeight = FontWeight.Bold, color = C.Ink)
                docs.forEach { d ->
                    val field = d.str("field")
                    BjCard(pad = 12) {
                        ListRow(d.str("label") + if (d.optBoolean("required")) " *" else "", if (files[field] != null) "Added ✓" else d.str("help"),
                            Icons.Filled.Description, if (files[field] != null) Tone(C.Green, C.GreenBg) else Tone(C.Indigo, Color(0xFFEEF2FF)))
                        SoftButton(if (files[field] != null) "Change" else "Choose photo", icon = Icons.Filled.Image) { pickFor = field; gallery.launch("image/*") }
                    }
                }
                Field(pw, { pw = it }, "Password (at least 8 characters)", icon = Icons.Filled.Lock, password = true)
                if (f.optBoolean("need_otp")) Field(otp, { otp = it.filter(Char::isDigit).take(6) }, "Phone code", icon = Icons.Filled.Pin, keyboard = KeyboardType.NumberPassword)
                PrimaryButton("Send my application", busy = run.busy, icon = Icons.Filled.Send) {
                    run.run {
                        val fields = mapOf("name" to name, "phone" to phone, "email" to email, "cnic" to cnic, "password" to pw, "father_name" to father,
                            "dob" to dob, "address" to address, "category_id" to catId, "city_id" to cityId, "otp" to otp, "av_consent" to "1", "device" to Api.device)
                        val parts = files.map { (k, u) -> FilePart(k, u) }
                        val r = Api.post("api/app.php?action=tech_register", fields, parts)
                        onDone(r)
                    }
                }
            }
        }
    }
}

// ---------------------------------------------------------------- main
@Composable
fun PartnerMain(tab: String, nav: Nav<PS>) {
    var cur by remember { mutableStateOf(tab) }
    val me = rememberLoader(poll = 20000) { Api.get("api/app.php", mapOf("action" to "me")).getJSONObject("user") }
    Scaffold(containerColor = C.Bg, bottomBar = {
        BottomTabs(listOf(Tab("jobs", "Jobs", Icons.Filled.Work), Tab("orders", "Orders", Icons.Filled.ReceiptLong), Tab("earn", "Earnings", Icons.Filled.AccountBalanceWallet), Tab("profile", "Profile", Icons.Filled.Person, Session.unread)), cur) { cur = it }
    }) { pad ->
        Box(Modifier.padding(bottom = pad.calculateBottomPadding()).fillMaxSize()) {
            when (cur) {
                "jobs" -> JobsTab(me.data, nav, onChanged = { me.load(quiet = true) })
                "orders" -> Column { TopBar("My jobs"); OrdersList(onOpen = { id, _ -> nav.go(PS.Job(id)) }, forTech = true) }
                "earn" -> WalletTab(me.data)
                else -> ProfileTab(me.data, nav)
            }
        }
    }
}

// ---------------------------------------------------------------- jobs: online switch, live requests, active job
@Composable
fun JobsTab(me: JSONObject?, nav: Nav<PS>, onChanged: () -> Unit) {
    val ctx = LocalContext.current
    val withLoc = rememberWithLocation()
    val run = rememberRunner()
    val status = me?.str("status") ?: ""
    val feed = rememberLoader(poll = 8000) { Api.get("api/technician.php", mapOf("action" to "feed")) }
    var online by remember { mutableStateOf(false) }
    LaunchedEffect(feed.data) { online = feed.data?.optBoolean("online") == true }
    // keep sending our location while online
    LaunchedEffect(online) {
        while (online) {
            currentLocation(ctx)?.let { l -> runCatching { Api.post("api/location.php", mapOf("lat" to l.latitude, "lng" to l.longitude)) } }
            delay(10000)
        }
    }
    val toggle = { want: Boolean ->
        if (want) withLoc { ok ->
            run.run {
                val l = if (ok) currentLocation(ctx) else null
                val r = Api.post("api/technician.php?action=online", mapOf("online" to 1, "lat" to l?.latitude, "lng" to l?.longitude))
                online = true; feed.load(quiet = true)
            }
        } else run.run {
            Api.post("api/technician.php?action=online", mapOf("online" to 0)); online = false; feed.load(quiet = true)
        }
    }
    Column(Modifier.fillMaxSize()) {
        HeroHeader(if (online) "You are online" else "You are offline", if (online) "Requests near you appear below" else "Go online to get requests") {
            Spacer(Modifier.height(14.dp))
            Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(18.dp)).background(Color.White.copy(alpha = .12f)).padding(14.dp), verticalAlignment = Alignment.CenterVertically) {
                Column(Modifier.weight(1f)) {
                    Text(if (online) "Online" else "Offline", color = Color.White, fontWeight = FontWeight.ExtraBold, fontSize = 17.sp)
                    Text(status.let { if (it == "approved") "Verified partner" else "Status: $it" }, color = Color(0xFFC7D2FE), fontSize = 12.sp)
                }
                Switch(checked = online, onCheckedChange = { toggle(it) }, enabled = !run.busy && status == "approved",
                    colors = SwitchDefaults.colors(checkedTrackColor = C.Brand, checkedThumbColor = C.Ink))
            }
        }
        feed.data?.str("blocked")?.takeIf { it.isNotBlank() && it != "null" }?.let {
            Text(it, color = C.Red, fontWeight = FontWeight.Bold, modifier = Modifier.padding(16.dp))
        }
        LoadView(feed) { f ->
            LazyColumn(contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                val active = f.optInt("active_job")
                if (active > 0) item { BjCard(onClick = { nav.go(PS.Job(active)) }) { ListRow("You have an active job #$active", "Tap to open it", Icons.Filled.Build, Tone(C.Green, C.GreenBg)) } }
                val reqs = f.optJSONArray("requests").objects()
                if (reqs.isEmpty() && active == 0) item {
                    EmptyBox(Icons.Filled.Notifications, if (online) "No requests right now" else "You are offline", if (online) "New requests come here automatically." else "Turn on the switch above to start.")
                }
                items(reqs) { r -> RequestCard(r, run.busy, onChanged) }
                val upcoming = f.optJSONArray("upcoming").objects()
                if (upcoming.isNotEmpty()) item { SectionTitle("Booked for later") }
                items(upcoming) { u -> BjCard(onClick = { nav.go(PS.Job(u.optInt("id"))) }, pad = 12) { ListRow("#${u.optInt("id")} · ${u.str("customer")}", u.str("when") + " · " + u.str("address"), Icons.Filled.Event) } }
            }
        }
    }
}

@Composable
fun RequestCard(r: JSONObject, busy: Boolean, onChanged: () -> Unit) {
    val run = rememberRunner()
    var askPrice by remember { mutableStateOf(false) }
    BjCard {
        Row(verticalAlignment = Alignment.CenterVertically) {
            Column(Modifier.weight(1f)) {
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(r.str("service").ifBlank { "Service request" }, fontWeight = FontWeight.ExtraBold, color = C.Ink, modifier = Modifier.weight(1f))
                    if (r.optInt("emergency") > 0) Chip("Urgent", Tone(C.Red, C.RedBg), Icons.Filled.Warning)
                }
                Text("${r.str("customer")} · ${r.optDouble("km")} km · ~${r.optInt("eta")} min · ${r.str("ago")}", color = C.Muted, fontSize = 13.sp)
                if (r.str("problem").isNotBlank()) Text(r.str("problem"), color = C.Ink, fontSize = 14.sp, modifier = Modifier.padding(top = 4.dp))
                r.strOrNull("scheduled")?.let { Text("Scheduled: $it", color = C.Blue, fontWeight = FontWeight.Bold, fontSize = 13.sp) }
            }
            Text(money(r.optDouble("price")), fontWeight = FontWeight.ExtraBold, fontSize = 20.sp, color = C.Ink)
        }
        val offer = r.optJSONObject("offer")
        if (offer != null) Text(
            if (offer.optString("last_by") == "customer" && !offer.isNull("counter")) "Customer replied: ${money(offer.optDouble("counter"))}. Accept or send a new price."
            else "You offered ${money(offer.optDouble("price"))}. Waiting for the customer.",
            color = C.Amber, fontWeight = FontWeight.Bold, fontSize = 12.sp, modifier = Modifier.padding(top = 6.dp))
        Spacer(Modifier.height(12.dp))
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
            if (offer != null && !offer.isNull("counter") && offer.optString("last_by") == "customer") {
                SoftButton("Accept ${money(offer.optDouble("counter"))}", Modifier.weight(1f), Icons.Filled.Check, Tone(C.Ink, C.Brand), run.busy) {
                    run.run("Job accepted.") { Api.post("api/technician.php?action=accept_counter", mapOf("offer_id" to offer.optInt("id"))); onChanged() }
                }
            } else if (offer == null) {
                SoftButton("Send offer", Modifier.weight(1f), Icons.Filled.LocalOffer, Tone(C.Ink, C.Brand), run.busy) { askPrice = true }
            }
            SoftButton("Skip", icon = Icons.Filled.Close, tone = Tone(C.Red, C.RedBg), busy = run.busy) {
                run.run { Api.post("api/technician.php?action=decline", mapOf("booking_id" to r.optInt("id"))); onChanged() }
            }
        }
    }
    if (askPrice) AskDialog("Your price", "Price (Rs)", "Send offer", KeyboardType.Number, initial = r.optDouble("price").toInt().toString(), required = true, onDismiss = { askPrice = false }) { v ->
        askPrice = false
        run.run("Offer sent.") { Api.post("api/technician.php?action=offer", mapOf("booking_id" to r.optInt("id"), "price" to v)); onChanged() }
    }
}

// ---------------------------------------------------------------- one job
@Composable
fun JobScreen(id: Int, nav: Nav<PS>) {
    val ctx = LocalContext.current
    val st = rememberLoader(id, poll = 5000) { Api.get("api/technician.php", mapOf("action" to "job", "booking_id" to id)).getJSONObject("state") }
    val run = rememberRunner()
    var askCancel by remember { mutableStateOf(false) }
    var askAfter by remember { mutableStateOf(false) }
    val (pick, _) = rememberPhotoPickerFor { u, kind -> run.run("Photo added.") { Api.post("api/technician.php", mapOf("action" to "photo", "booking_id" to id, "kind" to kind), listOf(FilePart("photo", u))); st.load(quiet = true) } }
    val setStatus: (String, String?) -> Unit = { s, ok -> run.run(ok) { Api.post("api/technician.php", mapOf("action" to "status", "booking_id" to id, "status" to s)); st.load(quiet = true) } }
    Column(Modifier.fillMaxSize().background(C.Bg)) {
        TopBar("Job #$id", st.data?.str("status_label"), onBack = { if (!nav.back()) nav.reset(PS.Main()) })
        LoadView(st) { s ->
            val status = s.str("status")
            val tech = s.optJSONObject("tech")
            val cust = s.optJSONObject("customer")
            LazyColumn(contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                item { StatusCard(s) }
                item {
                    BjCard {
                        InfoRow("Price", money(if (s.isNull("final_price")) s.optDouble("price") else s.optDouble("final_price")), Icons.Filled.Payments)
                        InfoRow("Pay in cash", money(s.optDouble("cash_due")), Icons.Filled.Money)
                        if (s.optDouble("commission") > 0) InfoRow("Platform fee", money(s.optDouble("commission")), Icons.Filled.Percent)
                    }
                }
                if (cust != null && status != "completed") item {
                    BjCard {
                        Text("Customer location", fontWeight = FontWeight.ExtraBold, color = C.Ink)
                        Spacer(Modifier.height(8.dp))
                        OsmMap(Modifier.fillMaxWidth().height(180.dp).clip(RoundedCornerShape(14.dp)), cust.optDouble("pickup_lat"), cust.optDouble("pickup_lng"),
                            pins = listOf(Pin(cust.optDouble("pickup_lat"), cust.optDouble("pickup_lng"), "Customer", android.graphics.Color.parseColor("#E11D48"))))
                        Spacer(Modifier.height(8.dp))
                        SoftButton("Open in Maps", icon = Icons.Filled.Directions) { openMaps(ctx, cust.optDouble("pickup_lat"), cust.optDouble("pickup_lng")) }
                    }
                }
                if (tech != null || status in listOf("accepted", "arrived", "in_progress")) item {
                    BjCard {
                        Text("Actions", fontWeight = FontWeight.ExtraBold, color = C.Ink)
                        Spacer(Modifier.height(10.dp))
                        when (status) {
                            "accepted" -> PrimaryButton("I have arrived", busy = run.busy, icon = Icons.Filled.WhereToVote) { setStatus("arrived", "Marked as arrived.") }
                            "arrived" -> {
                                PrimaryButton("Before photo", busy = run.busy, icon = Icons.Filled.PhotoCamera, dark = true) { pick("before") }
                                Spacer(Modifier.height(8.dp))
                                PrimaryButton("Start work", busy = run.busy, icon = Icons.Filled.PlayArrow) { setStatus("in_progress", "Work started.") }
                            }
                            "in_progress" -> {
                                SoftButton("Add photo", Modifier.fillMaxWidth(), Icons.Filled.PhotoCamera) { pick("after") }
                                Spacer(Modifier.height(8.dp))
                                PrimaryButton("Complete job", busy = run.busy, icon = Icons.Filled.Done) { askAfter = true }
                            }
                            "completed" -> Text("Job completed. The fee will be added to your wallet.", color = C.Green, fontWeight = FontWeight.Bold)
                            else -> Text("This job is closed.", color = C.Muted)
                        }
                        if (status == "accepted" || status == "arrived") {
                            Spacer(Modifier.height(8.dp))
                            SoftButton("Cancel job", Modifier.fillMaxWidth(), Icons.Filled.Close, Tone(C.Red, C.RedBg)) { askCancel = true }
                        }
                    }
                }
                if (status != "completed" && status != "cancelled") item {
                    val unread = s.optInt("unread_chat")
                    SoftButton(if (unread > 0) "Chat with customer ($unread)" else "Chat with customer", Modifier.fillMaxWidth(), Icons.AutoMirrored.Filled.Chat, Tone(C.Ink, C.Brand)) { nav.go(PS.Chat(id, cust?.let { "Customer" } ?: "Chat")) }
                }
                val ph = s.optJSONObject("photos")
                val all = ph?.optJSONArray("before").strings() + ph?.optJSONArray("after").strings()
                if (all.isNotEmpty()) item {
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp), modifier = Modifier.horizontalScrollCompat()) { all.forEach { NetImage(it, Modifier.size(96.dp).clip(RoundedCornerShape(14.dp))) } }
                }
            }
        }
    }
    if (askCancel) AskDialog("Cancel this job?", "Reason (required)", "Cancel job", required = true, onDismiss = { askCancel = false }) { v ->
        askCancel = false
        run.run("Job cancelled.") { Api.post("api/technician.php", mapOf("action" to "status", "booking_id" to id, "status" to "cancelled", "reason" to v)); st.load(quiet = true) }
    }
    if (askAfter) ConfirmDialog("Complete the job?", "Make sure the customer has paid the cash, or the order is on pay later.", "Complete", onDismiss = { askAfter = false }) {
        askAfter = false; setStatus("completed", "Job completed. Thank you!")
    }
}

/** Gives the photo picker to a screen; the callback gets the picked image and the kind ("before" / "after"). */
@Composable
fun rememberPhotoPickerFor(onPicked: (Uri, String) -> Unit): Pair<(String) -> Unit, Unit> {
    var kind by remember { mutableStateOf("before") }
    val launcher = androidx.activity.compose.rememberLauncherForActivityResult(androidx.activity.result.contract.ActivityResultContracts.GetContent()) { u ->
        if (u != null) onPicked(u, kind)
    }
    return Pair({ k: String -> kind = k; launcher.launch("image/*") }, Unit)
}


// ---------------------------------------------------------------- earnings, profile
@Composable
fun WalletTab(me: JSONObject?) {
    val w = rememberLoader(poll = 30000) { Api.get("api/app.php", mapOf("action" to "wallet")) }
    Column(Modifier.fillMaxSize()) {
        TopBar("Earnings")
        LoadView(w) { d ->
            LazyColumn(contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                item {
                    Box(Modifier.fillMaxWidth().clip(RoundedCornerShape(24.dp)).background(Brush.linearGradient(listOf(C.Ink, C.Indigo))).padding(22.dp)) {
                        Column {
                            Text("Wallet balance", color = Color(0xFFC7D2FE), fontWeight = FontWeight.Bold)
                            Text(money(d.optDouble("balance")), color = Color.White, fontSize = 34.sp, fontWeight = FontWeight.ExtraBold)
                            Text("Fee is paid from your wallet every night. Keep enough balance.", color = Color(0xFFC7D2FE), fontSize = 12.sp, modifier = Modifier.padding(top = 6.dp))
                        }
                    }
                }
                item { SectionTitle("History") }
                val items = d.optJSONArray("items").objects()
                if (items.isEmpty()) item { EmptyBox(Icons.Filled.AccountBalanceWallet, "No earnings yet") }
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
fun ProfileTab(me: JSONObject?, nav: Nav<PS>) {
    val ctx = LocalContext.current
    val run = rememberRunner()
    var askDelete by remember { mutableStateOf(false) }
    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState())) {
        HeroHeader(me?.str("name") ?: Api.userName, me?.str("category") ?: "") {
            Spacer(Modifier.height(14.dp))
            Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                Chip("★ ${"%.1f".format(me?.optDouble("rating") ?: 0.0)}", Tone(C.Ink, C.Brand))
                Chip(me?.str("status") ?: "", Tone(Color.White, Color.White.copy(alpha = .15f)))
            }
        }
        Column(Modifier.padding(16.dp)) {
            BjCard(pad = 8) {
                ListRow("Notifications", if (Session.unread > 0) "${Session.unread} new" else "All caught up", Icons.Filled.Notifications) { nav.go(PS.Notifications) }
                ListRow("Wallet", "Balance and history", Icons.Filled.AccountBalanceWallet, Tone(C.Green, C.GreenBg)) { nav.go(PS.Wallet) }
            }
            Spacer(Modifier.height(12.dp))
            BjCard(pad = 8) {
                ListRow("Log out", null, Icons.AutoMirrored.Filled.Logout, Tone(C.Red, C.RedBg)) {
                    run.run { runCatching { Api.post("api/app.php?action=logout") }; Api.token = null; Session.loggedIn = false }
                }
                ListRow("Delete my account", "Removes your data for ever", Icons.Filled.DeleteForever, Tone(C.Red, C.RedBg)) { askDelete = true }
            }
            Text("BulaoJi Partner ${BuildConfig.VERSION_NAME}", color = C.Soft, fontSize = 12.sp, modifier = Modifier.fillMaxWidth().padding(16.dp), textAlign = TextAlign.Center)
        }
    }
    if (askDelete) AskDialog("Delete account?", "Your password", "Delete for ever", required = true, onDismiss = { askDelete = false }) { pw ->
        askDelete = false
        run.run("Account deleted.") { Api.post("api/app.php?action=delete_account", mapOf("password" to pw)); Api.token = null; Session.loggedIn = false }
    }
}
