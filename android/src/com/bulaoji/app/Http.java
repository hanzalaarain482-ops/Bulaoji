package com.bulaoji.app;

import android.webkit.CookieManager;

import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.net.URLEncoder;
import java.nio.charset.StandardCharsets;
import java.util.Map;

/** Small POST helper that reuses the WebView's login cookie, so native calls act as the logged-in user. */
final class Http {
    private Http() {}

    /** GET; returns the body, or null on error / not logged in. Must not run on the main thread. */
    static String get(String path) {
        HttpURLConnection con = null;
        try {
            String url = BuildConfig.BASE_URL + path;
            con = (HttpURLConnection) new URL(url).openConnection();
            con.setConnectTimeout(15000);
            con.setReadTimeout(15000);
            con.setInstanceFollowRedirects(false);
            con.setRequestProperty("Accept", "application/json");
            con.setRequestProperty("User-Agent", "BulaoJiApp/" + BuildConfig.VERSION_NAME + " (" + BuildConfig.ROLE + ")");
            String cookies = CookieManager.getInstance().getCookie(url);
            if (cookies != null) con.setRequestProperty("Cookie", cookies);
            lastCode = con.getResponseCode();
            if (lastCode != 200) return null;
            try (InputStream is = con.getInputStream()) {
                java.io.ByteArrayOutputStream bo = new java.io.ByteArrayOutputStream();
                byte[] buf = new byte[4096];
                int n;
                while ((n = is.read(buf)) > 0) bo.write(buf, 0, n);
                return new String(bo.toByteArray(), StandardCharsets.UTF_8);
            }
        } catch (Exception e) {
            lastCode = 0;
            return null;
        } finally {
            if (con != null) con.disconnect();
        }
    }

    static volatile int lastCode;

    /** Returns the HTTP status (0 on network error). Must not run on the main thread. */
    static int post(String path, Map<String, String> form, String csrf) {
        HttpURLConnection con = null;
        try {
            String url = BuildConfig.BASE_URL + path;
            StringBuilder sb = new StringBuilder();
            for (Map.Entry<String, String> e : form.entrySet()) {
                if (sb.length() > 0) sb.append('&');
                sb.append(URLEncoder.encode(e.getKey(), "UTF-8")).append('=').append(URLEncoder.encode(e.getValue() == null ? "" : e.getValue(), "UTF-8"));
            }
            byte[] body = sb.toString().getBytes(StandardCharsets.UTF_8);
            con = (HttpURLConnection) new URL(url).openConnection();
            con.setConnectTimeout(15000);
            con.setReadTimeout(15000);
            con.setRequestMethod("POST");
            con.setDoOutput(true);
            con.setInstanceFollowRedirects(false);
            con.setRequestProperty("Content-Type", "application/x-www-form-urlencoded; charset=UTF-8");
            con.setRequestProperty("Accept", "application/json");
            con.setRequestProperty("X-CSRF-Token", csrf == null ? "" : csrf);
            con.setRequestProperty("User-Agent", "BulaoJiApp/" + BuildConfig.VERSION_NAME + " (" + BuildConfig.ROLE + ")");
            String cookies = CookieManager.getInstance().getCookie(url);
            if (cookies != null) con.setRequestProperty("Cookie", cookies);
            try (OutputStream os = con.getOutputStream()) {
                os.write(body);
            }
            int code = con.getResponseCode();
            try (InputStream is = code < 400 ? con.getInputStream() : con.getErrorStream()) {
                if (is != null) {
                    byte[] buf = new byte[1024];
                    //noinspection StatementWithEmptyBody
                    while (is.read(buf) > 0) { }
                }
            }
            return code;
        } catch (Exception e) {
            return 0;
        } finally {
            if (con != null) con.disconnect();
        }
    }
}
