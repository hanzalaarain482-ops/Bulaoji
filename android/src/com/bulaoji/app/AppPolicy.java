package com.bulaoji.app;

import android.net.Uri;

/** Keeps each app to its own role: the customer app never shows technician pages, and the Partner app never shows customer pages. */
final class AppPolicy {
    private AppPolicy() {}

    static boolean isTech() {
        return "technician".equals(BuildConfig.ROLE);
    }

    static String loginUrl() {
        return BuildConfig.BASE_URL + BuildConfig.START_PATH;
    }

    /** Path inside the site, without the leading slash: "technician/index.php", "login.php", "" for the home page. */
    private static String rel(Uri u) {
        String base = Uri.parse(BuildConfig.BASE_URL).getPath();
        String p = u.getPath() == null ? "/" : u.getPath();
        if (base != null && p.startsWith(base)) p = p.substring(base.length());
        while (p.startsWith("/")) p = p.substring(1);
        return p.toLowerCase(java.util.Locale.ROOT);
    }

    /** Pages of the other role (or admin). Opening one means a wrong session or link: log out and explain. */
    static boolean otherRoleArea(Uri u) {
        if (!MainActivity.isOwnUrl(u)) return false;
        String p = rel(u);
        return p.startsWith("admin/") || (isTech() ? p.startsWith("customer/") : p.startsWith("technician/"));
    }

    /** Returns null when the app may open this URL, otherwise the URL to open instead. */
    static String redirectFor(Uri u) {
        if (!MainActivity.isOwnUrl(u)) return null;
        String p = rel(u);
        String as = u.getQueryParameter("as");
        if (p.startsWith("admin/")) return loginUrl();
        if (p.startsWith("api/") || p.startsWith("assets/") || p.startsWith("uploads/")) return null;
        if (p.equals("login.php")) {
            return BuildConfig.ROLE.equals(as) ? null : loginUrl();
        }
        if (isTech()) {
            if (p.startsWith("technician/")) return null;
            if (p.equals("logout.php") || p.equals("call.php") || p.equals("chat.php") || p.equals("page.php")
                    || p.equals("contact.php") || p.equals("complaint.php") || p.equals("manifest.php")) return null;
            return loginUrl(); // website home, customer pages, customer sign-up, blog...
        }
        if (p.startsWith("technician/")) return loginUrl();
        return null;
    }

    /** Hides links to the other role (login tabs, sign-up links, footer links). */
    static String css() {
        if (isTech()) {
            return "a[href$='?as=customer'],a[href*='/customer/'],a[href*='admin/'],a[href$='/register.php']:not([href*='technician/']),"
                    + "a[href$='/index.php']:not([href*='technician/']){display:none!important}"
                    + ".grid:has(> a[href='?as=customer']){display:none!important}";
        }
        return "a[href$='?as=technician'],a[href*='technician/'],a[href*='admin/']{display:none!important}"
                + ".grid:has(> a[href='?as=technician']){display:none!important}";
    }

    static String cssJs() {
        return "(function(){try{var id='bj-app-css';if(document.getElementById(id))return;var s=document.createElement('style');s.id=id;s.textContent="
                + org.json.JSONObject.quote(css())
                + ";(document.head||document.documentElement).appendChild(s);"
                + "var g=document.querySelectorAll('a[href=\"?as=" + (isTech() ? "customer" : "technician") + "\"]');"
                + "for(var i=0;i<g.length;i++){var pa=g[i].parentNode;if(pa&&pa.classList&&pa.classList.contains('grid'))pa.style.display='none';}"
                + "}catch(e){}})();";
    }

    static String wrongRoleMessage() {
        return isTech()
                ? "Ye app sirf technicians (partners) ke liye hai. Customer ke liye \"BulaoJi\" app use karein."
                : "Ye app sirf customers ke liye hai. Technician ke liye \"BulaoJi Partner\" app use karein.";
    }
}
