package com.bulaoji.app

import android.content.Context
import android.content.SharedPreferences
import android.net.Uri
import android.os.Build
import android.provider.OpenableColumns
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import org.json.JSONArray
import org.json.JSONObject
import java.io.ByteArrayOutputStream
import java.io.DataOutputStream
import java.net.HttpURLConnection
import java.net.URL
import java.net.URLEncoder
import java.security.SecureRandom
import java.util.UUID

class ApiError(message: String, val code: Int = 0) : Exception(message)

/** A file picked by the user, sent as multipart. */
class FilePart(val field: String, val uri: Uri)

/**
 * Talks to the BulaoJi server. Every request carries "X-BJ-Token": the login token, or a random
 * per-install guest token before login (the server then treats the request as coming from the app).
 */
object Api {
    private lateinit var prefs: SharedPreferences
    private lateinit var appContext: Context
    val base: String get() = BuildConfig.BASE_URL.trimEnd('/') + "/"

    /** Called when the server says the login is no longer valid. */
    var onLoggedOut: (() -> Unit)? = null

    fun init(ctx: Context) {
        appContext = ctx.applicationContext
        prefs = ctx.getSharedPreferences("bj", Context.MODE_PRIVATE)
        if (prefs.getString("guest", null) == null) {
            val b = ByteArray(36); SecureRandom().nextBytes(b)
            prefs.edit().putString("guest", android.util.Base64.encodeToString(b, android.util.Base64.URL_SAFE or android.util.Base64.NO_WRAP or android.util.Base64.NO_PADDING)).apply()
        }
    }

    var token: String?
        get() = prefs.getString("token", null)
        set(v) { prefs.edit().apply { if (v == null) remove("token") else putString("token", v) }.apply() }

    var userName: String
        get() = prefs.getString("name", "") ?: ""
        set(v) { prefs.edit().putString("name", v).apply() }

    fun pref(key: String, def: String = ""): String = prefs.getString(key, def) ?: def
    fun setPref(key: String, v: String) { prefs.edit().putString(key, v).apply() }

    val authHeader: String get() = token ?: prefs.getString("guest", "") ?: ""
    val device: String get() = "${Build.MANUFACTURER} ${Build.MODEL}".take(100)
    private val agent = "BulaoJiApp/${BuildConfig.VERSION_NAME} (native; ${BuildConfig.ROLE}; Android ${Build.VERSION.RELEASE})"

    fun url(path: String, params: Map<String, Any?> = emptyMap()): String {
        val q = params.filterValues { it != null }.entries.joinToString("&") { enc(it.key) + "=" + enc(it.value.toString()) }
        return base + path + if (q.isEmpty()) "" else (if (path.contains('?')) "&" else "?") + q
    }

    private fun enc(s: String) = URLEncoder.encode(s, "UTF-8")

    suspend fun get(path: String, params: Map<String, Any?> = emptyMap()): JSONObject = request("GET", url(path, params), null, null)

    suspend fun post(path: String, params: Map<String, Any?> = emptyMap(), files: List<FilePart> = emptyList()): JSONObject {
        return if (files.isEmpty()) {
            val body = params.filterValues { it != null }.entries.joinToString("&") { enc(it.key) + "=" + enc(it.value.toString()) }
            request("POST", url(path), body.toByteArray(), "application/x-www-form-urlencoded")
        } else {
            val boundary = "----bj" + UUID.randomUUID().toString().replace("-", "")
            val out = ByteArrayOutputStream()
            val w = DataOutputStream(out)
            params.filterValues { it != null }.forEach { (k, v) ->
                w.writeBytes("--$boundary\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n")
                w.write(v.toString().toByteArray()); w.writeBytes("\r\n")
            }
            for (f in files) {
                val cr = appContext.contentResolver
                val type = cr.getType(f.uri) ?: "image/jpeg"
                var name = "file"
                cr.query(f.uri, arrayOf(OpenableColumns.DISPLAY_NAME), null, null, null)?.use { c -> if (c.moveToFirst()) name = c.getString(0) ?: name }
                if (!name.contains('.')) name += when { type.contains("png") -> ".png"; type.contains("pdf") -> ".pdf"; type.contains("webp") -> ".webp"; else -> ".jpg" }
                val bytes = cr.openInputStream(f.uri)?.use { it.readBytes() } ?: throw ApiError("Could not read the file.")
                w.writeBytes("--$boundary\r\nContent-Disposition: form-data; name=\"${f.field}\"; filename=\"${name.replace("\"", "")}\"\r\nContent-Type: $type\r\n\r\n")
                w.write(bytes); w.writeBytes("\r\n")
            }
            w.writeBytes("--$boundary--\r\n"); w.flush()
            request("POST", url(path), out.toByteArray(), "multipart/form-data; boundary=$boundary")
        }
    }

    private suspend fun request(method: String, u: String, body: ByteArray?, type: String?): JSONObject = withContext(Dispatchers.IO) {
        val c = try { URL(u).openConnection() as HttpURLConnection } catch (e: Exception) { throw ApiError("No internet connection.") }
        try {
            c.requestMethod = method
            c.connectTimeout = 15000
            c.readTimeout = 30000
            c.instanceFollowRedirects = false
            c.setRequestProperty("X-BJ-Token", authHeader)
            c.setRequestProperty("User-Agent", agent)
            c.setRequestProperty("Accept", "application/json")
            if (body != null) {
                c.doOutput = true
                c.setRequestProperty("Content-Type", type)
                c.setFixedLengthStreamingMode(body.size)
                c.outputStream.use { it.write(body) }
            }
            val code = try { c.responseCode } catch (e: Exception) { throw ApiError("No internet connection. Please try again.") }
            val text = (if (code >= 400) c.errorStream else c.inputStream)?.bufferedReader()?.use { it.readText() } ?: ""
            val json = try { JSONObject(text) } catch (e: Exception) {
                throw ApiError(if (code >= 500) "Server problem. Please try again." else "Unexpected answer from the server ($code).", code)
            }
            if (code == 401 && token != null) {
                token = null
                onLoggedOut?.invoke()
            }
            if (!json.optBoolean("ok", false)) throw ApiError(json.optString("error").ifBlank { json.optString("message").ifBlank { "Something went wrong." } }, code)
            json
        } finally {
            c.disconnect()
        }
    }
}

fun JSONArray?.objects(): List<JSONObject> = if (this == null) emptyList() else (0 until length()).mapNotNull { optJSONObject(it) }
fun JSONArray?.strings(): List<String> = if (this == null) emptyList() else (0 until length()).map { optString(it) }
fun JSONObject.str(k: String): String = if (isNull(k)) "" else optString(k, "")
fun JSONObject.strOrNull(k: String): String? = if (!has(k) || isNull(k)) null else optString(k).ifBlank { null }
