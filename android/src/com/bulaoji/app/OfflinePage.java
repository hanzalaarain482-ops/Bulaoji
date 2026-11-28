package com.bulaoji.app;

import android.text.TextUtils;

final class OfflinePage {
    private OfflinePage() {}

    static String html(String retryUrl) {
        String u = TextUtils.htmlEncode(retryUrl);
        return "<!doctype html><html><head><meta name=viewport content='width=device-width,initial-scale=1'>"
                + "<style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#1e1b4b;color:#fff;font-family:sans-serif;text-align:center}"
                + "a{display:inline-block;margin-top:20px;background:#facc15;color:#1e1b4b;padding:14px 28px;border-radius:16px;font-weight:800;text-decoration:none}</style></head>"
                + "<body><div><div style='font-size:56px'>&#x26A1;</div><h2>Internet nahi mil raha</h2>"
                + "<p style='color:#cbd5e1'>Connection check karein aur dobara koshish karein.</p>"
                + "<a href='" + u + "'>Dobara try karein</a></div></body></html>";
    }
}
