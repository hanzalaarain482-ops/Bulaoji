package com.bulaoji.app

import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.*
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.*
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
import org.json.JSONObject

/** Config from the server (services, OTP on/off ...), cached for the session. */
object Cfg {
    var data by mutableStateOf<JSONObject?>(null)
    suspend fun load(): JSONObject {
        data?.let { return it }
        val r = Api.get("api/app.php", mapOf("action" to "config"))
        data = r
        return r
    }
}

/**
 * Login for the customer and partner apps: password, or a one-time code when OTP login is on.
 * role = "customer" or "technician".
 */
@Composable
fun LoginScreen(role: String, title: String, sub: String, signupText: String, onSignup: () -> Unit, onDone: (JSONObject) -> Unit) {
    val cfg = rememberLoader { Cfg.load() }
    var phone by remember { mutableStateOf(Api.pref("phone")) }
    var pw by remember { mutableStateOf("") }
    var otpMode by remember { mutableStateOf(false) }
    var code by remember { mutableStateOf("") }
    var sent by remember { mutableStateOf<String?>(null) }
    val run = rememberRunner()
    val ctx = LocalContext.current
    Column(Modifier.fillMaxSize().background(Color.White).verticalScroll(rememberScrollState())) {
        AuthHero(title, sub)
        Column(
            Modifier.offset(y = (-24).dp).clip(RoundedCornerShape(topStart = 28.dp, topEnd = 28.dp)).background(Color.White)
                .padding(horizontal = 22.dp).padding(top = 26.dp, bottom = 32.dp).navigationBarsPadding().imePadding(),
        ) {
            Text("Log in", fontSize = 22.sp, fontWeight = FontWeight.ExtraBold, color = C.Ink)
            Spacer(Modifier.height(14.dp))
            val otpOn = cfg.data?.optBoolean("otp_login") == true
            if (otpOn) {
                Row(Modifier.fillMaxWidth().clip(RoundedCornerShape(14.dp)).background(Color(0xFFF1F5F9)).padding(4.dp)) {
                    listOf(false to "Password", true to "Phone code").forEach { (m, l) ->
                        Box(Modifier.weight(1f).clip(RoundedCornerShape(11.dp)).background(if (otpMode == m) Color.White else Color.Transparent)
                            .clickable { otpMode = m }.padding(vertical = 10.dp), contentAlignment = Alignment.Center) {
                            Text(l, fontWeight = FontWeight.ExtraBold, color = if (otpMode == m) C.Ink else C.Muted, fontSize = 14.sp)
                        }
                    }
                }
                Spacer(Modifier.height(14.dp))
            }
            Field(phone, { phone = it.filter { c -> c.isDigit() || c == '+' }.take(14) }, "Mobile number", icon = Icons.Filled.PhoneAndroid, keyboard = KeyboardType.Phone, placeholder = "03XXXXXXXXX")
            Spacer(Modifier.height(12.dp))
            if (!otpMode) {
                Field(pw, { pw = it }, "Password", icon = Icons.Filled.Lock, password = true)
                Spacer(Modifier.height(20.dp))
                PrimaryButton("Log in", busy = run.busy, icon = Icons.Filled.Login) {
                    run.run {
                        val r = Api.post("api/app.php?action=login", mapOf("as" to role, "phone" to phone, "password" to pw, "device" to Api.device))
                        Api.setPref("phone", phone); onDone(r)
                    }
                }
            } else {
                if (sent == null) {
                    PrimaryButton("Send code", busy = run.busy, icon = Icons.Filled.Sms) {
                        run.run {
                            val r = Api.post("api/app.php?action=otp_send", mapOf("as" to role, "phone" to phone, "purpose" to "login"))
                            sent = r.str("message") + (r.strOrNull("test_code")?.let { "  Code: $it" } ?: "")
                        }
                    }
                } else {
                    Text(sent!!, color = C.Green, fontWeight = FontWeight.Bold, fontSize = 14.sp)
                    Spacer(Modifier.height(10.dp))
                    Field(code, { code = it.filter(Char::isDigit).take(6) }, "6 digit code", icon = Icons.Filled.Pin, keyboard = KeyboardType.NumberPassword)
                    Spacer(Modifier.height(16.dp))
                    PrimaryButton("Log in", busy = run.busy, icon = Icons.Filled.Login) {
                        run.run {
                            val r = Api.post("api/app.php?action=otp_login", mapOf("as" to role, "phone" to phone, "code" to code, "device" to Api.device))
                            Api.setPref("phone", phone); onDone(r)
                        }
                    }
                    TextButton(onClick = { sent = null; code = "" }, modifier = Modifier.align(Alignment.CenterHorizontally)) { Text("Send a new code", color = C.Muted) }
                }
            }
            Spacer(Modifier.height(22.dp))
            HorizontalDivider(color = C.Line)
            Spacer(Modifier.height(18.dp))
            Text(signupText, color = C.Muted, textAlign = TextAlign.Center, modifier = Modifier.fillMaxWidth())
            Spacer(Modifier.height(10.dp))
            PrimaryButton("Create account", dark = true, icon = Icons.Filled.PersonAdd, onClick = onSignup)
            Spacer(Modifier.height(18.dp))
            val support = cfg.data?.str("support_phone").orEmpty()
            if (support.isNotBlank()) Text("Forgot password? Call support: $support", color = C.Soft, fontSize = 13.sp, textAlign = TextAlign.Center,
                modifier = Modifier.fillMaxWidth().clickable { dial(ctx, support) })
        }
    }
}
