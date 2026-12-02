package com.bulaoji.app

import androidx.compose.animation.AnimatedVisibility
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ArrowBack
import androidx.compose.material.icons.filled.*
import androidx.compose.material.icons.outlined.*
import androidx.compose.material3.*
import androidx.compose.runtime.*
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.text.input.VisualTransformation
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch
import java.text.NumberFormat
import java.util.Locale

// ---------------------------------------------------------------- colours and theme
object C {
    val Ink = Color(0xFF1E1B4B)
    val Ink2 = Color(0xFF312E81)
    val Indigo = Color(0xFF4338CA)
    val Brand = Color(0xFFFACC15)
    val BrandDark = Color(0xFFEAB308)
    val Bg = Color(0xFFF4F6FB)
    val Line = Color(0xFFE8ECF3)
    val Muted = Color(0xFF64748B)
    val Soft = Color(0xFF94A3B8)
    val Green = Color(0xFF059669)
    val GreenBg = Color(0xFFECFDF5)
    val Red = Color(0xFFE11D48)
    val RedBg = Color(0xFFFFF1F2)
    val Amber = Color(0xFFD97706)
    val AmberBg = Color(0xFFFFFBEB)
    val Blue = Color(0xFF2563EB)
    val BlueBg = Color(0xFFEFF6FF)
}

@Composable
fun BjTheme(content: @Composable () -> Unit) {
    MaterialTheme(
        colorScheme = lightColorScheme(
            primary = C.Ink, onPrimary = Color.White, secondary = C.Brand, onSecondary = C.Ink,
            background = C.Bg, surface = Color.White, onSurface = C.Ink, surfaceVariant = Color(0xFFF1F5F9),
            error = C.Red, outline = C.Line,
        ),
        typography = Typography(
            headlineSmall = MaterialTheme.typography.headlineSmall.copy(fontWeight = FontWeight.ExtraBold, color = C.Ink),
            titleLarge = MaterialTheme.typography.titleLarge.copy(fontWeight = FontWeight.ExtraBold),
            titleMedium = MaterialTheme.typography.titleMedium.copy(fontWeight = FontWeight.Bold),
        ),
        content = content,
    )
}

// ---------------------------------------------------------------- tiny helpers
fun money(v: Double): String = "Rs " + NumberFormat.getIntegerInstance(Locale.US).format(Math.round(v))

/** Font Awesome names from the server ("fa-car") to Material icons. */
fun faIcon(name: String): ImageVector = when {
    name.contains("car-burst") || name.contains("tyre") -> Icons.Filled.TireRepair
    name.contains("car-battery") || name.contains("battery") -> Icons.Filled.BatteryChargingFull
    name.contains("motorcycle") || name.contains("bike") -> Icons.Filled.TwoWheeler
    name.contains("car") -> Icons.Filled.DirectionsCar
    name.contains("bolt") || name.contains("plug") -> Icons.Filled.ElectricalServices
    name.contains("wrench") || name.contains("faucet") -> Icons.Filled.Plumbing
    name.contains("snowflake") || name.contains("fan") -> Icons.Filled.AcUnit
    name.contains("broom") || name.contains("soap") -> Icons.Filled.CleaningServices
    name.contains("paint") -> Icons.Filled.FormatPaint
    name.contains("hammer") || name.contains("screwdriver") -> Icons.Filled.Handyman
    name.contains("key") || name.contains("lock") -> Icons.Filled.Key
    name.contains("tv") || name.contains("laptop") -> Icons.Filled.Tv
    name.contains("truck") -> Icons.Filled.LocalShipping
    else -> Icons.Filled.Build
}

data class Tone(val fg: Color, val bg: Color)

fun statusTone(s: String): Tone = when (s) {
    "completed", "approved", "active", "resolved" -> Tone(C.Green, C.GreenBg)
    "cancelled", "rejected", "blocked", "suspended", "expired" -> Tone(C.Red, C.RedBg)
    "searching", "pending", "booked", "review" -> Tone(C.Amber, C.AmberBg)
    else -> Tone(C.Blue, C.BlueBg)
}

/** Loads data with a suspend call; gives loading / error / data and a reload function. */
class Loader<T>(private val scope: kotlinx.coroutines.CoroutineScope, private val block: suspend () -> T) {
    var data by mutableStateOf<T?>(null)
    var error by mutableStateOf<String?>(null)
    var loading by mutableStateOf(false)
    fun load(quiet: Boolean = false) {
        scope.launch {
            if (!quiet) loading = true
            try { data = block(); error = null } catch (e: Exception) { if (!quiet || data == null) error = e.message ?: "Something went wrong." }
            loading = false
        }
    }
}

@Composable
fun <T> rememberLoader(vararg keys: Any?, poll: Long = 0, block: suspend () -> T): Loader<T> {
    val scope = rememberCoroutineScope()
    val l = remember(*keys) { Loader(scope, block) }
    LaunchedEffect(l) {
        l.load()
        if (poll > 0) while (true) { delay(poll); l.load(quiet = true) }
    }
    return l
}

/** Snackbar-like message shown at the bottom. */
object Toast {
    var text by mutableStateOf<String?>(null)
    var good by mutableStateOf(true)
    fun show(t: String, ok: Boolean = true) { text = t; good = ok }
}

@Composable
fun ToastHost() {
    val t = Toast.text
    LaunchedEffect(t) { if (t != null) { delay(3200); Toast.text = null } }
    Box(Modifier.fillMaxSize().padding(16.dp).navigationBarsPadding(), contentAlignment = Alignment.BottomCenter) {
        AnimatedVisibility(visible = t != null) {
            Surface(shape = RoundedCornerShape(16.dp), color = if (Toast.good) C.Ink else C.Red, shadowElevation = 8.dp, modifier = Modifier.padding(bottom = 72.dp)) {
                Row(Modifier.padding(horizontal = 16.dp, vertical = 12.dp), verticalAlignment = Alignment.CenterVertically) {
                    Icon(if (Toast.good) Icons.Filled.CheckCircle else Icons.Filled.Error, null, tint = if (Toast.good) C.Brand else Color.White, modifier = Modifier.size(20.dp))
                    Spacer(Modifier.width(10.dp))
                    Text(t ?: "", color = Color.White, fontWeight = FontWeight.SemiBold, fontSize = 14.sp)
                }
            }
        }
    }
}

/** Runs an action with a busy flag and shows the result as a toast. */
@Composable
fun rememberRunner(): Runner {
    val scope = rememberCoroutineScope()
    return remember { Runner(scope) }
}

class Runner(private val scope: kotlinx.coroutines.CoroutineScope) {
    var busy by mutableStateOf(false)
    fun run(okText: String? = null, block: suspend () -> Unit) {
        if (busy) return
        scope.launch {
            busy = true
            try { block(); if (okText != null) Toast.show(okText) } catch (e: Exception) { Toast.show(e.message ?: "Something went wrong.", false) }
            busy = false
        }
    }
}

// ---------------------------------------------------------------- building blocks
@Composable
fun TopBar(title: String, sub: String? = null, onBack: (() -> Unit)? = null, actions: @Composable RowScope.() -> Unit = {}) {
    Surface(color = Color.White, shadowElevation = 1.dp) {
        Row(Modifier.fillMaxWidth().statusBarsPadding().height(60.dp).padding(horizontal = 8.dp), verticalAlignment = Alignment.CenterVertically) {
            if (onBack != null) {
                IconButton(onClick = onBack) { Icon(Icons.AutoMirrored.Filled.ArrowBack, "Back", tint = C.Ink) }
            } else Spacer(Modifier.width(12.dp))
            Column(Modifier.weight(1f)) {
                Text(title, fontWeight = FontWeight.ExtraBold, fontSize = 19.sp, color = C.Ink, maxLines = 1, overflow = TextOverflow.Ellipsis)
                if (sub != null) Text(sub, fontSize = 12.sp, color = C.Muted, maxLines = 1)
            }
            actions()
        }
    }
}

@Composable
fun HeroHeader(title: String, sub: String, content: @Composable ColumnScope.() -> Unit = {}) {
    Column(
        Modifier.fillMaxWidth()
            .background(Brush.linearGradient(listOf(C.Ink, C.Ink2, C.Indigo)))
            .statusBarsPadding().padding(horizontal = 20.dp).padding(top = 18.dp, bottom = 22.dp),
    ) {
        Text(sub, color = Color(0xFFC7D2FE), fontSize = 13.sp)
        Text(title, color = Color.White, fontSize = 24.sp, fontWeight = FontWeight.ExtraBold)
        content()
    }
}

@Composable
fun BjCard(modifier: Modifier = Modifier, onClick: (() -> Unit)? = null, pad: Int = 16, content: @Composable ColumnScope.() -> Unit) {
    val m = modifier.fillMaxWidth()
    if (onClick != null) {
        Card(onClick = onClick, modifier = m, shape = RoundedCornerShape(20.dp), colors = CardDefaults.cardColors(containerColor = Color.White),
            border = BorderStroke(1.dp, C.Line), elevation = CardDefaults.cardElevation(0.dp)) { Column(Modifier.padding(pad.dp), content = content) }
    } else {
        Card(modifier = m, shape = RoundedCornerShape(20.dp), colors = CardDefaults.cardColors(containerColor = Color.White),
            border = BorderStroke(1.dp, C.Line), elevation = CardDefaults.cardElevation(0.dp)) { Column(Modifier.padding(pad.dp), content = content) }
    }
}

@Composable
fun SectionTitle(t: String, action: String? = null, onAction: (() -> Unit)? = null) {
    Row(Modifier.fillMaxWidth().padding(top = 18.dp, bottom = 8.dp), verticalAlignment = Alignment.CenterVertically) {
        Text(t, fontWeight = FontWeight.ExtraBold, fontSize = 17.sp, color = C.Ink, modifier = Modifier.weight(1f))
        if (action != null && onAction != null) Text(action, color = C.Indigo, fontWeight = FontWeight.Bold, fontSize = 14.sp, modifier = Modifier.clickable { onAction() }.padding(4.dp))
    }
}

@Composable
fun PrimaryButton(text: String, modifier: Modifier = Modifier, busy: Boolean = false, enabled: Boolean = true, icon: ImageVector? = null, dark: Boolean = false, onClick: () -> Unit) {
    Button(
        onClick = onClick, enabled = enabled && !busy, modifier = modifier.fillMaxWidth().height(54.dp), shape = RoundedCornerShape(16.dp),
        colors = ButtonDefaults.buttonColors(containerColor = if (dark) C.Ink else C.Brand, contentColor = if (dark) Color.White else C.Ink,
            disabledContainerColor = Color(0xFFE2E8F0), disabledContentColor = C.Soft),
    ) {
        if (busy) CircularProgressIndicator(Modifier.size(22.dp), strokeWidth = 2.5.dp, color = if (dark) Color.White else C.Ink)
        else {
            if (icon != null) { Icon(icon, null, Modifier.size(20.dp)); Spacer(Modifier.width(8.dp)) }
            Text(text, fontWeight = FontWeight.ExtraBold, fontSize = 16.sp)
        }
    }
}

@Composable
fun SoftButton(text: String, modifier: Modifier = Modifier, icon: ImageVector? = null, tone: Tone = Tone(C.Ink, Color(0xFFF1F5F9)), busy: Boolean = false, onClick: () -> Unit) {
    Button(onClick = onClick, enabled = !busy, modifier = modifier.height(48.dp), shape = RoundedCornerShape(14.dp),
        colors = ButtonDefaults.buttonColors(containerColor = tone.bg, contentColor = tone.fg), contentPadding = PaddingValues(horizontal = 14.dp)) {
        if (icon != null) { Icon(icon, null, Modifier.size(18.dp)); Spacer(Modifier.width(6.dp)) }
        Text(text, fontWeight = FontWeight.Bold, fontSize = 14.sp, maxLines = 1)
    }
}

@Composable
fun Field(
    value: String, onChange: (String) -> Unit, label: String, modifier: Modifier = Modifier, icon: ImageVector? = null,
    keyboard: KeyboardType = KeyboardType.Text, password: Boolean = false, lines: Int = 1, placeholder: String? = null,
) {
    var show by remember { mutableStateOf(false) }
    OutlinedTextField(
        value = value, onValueChange = onChange, label = { Text(label) }, modifier = modifier.fillMaxWidth(),
        leadingIcon = icon?.let { { Icon(it, null, tint = C.Soft) } },
        trailingIcon = if (password) { { IconButton(onClick = { show = !show }) { Icon(if (show) Icons.Filled.VisibilityOff else Icons.Filled.Visibility, null, tint = C.Soft) } } } else null,
        visualTransformation = if (password && !show) PasswordVisualTransformation() else VisualTransformation.None,
        keyboardOptions = KeyboardOptions(keyboardType = if (password) KeyboardType.Password else keyboard),
        singleLine = lines == 1, minLines = lines, shape = RoundedCornerShape(16.dp),
        placeholder = placeholder?.let { { Text(it, color = C.Soft) } },
        colors = OutlinedTextFieldDefaults.colors(focusedBorderColor = C.Ink, unfocusedBorderColor = C.Line, focusedContainerColor = Color.White, unfocusedContainerColor = Color.White),
    )
}

@Composable
fun Chip(text: String, tone: Tone, icon: ImageVector? = null) {
    Row(Modifier.clip(RoundedCornerShape(50)).background(tone.bg).padding(horizontal = 10.dp, vertical = 4.dp), verticalAlignment = Alignment.CenterVertically) {
        if (icon != null) { Icon(icon, null, tint = tone.fg, modifier = Modifier.size(14.dp)); Spacer(Modifier.width(4.dp)) }
        Text(text, color = tone.fg, fontWeight = FontWeight.Bold, fontSize = 12.sp, maxLines = 1)
    }
}

@Composable
fun StatusChip(status: String, label: String) = Chip(label, statusTone(status))

@Composable
fun IconBubble(icon: ImageVector, tone: Tone = Tone(C.Indigo, Color(0xFFEEF2FF)), size: Int = 44) {
    Box(Modifier.size(size.dp).clip(RoundedCornerShape((size / 3).dp)).background(tone.bg), contentAlignment = Alignment.Center) {
        Icon(icon, null, tint = tone.fg, modifier = Modifier.size((size / 2).dp))
    }
}

@Composable
fun Avatar(name: String, size: Int = 44, bg: Color = C.Brand) {
    Box(Modifier.size(size.dp).clip(CircleShape).background(bg), contentAlignment = Alignment.Center) {
        Text(name.trim().take(1).uppercase(), fontWeight = FontWeight.ExtraBold, color = C.Ink, fontSize = (size / 2.4).sp)
    }
}

@Composable
fun LoadingBox(modifier: Modifier = Modifier) {
    Box(modifier.fillMaxWidth().padding(40.dp), contentAlignment = Alignment.Center) { CircularProgressIndicator(color = C.Ink, strokeWidth = 3.dp) }
}

@Composable
fun ErrorBox(msg: String, onRetry: () -> Unit) {
    Column(Modifier.fillMaxWidth().padding(28.dp), horizontalAlignment = Alignment.CenterHorizontally) {
        IconBubble(Icons.Filled.WifiOff, Tone(C.Red, C.RedBg), 56)
        Spacer(Modifier.height(12.dp))
        Text(msg, color = C.Ink, fontWeight = FontWeight.SemiBold)
        Spacer(Modifier.height(12.dp))
        SoftButton("Try again", icon = Icons.Filled.Refresh, onClick = onRetry)
    }
}

@Composable
fun EmptyBox(icon: ImageVector, text: String, sub: String? = null) {
    Column(Modifier.fillMaxWidth().padding(vertical = 36.dp, horizontal = 24.dp), horizontalAlignment = Alignment.CenterHorizontally) {
        IconBubble(icon, Tone(C.Soft, Color(0xFFF1F5F9)), 64)
        Spacer(Modifier.height(12.dp))
        Text(text, fontWeight = FontWeight.Bold, color = C.Ink)
        if (sub != null) Text(sub, color = C.Muted, fontSize = 13.sp, modifier = Modifier.padding(top = 4.dp))
    }
}

@Composable
fun <T> LoadView(l: Loader<T>, content: @Composable (T) -> Unit) {
    val d = l.data
    when {
        d != null -> content(d)
        l.error != null -> ErrorBox(l.error!!) { l.load() }
        else -> LoadingBox()
    }
}

@Composable
fun InfoRow(label: String, value: String, icon: ImageVector? = null) {
    Row(Modifier.fillMaxWidth().padding(vertical = 7.dp), verticalAlignment = Alignment.CenterVertically) {
        if (icon != null) { Icon(icon, null, tint = C.Soft, modifier = Modifier.size(18.dp)); Spacer(Modifier.width(10.dp)) }
        Text(label, color = C.Muted, fontSize = 14.sp, modifier = Modifier.weight(1f))
        Text(value, color = C.Ink, fontWeight = FontWeight.Bold, fontSize = 14.sp)
    }
}

@Composable
fun ListRow(title: String, sub: String? = null, icon: ImageVector? = null, tone: Tone = Tone(C.Indigo, Color(0xFFEEF2FF)), trailing: @Composable (() -> Unit)? = null, onClick: (() -> Unit)? = null) {
    Row(
        Modifier.fillMaxWidth().clip(RoundedCornerShape(14.dp)).then(if (onClick != null) Modifier.clickable { onClick() } else Modifier).padding(vertical = 10.dp, horizontal = 4.dp),
        verticalAlignment = Alignment.CenterVertically,
    ) {
        if (icon != null) { IconBubble(icon, tone, 42); Spacer(Modifier.width(12.dp)) }
        Column(Modifier.weight(1f)) {
            Text(title, fontWeight = FontWeight.Bold, color = C.Ink, fontSize = 15.sp, maxLines = 2, overflow = TextOverflow.Ellipsis)
            if (!sub.isNullOrBlank()) Text(sub, color = C.Muted, fontSize = 13.sp, maxLines = 2, overflow = TextOverflow.Ellipsis)
        }
        if (trailing != null) { Spacer(Modifier.width(8.dp)); trailing() }
        else if (onClick != null) Icon(Icons.Filled.ChevronRight, null, tint = C.Soft)
    }
}

data class Tab(val key: String, val label: String, val icon: ImageVector, val badge: Int = 0)

@Composable
fun BottomTabs(tabs: List<Tab>, current: String, onPick: (String) -> Unit) {
    NavigationBar(containerColor = Color.White, tonalElevation = 0.dp, modifier = Modifier.background(Color.White)) {
        tabs.forEach { t ->
            NavigationBarItem(
                selected = t.key == current, onClick = { onPick(t.key) },
                icon = { BadgedBox(badge = { if (t.badge > 0) Badge(containerColor = C.Red) { Text("${t.badge}") } }) { Icon(t.icon, t.label) } },
                label = { Text(t.label, fontWeight = FontWeight.Bold, fontSize = 11.sp) },
                colors = NavigationBarItemDefaults.colors(selectedIconColor = C.Ink, selectedTextColor = C.Ink, indicatorColor = C.Brand, unselectedIconColor = C.Soft, unselectedTextColor = C.Soft),
            )
        }
    }
}

/** Simple text-entry dialog (reason, note, price ...). */
@Composable
fun AskDialog(title: String, label: String, confirm: String, keyboard: KeyboardType = KeyboardType.Text, initial: String = "", required: Boolean = false, onDismiss: () -> Unit, onOk: (String) -> Unit) {
    var v by remember { mutableStateOf(initial) }
    AlertDialog(
        onDismissRequest = onDismiss, containerColor = Color.White, shape = RoundedCornerShape(24.dp),
        title = { Text(title, fontWeight = FontWeight.ExtraBold, color = C.Ink) },
        text = { Field(v, { v = it }, label, keyboard = keyboard) },
        confirmButton = { TextButton(onClick = { onOk(v.trim()) }, enabled = !required || v.isNotBlank()) { Text(confirm, fontWeight = FontWeight.ExtraBold, color = C.Ink) } },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Cancel", color = C.Muted) } },
    )
}

@Composable
fun ConfirmDialog(title: String, text: String, confirm: String, danger: Boolean = false, onDismiss: () -> Unit, onOk: () -> Unit) {
    AlertDialog(
        onDismissRequest = onDismiss, containerColor = Color.White, shape = RoundedCornerShape(24.dp),
        title = { Text(title, fontWeight = FontWeight.ExtraBold, color = C.Ink) }, text = { Text(text, color = C.Muted) },
        confirmButton = { TextButton(onClick = onOk) { Text(confirm, fontWeight = FontWeight.ExtraBold, color = if (danger) C.Red else C.Ink) } },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Cancel", color = C.Muted) } },
    )
}

@Composable
fun FilterChips(options: List<Pair<String, String>>, current: String, onPick: (String) -> Unit) {
    Row(Modifier.fillMaxWidth().horizontalScrollCompat().padding(vertical = 4.dp), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
        options.forEach { (k, l) ->
            val on = k == current
            Surface(onClick = { onPick(k) }, shape = RoundedCornerShape(50), color = if (on) C.Ink else Color.White, border = if (on) null else BorderStroke(1.dp, C.Line)) {
                Text(l, color = if (on) Color.White else C.Ink, fontWeight = FontWeight.Bold, fontSize = 13.sp, modifier = Modifier.padding(horizontal = 14.dp, vertical = 8.dp))
            }
        }
    }
}

@Composable
fun Modifier.horizontalScrollCompat(): Modifier = this.horizontalScroll(rememberScrollState())
