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
import org.json.JSONObject

sealed interface AS {
    data object Login : AS
    data class Main(val tab: String = "home") : AS
    data class Order(val id: Int) : AS
    data class Tech(val id: Int) : AS
}

@Composable
fun RoleRoot() {
    val nav = rememberNav<AS>(if (Session.loggedIn) AS.Main() else AS.Login)
    LaunchedEffect(Session.loggedIn) { if (!Session.loggedIn) nav.reset(AS.Login) }
    when (val s = nav.top) {
        AS.Login -> AdminLogin { nav.reset(AS.Main()) }
        is AS.Main -> AdminMain(s.tab, nav)
        is AS.Order -> OrderDetail(s.id) { nav.back() }
        is AS.Tech -> TechDetail(s.id) { nav.back() }
    }
}

const val ADMIN = "api/admin-app.php"

// ---------------------------------------------------------------- login (password + security code when the secret door is on)
@Composable
fun AdminLogin(onDone: () -> Unit) {
    val cfg = rememberLoader { Api.get(ADMIN, mapOf("action" to "config")) }
    var phone by remember { mutableStateOf(Api.pref("admin_phone")) }
    var pw by remember { mutableStateOf("") }
    var code by remember { mutableStateOf("") }
    val run = rememberRunner()
    val ctx = LocalContext.current
    Column(Modifier.fillMaxSize().background(Color.White).verticalScroll(rememberScrollState())) {
        AuthHero("BulaoJi Admin", "Orders, technicians, approvals and settings")
        Column(
            Modifier.offset(y = (-24).dp).clip(RoundedCornerShape(topStart = 28.dp, topEnd = 28.dp)).background(Color.White)
                .padding(horizontal = 22.dp).padding(top = 26.dp, bottom = 32.dp).navigationBarsPadding().imePadding(),
        ) {
            Text("Admin log in", fontSize = 22.sp, fontWeight = FontWeight.ExtraBold, color = C.Ink)
            Spacer(Modifier.height(14.dp))
            Field(phone, { phone = it.filter { c -> c.isDigit() || c == '+' }.take(14) }, "Admin mobile number", icon = Icons.Filled.PhoneAndroid, keyboard = KeyboardType.Phone)
            Spacer(Modifier.height(12.dp))
            Field(pw, { pw = it }, "Password", icon = Icons.Filled.Lock, password = true)
            if (cfg.data?.optBoolean("needs_code") == true) {
                Spacer(Modifier.height(12.dp))
                Field(code, { code = it.take(40) }, "Security code", icon = Icons.Filled.Shield, password = true)
            }
            cfg.error?.let { Text(it, color = C.Red, fontSize = 13.sp, modifier = Modifier.padding(top = 6.dp)) }
            Spacer(Modifier.height(20.dp))
            PrimaryButton("Log in", busy = run.busy, icon = Icons.Filled.Login, dark = true) {
                run.run {
                    val r = Api.post("$ADMIN?action=login", mapOf("phone" to phone, "password" to pw, "code" to code, "device" to Api.device))
                    Api.setPref("admin_phone", phone)
                    Api.userName = r.str("name")
                    Api.token = r.str("token")
                    Session.loggedIn = true
                    onDone()
                }
            }
            Spacer(Modifier.height(10.dp))
            Text("Only the admin can log in here. Customers and partners use their own apps.", color = C.Soft, fontSize = 12.sp, textAlign = TextAlign.Center, modifier = Modifier.fillMaxWidth())
        }
    }
}

// ---------------------------------------------------------------- main
@Composable
fun AdminMain(tab: String, nav: Nav<AS>) {
    var cur by remember { mutableStateOf(tab) }
    Scaffold(containerColor = C.Bg, bottomBar = {
        BottomTabs(listOf(Tab("home", "Home", Icons.Filled.Home), Tab("orders", "Orders", Icons.Filled.ReceiptLong), Tab("techs", "Technicians", Icons.Filled.Engineering), Tab("more", "More", Icons.Filled.Menu)), cur) { cur = it }
    }) { pad ->
        Box(Modifier.padding(bottom = pad.calculateBottomPadding()).fillMaxSize()) {
            when (cur) {
                "home" -> AdminHome(nav)
                "orders" -> OrdersTab(nav)
                "techs" -> TechsTab(nav)
                else -> MoreTab(nav)
            }
        }
    }
}

@Composable
fun AdminHome(nav: Nav<AS>) {
    val d = rememberLoader(poll = 20000) { Api.get(ADMIN, mapOf("action" to "dashboard")) }
    val run = rememberRunner()
    LoadView(d) { x ->
        LazyColumn(contentPadding = PaddingValues(bottom = 24.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            item {
                HeroHeader("Hello, ${x.str("name").substringBefore(' ')} 👋", if (x.optBoolean("super")) "Main admin" else "City admin") {
                    Spacer(Modifier.height(12.dp))
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        val testing = x.str("mode") == "testing"
                        Chip(if (testing) "Testing mode" else "Live mode", if (testing) Tone(C.Ink, C.Brand) else Tone(Color.White, Color.White.copy(alpha = .18f)), if (testing) Icons.Filled.Science else Icons.Filled.CheckCircle)
                        if (x.optBoolean("rain")) Chip("Rain fare ON", Tone(C.Ink, Color(0xFF7DD3FC)), Icons.Filled.Thunderstorm)
                    }
                    if (x.optBoolean("super")) {
                        Spacer(Modifier.height(10.dp))
                        SoftButton(if (x.str("mode") == "testing") "Switch to live mode" else "Switch to testing mode", icon = Icons.Filled.SwapHoriz, tone = Tone(Color.White, Color.White.copy(alpha = .15f)), busy = run.busy) {
                            run.run("Mode changed.") { Api.post("$ADMIN?action=mode", mapOf("mode" to if (x.str("mode") == "testing") "live" else "testing")); d.load(quiet = true) }
                        }
                    }
                }
            }
            item {
                val k = x.optJSONArray("kpis").objects()
                Column(Modifier.padding(horizontal = 16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                    Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) { k.take(2).forEach { Kpi(it, Modifier.weight(1f)) } }
                    Row(horizontalArrangement = Arrangement.spacedBy(10.dp)) { k.drop(2).forEach { Kpi(it, Modifier.weight(1f)) } }
                }
            }
            val moneyRows = x.optJSONArray("money").objects()
            if (moneyRows.isNotEmpty()) item {
                BjCard(Modifier.padding(horizontal = 16.dp), pad = 0) {
                    moneyRows.chunked(2).forEachIndexed { i, pair ->
                        Row {
                            pair.forEach { m -> Column(Modifier.weight(1f).padding(14.dp)) { Text(m.str("label"), color = C.Soft, fontSize = 11.sp, fontWeight = FontWeight.ExtraBold); Text(money(m.optDouble("value")), fontWeight = FontWeight.ExtraBold, fontSize = 17.sp, color = C.Ink) } }
                        }
                        if (i == 0 && moneyRows.size > 2) HorizontalDivider(color = C.Line)
                    }
                }
            }
            item {
                SectionTitle("Needs your attention")
                val todo = x.optJSONArray("todo").objects()
                BjCard(Modifier.padding(horizontal = 16.dp), pad = 6) {
                    if (todo.isEmpty()) Text("All clear. Nothing is waiting for you 🎉", color = C.Muted, modifier = Modifier.padding(12.dp))
                    todo.forEach { t ->
                        ListRow(t.str("title"), null, Icons.Filled.Notifications, Tone(C.Red, C.RedBg), trailing = { Chip(t.optInt("count").toString(), Tone(Color.White, C.Red)) }) {
                            when (t.str("key")) {
                                "technicians_pending" -> nav.reset(AS.Main("techs"))
                                "payments", "suspended" -> nav.reset(AS.Main("more"))
                                else -> nav.reset(AS.Main("more"))
                            }
                        }
                    }
                }
            }
        }
    }
}

@Composable
fun Kpi(k: JSONObject, modifier: Modifier) {
    BjCard(modifier, pad = 14) {
        Text(k.str("label"), color = C.Muted, fontSize = 12.sp, fontWeight = FontWeight.Bold)
        Text(k.optInt("value").toString(), fontSize = 30.sp, fontWeight = FontWeight.ExtraBold, color = C.Ink)
    }
}

// ---------------------------------------------------------------- orders
@Composable
fun OrdersTab(nav: Nav<AS>) {
    var filter by remember { mutableStateOf("live") }
    var q by remember { mutableStateOf("") }
    val list = rememberLoader(filter, q) { Api.get(ADMIN, mapOf("action" to "orders", "status" to filter, "q" to q)).optJSONArray("orders").objects() }
    Column(Modifier.fillMaxSize()) {
        TopBar("Orders")
        Column(Modifier.padding(horizontal = 16.dp)) {
            Field(q, { q = it }, "Search: order no, name, phone", icon = Icons.Filled.Search)
            FilterChips(listOf("live" to "Live", "completed" to "Completed", "cancelled" to "Cancelled", "" to "All"), filter) { filter = it }
        }
        LoadView(list) { orders ->
            LazyColumn(contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                if (orders.isEmpty()) item { EmptyBox(Icons.Filled.ReceiptLong, "No orders") }
                items(orders) { o ->
                    BjCard(onClick = { nav.go(AS.Order(o.optInt("id"))) }, pad = 14) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            IconBubble(faIcon(o.str("icon")))
                            Spacer(Modifier.width(12.dp))
                            Column(Modifier.weight(1f)) {
                                Text("#${o.optInt("id")} · ${o.str("service")}", fontWeight = FontWeight.ExtraBold, color = C.Ink)
                                Text("${o.str("customer")} · ${o.str("tech").ifBlank { "no technician" }} · ${o.str("ago")}", color = C.Muted, fontSize = 12.sp, maxLines = 1)
                            }
                            Column(horizontalAlignment = Alignment.End) {
                                Text(money(o.optDouble("price")), fontWeight = FontWeight.ExtraBold, color = C.Ink)
                                StatusChip(o.str("status"), o.str("status_label"))
                            }
                        }
                    }
                }
            }
        }
    }
}

@Composable
fun OrderDetail(id: Int, onBack: () -> Unit) {
    val ctx = LocalContext.current
    val o = rememberLoader(id) { Api.get(ADMIN, mapOf("action" to "order", "id" to id)).getJSONObject("order") }
    val run = rememberRunner()
    var askCancel by remember { mutableStateOf(false) }
    Column(Modifier.fillMaxSize().background(C.Bg)) {
        TopBar("Order #$id", o.data?.str("status_label"), onBack = onBack)
        LoadView(o) { x ->
            LazyColumn(contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                item { BjCard { Text(x.str("service"), fontWeight = FontWeight.ExtraBold, fontSize = 18.sp, color = C.Ink); Text(x.str("problem"), color = C.Muted); Spacer(Modifier.height(6.dp)); StatusChip(x.str("status"), x.str("status_label")) } }
                item {
                    BjCard {
                        InfoRow("Price", money(x.optDouble("price")))
                        x.strOrNull("final_price")?.let { InfoRow("Final price", money(x.optDouble("final_price"))) }
                        InfoRow("Commission", money(x.optDouble("commission")))
                        InfoRow("Address", x.str("address"))
                    }
                }
                item {
                    BjCard(pad = 8) {
                        val c = x.optJSONObject("customer")
                        ListRow("Customer", (c?.str("name").orEmpty()) + " · " + (c?.str("phone").orEmpty()), Icons.Filled.Person) { c?.str("phone")?.let { dial(ctx, it) } }
                        val t = x.optJSONObject("tech")
                        ListRow("Technician", t?.let { it.str("name") + " · " + it.str("phone") } ?: "Not assigned yet", Icons.Filled.Engineering) { t?.str("phone")?.let { dial(ctx, it) } }
                        ListRow("Open on map", null, Icons.Filled.Map) { openMaps(ctx, x.optDouble("lat"), x.optDouble("lng"), "Order #$id") }
                    }
                }
                if (x.optBoolean("can_cancel")) item {
                    SoftButton("Cancel this order", Modifier.fillMaxWidth(), Icons.Filled.Cancel, Tone(C.Red, C.RedBg), run.busy) { askCancel = true }
                }
            }
        }
    }
    if (askCancel) AskDialog("Cancel order #$id?", "Reason", "Cancel order", onDismiss = { askCancel = false }) { r ->
        askCancel = false
        run.run("Order cancelled.") { Api.post("$ADMIN?action=order_cancel", mapOf("id" to id, "reason" to r)); o.load(quiet = true) }
    }
}

// ---------------------------------------------------------------- technicians
@Composable
fun TechsTab(nav: Nav<AS>) {
    var filter by remember { mutableStateOf("pending") }
    var q by remember { mutableStateOf("") }
    val list = rememberLoader(filter, q) { Api.get(ADMIN, mapOf("action" to "technicians", "status" to filter, "q" to q)).optJSONArray("technicians").objects() }
    Column(Modifier.fillMaxSize()) {
        TopBar("Technicians")
        Column(Modifier.padding(horizontal = 16.dp)) {
            Field(q, { q = it }, "Search: name, phone, CNIC", icon = Icons.Filled.Search)
            FilterChips(listOf("pending" to "Waiting", "approved" to "Approved", "suspended" to "Suspended", "rejected" to "Rejected", "" to "All"), filter) { filter = it }
        }
        LoadView(list) { techs ->
            LazyColumn(contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                if (techs.isEmpty()) item { EmptyBox(Icons.Filled.Engineering, "No technicians here") }
                items(techs) { t ->
                    BjCard(onClick = { nav.go(AS.Tech(t.optInt("id"))) }, pad = 14) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Avatar(t.str("name"), 46)
                            Spacer(Modifier.width(12.dp))
                            Column(Modifier.weight(1f)) {
                                Text(t.str("name"), fontWeight = FontWeight.ExtraBold, color = C.Ink)
                                Text("${t.str("service")} · ${t.str("city")} · ${t.str("phone")}", color = C.Muted, fontSize = 12.sp, maxLines = 1)
                            }
                            Column(horizontalAlignment = Alignment.End) {
                                StatusChip(t.str("status"), t.str("status"))
                                if (t.optBoolean("online")) Text("● online", color = C.Green, fontSize = 11.sp, fontWeight = FontWeight.Bold)
                            }
                        }
                    }
                }
            }
        }
    }
}

@Composable
fun TechDetail(id: Int, onBack: () -> Unit) {
    val ctx = LocalContext.current
    val t = rememberLoader(id) { Api.get(ADMIN, mapOf("action" to "technician", "id" to id)).getJSONObject("technician") }
    val run = rememberRunner()
    var ask by remember { mutableStateOf<Pair<String, String>?>(null) } // action, label
    Column(Modifier.fillMaxSize().background(C.Bg)) {
        TopBar(t.data?.str("name") ?: "Technician", t.data?.str("status"), onBack = onBack)
        LoadView(t) { x ->
            val v = x.optJSONObject("verdict")
            LazyColumn(contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                if (v != null) item {
                    BjCard {
                        Text("AI check: " + when (v.str("decision")) { "approve" -> "Looks good"; "reject" -> "Problem found"; else -> "Needs a person" }, fontWeight = FontWeight.ExtraBold, color = C.Ink)
                        Text(v.str("headline"), color = C.Muted, fontSize = 13.sp)
                        val why = v.optJSONArray("why").strings()
                        why.forEach { Text("• $it", fontSize = 13.sp, color = C.Ink, modifier = Modifier.padding(top = 4.dp)) }
                    }
                }
                item {
                    BjCard {
                        InfoRow("Phone", x.str("phone"), Icons.Filled.Phone)
                        InfoRow("CNIC", x.str("cnic"), Icons.Filled.Badge)
                        InfoRow("Service", x.str("service"), Icons.Filled.Build)
                        InfoRow("City", x.str("city"), Icons.Filled.LocationCity)
                        InfoRow("Experience", x.str("experience"), Icons.Filled.Work)
                        InfoRow("Wallet", money(x.optDouble("wallet")), Icons.Filled.AccountBalanceWallet)
                        InfoRow("Jobs done", x.optInt("jobs").toString(), Icons.Filled.TaskAlt)
                        x.strOrNull("note")?.let { InfoRow("Note", it, Icons.Filled.StickyNote2) }
                    }
                }
                item { SectionTitle("Documents") }
                val docs = x.optJSONArray("documents").objects()
                if (docs.isEmpty()) item { Text("No documents", color = C.Muted) }
                items(docs) { d ->
                    BjCard(pad = 12) {
                        ListRow(d.str("label"), d.str("status") + (d.strOrNull("note")?.let { " · $it" } ?: ""), Icons.Filled.Description,
                            if (d.str("status") == "approved") Tone(C.Green, C.GreenBg) else Tone(C.Indigo, Color(0xFFEEF2FF))) { openUrl(ctx, d.str("url")) }
                    }
                }
                item { SectionTitle("Actions") }
                item {
                    val st = x.str("status")
                    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
                        if (st == "pending") {
                            PrimaryButton("Approve technician", busy = run.busy, icon = Icons.Filled.CheckCircle) { ask = "approve" to "Approve this technician?" }
                            SoftButton("Ask to send documents again", Modifier.fillMaxWidth(), Icons.Filled.Replay, Tone(C.Amber, C.AmberBg), run.busy) { ask = "reject" to "Reject the application?" }
                        }
                        if (st == "approved") SoftButton("Suspend", Modifier.fillMaxWidth(), Icons.Filled.PauseCircle, Tone(C.Amber, C.AmberBg), run.busy) { ask = "suspend" to "Suspend this technician?" }
                        if (st == "suspended" || st == "blocked") SoftButton("Active again", Modifier.fillMaxWidth(), Icons.Filled.PlayCircle, Tone(C.Green, C.GreenBg), run.busy) { ask = "reactivate" to "Make the account active again?" }
                        if (st != "blocked") SoftButton("Block", Modifier.fillMaxWidth(), Icons.Filled.Block, Tone(C.Red, C.RedBg), run.busy) { ask = "block" to "Block this technician?" }
                        if (x.optBoolean("fee_suspended")) SoftButton("Remove fee suspension", Modifier.fillMaxWidth(), Icons.Filled.LockOpen, Tone(C.Ink, C.Brand), run.busy) { ask = "unsuspend_fee" to "Remove the fee suspension?" }
                    }
                }
            }
        }
    }
    ask?.let { (a, label) ->
        ConfirmDialog("Confirm", label, "Yes", danger = a == "block" || a == "reject", onDismiss = { ask = null }) {
            ask = null
            run.run("Done.") { Api.post("$ADMIN?action=technician_action", mapOf("id" to id, "do" to a, "note" to "")); t.load(quiet = true) }
        }
    }
}

// ---------------------------------------------------------------- more: features, customers, payments, SOS
@Composable
fun MoreTab(nav: Nav<AS>) {
    val ctx = LocalContext.current
    val run = rememberRunner()
    var askLogout by remember { mutableStateOf(false) }
    Column(Modifier.fillMaxSize().verticalScroll(rememberScrollState())) {
        TopBar("More")
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
            BjCard(pad = 8) {
                ListRow("SOS alerts", "Emergency alerts from customers and partners", Icons.Filled.Warning, Tone(C.Red, C.RedBg)) { sosDialog = true }
                ListRow("Customers", "Search, block or unblock", Icons.Filled.Group) { customersDialog = true }
                ListRow("Fee payments", "Approve or reject partner payments", Icons.Filled.Payments, Tone(C.Green, C.GreenBg)) { paymentsDialog = true }
                ListRow("App features", "Turn features on and off", Icons.Filled.ToggleOn, Tone(C.Indigo, Color(0xFFEEF2FF))) { featuresDialog = true }
            }
            BjCard(pad = 8) {
                ListRow("Log out", null, Icons.AutoMirrored.Filled.Logout, Tone(C.Red, C.RedBg)) { askLogout = true }
            }
            Text("BulaoJi Admin ${BuildConfig.VERSION_NAME}", color = C.Soft, fontSize = 12.sp, modifier = Modifier.fillMaxWidth().padding(16.dp), textAlign = TextAlign.Center)
        }
    }
    if (askLogout) ConfirmDialog("Log out?", "You will need the password again.", "Log out", onDismiss = { askLogout = false }) {
        askLogout = false
        run.run { runCatching { Api.post("$ADMIN?action=logout") }; Api.token = null; Session.loggedIn = false }
    }
    if (sosDialog) SosSheet { sosDialog = false }
    if (customersDialog) CustomersSheet { customersDialog = false }
    if (paymentsDialog) PaymentsSheet { paymentsDialog = false }
    if (featuresDialog) FeaturesSheet { featuresDialog = false }
}

private var sosDialog by mutableStateOf(false)
private var customersDialog by mutableStateOf(false)
private var paymentsDialog by mutableStateOf(false)
private var featuresDialog by mutableStateOf(false)

@Composable
fun FullScreenPanel(title: String, onClose: () -> Unit, content: @Composable () -> Unit) {
    Column(Modifier.fillMaxSize().background(C.Bg)) {
        TopBar(title, onBack = onClose)
        content()
    }
}

@Composable
fun SosSheet(onClose: () -> Unit) {
    val s = rememberLoader { Api.get(ADMIN, mapOf("action" to "sos")).optJSONArray("alerts").objects() }
    val run = rememberRunner()
    FullScreenPanel("SOS alerts", onClose) {
        LoadView(s) { alerts ->
            LazyColumn(contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                if (alerts.isEmpty()) item { EmptyBox(Icons.Filled.Shield, "No SOS. Good.") }
                items(alerts) { a ->
                    BjCard(pad = 14) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Column(Modifier.weight(1f)) {
                                Text((if (a.optBoolean("open")) "🚨 OPEN · " else "") + a.str("who"), fontWeight = FontWeight.ExtraBold, color = if (a.optBoolean("open")) C.Red else C.Ink)
                                Text(a.str("message") + " · " + a.str("ago"), color = C.Muted, fontSize = 12.sp)
                            }
                            if (a.optBoolean("open")) SoftButton("Resolve", icon = Icons.Filled.Done, tone = Tone(C.Green, C.GreenBg), busy = run.busy) {
                                run.run("Resolved.") { Api.post("$ADMIN?action=sos_resolve", mapOf("id" to a.optInt("id"), "note" to "Handled in app")); s.load(quiet = true) }
                            }
                        }
                    }
                }
            }
        }
    }
}

@Composable
fun CustomersSheet(onClose: () -> Unit) {
    var q by remember { mutableStateOf("") }
    val c = rememberLoader(q) { Api.get(ADMIN, mapOf("action" to "customers", "q" to q)).optJSONArray("customers").objects() }
    val run = rememberRunner()
    FullScreenPanel("Customers", onClose) {
        Column(Modifier.padding(horizontal = 16.dp)) { Field(q, { q = it }, "Search: name, phone, email", icon = Icons.Filled.Search) }
        LoadView(c) { list ->
            LazyColumn(contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                items(list) { u ->
                    BjCard(pad = 14) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Column(Modifier.weight(1f)) {
                                Text(u.str("name"), fontWeight = FontWeight.ExtraBold, color = C.Ink)
                                Text("${u.str("phone")} · ${u.optInt("orders")} orders", color = C.Muted, fontSize = 12.sp)
                            }
                            val blocked = u.str("status") == "blocked"
                            SoftButton(if (blocked) "Unblock" else "Block", icon = if (blocked) Icons.Filled.LockOpen else Icons.Filled.Block,
                                tone = if (blocked) Tone(C.Green, C.GreenBg) else Tone(C.Red, C.RedBg), busy = run.busy) {
                                run.run("Done.") { Api.post("$ADMIN?action=customer_action", mapOf("id" to u.optInt("id"), "do" to if (blocked) "unblock" else "block")); c.load(quiet = true) }
                            }
                        }
                    }
                }
            }
        }
    }
}

@Composable
fun PaymentsSheet(onClose: () -> Unit) {
    val p = rememberLoader { Api.get(ADMIN, mapOf("action" to "payments")).optJSONArray("payments").objects() }
    val run = rememberRunner()
    var pick by remember { mutableStateOf<JSONObject?>(null) }
    FullScreenPanel("Fee payments", onClose) {
        LoadView(p) { list ->
            LazyColumn(contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(10.dp)) {
                if (list.isEmpty()) item { EmptyBox(Icons.Filled.Payments, "No payments yet") }
                items(list) { x ->
                    BjCard(pad = 14) {
                        ListRow("${x.str("name")} · ${money(x.optDouble("amount"))}", "${x.str("method")} ${x.str("reference")} · ${x.str("ago")}", Icons.Filled.Payments,
                            if (x.str("status") == "approved") Tone(C.Green, C.GreenBg) else Tone(C.Amber, C.AmberBg), trailing = { StatusChip(x.str("status"), x.str("status")) })
                        if (x.str("status") == "pending") Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                            SoftButton("Approve", Modifier.weight(1f), Icons.Filled.Check, Tone(C.Green, C.GreenBg), run.busy) {
                                run.run("Payment approved.") { Api.post("$ADMIN?action=payment_action", mapOf("id" to x.optInt("id"), "do" to "approve")); p.load(quiet = true) }
                            }
                            SoftButton("Reject", Modifier.weight(1f), Icons.Filled.Close, Tone(C.Red, C.RedBg), run.busy) { pick = x }
                        }
                    }
                }
            }
        }
    }
    pick?.let { x ->
        AskDialog("Reject payment", "Reason", "Reject", onDismiss = { pick = null }) { note ->
            pick = null
            run.run("Payment rejected.") { Api.post("$ADMIN?action=payment_action", mapOf("id" to x.optInt("id"), "do" to "reject", "note" to note)); p.load(quiet = true) }
        }
    }
}

@Composable
fun FeaturesSheet(onClose: () -> Unit) {
    val f = rememberLoader { Api.get(ADMIN, mapOf("action" to "features")).optJSONArray("groups").objects() }
    val run = rememberRunner()
    FullScreenPanel("App features", onClose) {
        LoadView(f) { groups ->
            LazyColumn(contentPadding = PaddingValues(16.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                items(groups) { g ->
                    val items = g.optJSONArray("items").objects()
                    val onCount = items.count { it.optBoolean("on") }
                    BjCard(pad = 14) {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Column(Modifier.weight(1f)) {
                                Text(g.str("title"), fontWeight = FontWeight.ExtraBold, color = C.Ink, fontSize = 16.sp)
                                Text(g.str("description"), color = C.Muted, fontSize = 12.sp)
                                Text("$onCount of ${items.size} on", color = C.Indigo, fontWeight = FontWeight.Bold, fontSize = 12.sp, modifier = Modifier.padding(top = 2.dp))
                            }
                            Switch(checked = onCount == items.size && items.isNotEmpty(), enabled = !run.busy,
                                onCheckedChange = { want -> run.run("Group updated.") { Api.post("$ADMIN?action=feature", mapOf("group" to g.str("key"), "on" to if (want) 1 else 0)); f.load(quiet = true) } },
                                colors = SwitchDefaults.colors(checkedTrackColor = C.Brand, checkedThumbColor = C.Ink))
                        }
                        HorizontalDivider(color = C.Line, modifier = Modifier.padding(vertical = 8.dp))
                        items.forEach { it2 ->
                            Row(Modifier.fillMaxWidth().padding(vertical = 4.dp), verticalAlignment = Alignment.CenterVertically) {
                                Column(Modifier.weight(1f)) {
                                    Text(it2.str("title"), fontWeight = FontWeight.Bold, color = C.Ink, fontSize = 14.sp)
                                    if (it2.optBoolean("needs_keys")) Text("Needs API keys in the website admin", color = C.Amber, fontSize = 11.sp)
                                }
                                Switch(checked = it2.optBoolean("on"), enabled = !run.busy,
                                    onCheckedChange = { want -> run.run(null) { Api.post("$ADMIN?action=feature", mapOf("key" to it2.str("key"), "on" to if (want) 1 else 0)); f.load(quiet = true) } },
                                    colors = SwitchDefaults.colors(checkedTrackColor = C.Brand, checkedThumbColor = C.Ink))
                            }
                        }
                    }
                }
            }
        }
    }
}
