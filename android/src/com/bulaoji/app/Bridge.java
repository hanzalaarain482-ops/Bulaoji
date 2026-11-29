package com.bulaoji.app;

import android.os.Handler;
import android.os.Looper;
import android.webkit.JavascriptInterface;

/** JavaScript <-> Android bridge, exposed to the BulaoJi site as window.BulaoJiApp. */
public class Bridge {
    /**
     * Injected into every BulaoJi page (safe to run more than once):
     * - a Notification polyfill so the site's alerts become real Android notifications,
     * - wraps BJ.startTracking / BJ.stopTracking so live location keeps going in the background.
     */
    String shim() {
        return "(function(){\n"
            + "var R=window.BulaoJiApp;if(!R||window.__bjShim)return;window.__bjShim=1;var K=" + org.json.JSONObject.quote(token) + ";\n"
            + "var A={notify:function(i,t,b,g,l,y){R.notify(K,i,t,b,g,l||'',y||'')},notifPermission:function(){return R.notifPermission(K)},"
            + "requestNotif:function(){R.requestNotif(K)},startTracking:function(b,c){R.startTracking(K,b,c)},stopTracking:function(){R.stopTracking(K)},"
            + "session:function(c,r,u,o){R.session(K,c,r,u,o)},sound:function(k){R.sound(K,k)}};\n"
            + "var seq=0,live={};\n"
            + "function N(title,o){o=o||{};var id='n'+(++seq)+'_'+Date.now();this.onclick=null;this.title=title;this.body=o.body||'';live[id]=this;\n"
            + " try{A.notify(id,String(title||''),String(o.body||''),String(o.tag||''))}catch(e){}\n"
            + " this.close=function(){delete live[id]};}\n"
            + "Object.defineProperty(N,'permission',{get:function(){try{return A.notifPermission()}catch(e){return 'default'}}});\n"
            + "N.requestPermission=function(cb){return new Promise(function(res){window.__bjPermCb=function(p){window.__bjPermCb=null;if(cb)try{cb(p)}catch(e){}res(p)};try{A.requestNotif()}catch(e){res('denied')}})};\n"
            + "window.Notification=N;window.__bjSession=function(c,r,u,o){A.session(c,r,u,o)};\n"
            + "window.__bjNotifClick=function(id){var n=live[id];if(n&&typeof n.onclick==='function'){try{n.onclick({})}catch(e){}}};\n"
            + "function csrf(){return String((window.BJ_CFG||{}).csrf||'')}\n"
            + "function wrapStart(f){return function(b){try{A.startTracking(String(b||''),csrf())}catch(e){}return f.apply(this,arguments)}}\n"
            + "function wrapStop(f){return function(){try{A.stopTracking()}catch(e){}return f.apply(this,arguments)}}\n"
            + "function hook(o){if(!o||o.__bjHooked)return;o.__bjHooked=1;\n"
            + " if(typeof o.startTracking==='function'){o.startTracking=wrapStart(o.startTracking);o.stopTracking=wrapStop(o.stopTracking);return;}\n"
            + " var st,sp;\n"
            + " Object.defineProperty(o,'startTracking',{configurable:true,enumerable:true,get:function(){return st},set:function(f){st=wrapStart(f)}});\n"
            + " Object.defineProperty(o,'stopTracking',{configurable:true,enumerable:true,get:function(){return sp},set:function(f){sp=wrapStop(f)}});}\n"
            + "if(window.BJ){hook(window.BJ)}else{var bj;try{Object.defineProperty(window,'BJ',{configurable:true,get:function(){return bj},set:function(v){bj=v;hook(v)}})}catch(e){}}\n"
            // Order sounds + order-aware notifications. The site's poller calls BJ.ding() and BJ.systemNotify() for each new
            // notification and then BJ.onPoll handlers with the whole result, which carries each notification's type.
            + "window.__bjOrders=function(){var B=window.BJ;if(!B||B.__bjOrd||typeof B.systemNotify!=='function'||!B.onPoll)return;B.__bjOrd=1;\n"
            + " var pend=[],ding=0,sn=B.systemNotify,od=B.ding,OT={request:1,offer:1,booking:1};\n"
            + " B.systemNotify=function(t,b,l,g){if(!/^n\\d+$/.test(g||''))return sn.apply(this,arguments);pend.push([t,b,l,g])};\n"
            + " B.ding=function(){ding=1};\n"
            + " B.onPoll.unshift(function(r){var ty={},ord=0;(r.items||[]).forEach(function(n){ty['n'+n.id]=n.type;if(OT[n.type])ord=1});\n"
            + "  if(ding){ding=0;if(!document.hidden){try{A.sound(ord?'order':'ding')}catch(e){if(od)od()}}}\n"
            + "  var p=pend;pend=[];if(Notification.permission!=='granted'||!document.hidden)return;\n"
            + "  p.forEach(function(x){try{A.notify('p'+x[3],String(x[0]||''),String(x[1]||''),x[3],String(x[2]||''),String(ty[x[3]]||''))}catch(e){}})});\n"
            + "};window.__bjOrders();\n"
            + "})();";
    }

    /** Run after each page load: tells the app who is logged in and whether the technician is online. */
    static final String PAGE_STATE = "(function(){window.__bjOrders&&window.__bjOrders();var c=window.BJ_CFG;if(!c||!window.__bjSession)return;\n"
            + "var p=location.pathname,on='';\n"
            + "if(c.role==='technician'){if(/\\/technician\\/job\\.php$/.test(p))on='1';\n"
            + " var t=document.getElementById('toggle');if(t&&/\\/technician\\/(index\\.php)?$/.test(p))on=t.getAttribute('aria-checked')==='true'?'1':'0';}\n"
            + "try{window.__bjSession(String(c.csrf||''),String(c.role||''),String(c.uid||''),on)}catch(e){}})();";

    private final MainActivity activity;
    private final Handler ui = new Handler(Looper.getMainLooper());
    /** Random per-launch secret. Only the script the app injects into the BulaoJi main page knows it, so ads,
     *  map or other third-party frames that also see window.BulaoJiApp cannot use the bridge. */
    private final String token;

    Bridge(MainActivity activity) {
        this.activity = activity;
        byte[] b = new byte[24];
        new java.security.SecureRandom().nextBytes(b);
        StringBuilder sb = new StringBuilder();
        for (byte x : b) sb.append(String.format(java.util.Locale.US, "%02x", x & 0xff));
        token = sb.toString();
    }

    private boolean ok(String k) {
        return k != null && java.security.MessageDigest.isEqual(k.getBytes(), token.getBytes()) && activity.onOwnPage();
    }

    private static String cap(String s, int n) {
        if (s == null) return "";
        return s.length() > n ? s.substring(0, n) : s;
    }

    @JavascriptInterface
    public String role() {
        return BuildConfig.ROLE;
    }

    @JavascriptInterface
    public void notify(String k, String id, String title, String body, String tag, String link, String type) {
        if (!ok(k)) return;
        Notifier.showFromPage(activity.getApplicationContext(), cap(id, 80), cap(title, 200), cap(body, 1000), cap(tag, 40), cap(link, 500), cap(type, 20));
    }

    @JavascriptInterface
    public String notifPermission(String k) {
        if (!ok(k)) return "denied";
        return Notifier.hasPermission(activity) ? "granted" : "default";
    }

    @JavascriptInterface
    public void sound(String k, final String kind) {
        if (!ok(k)) return;
        Sounds.play(activity, "order".equals(kind) ? R.raw.cha_ching : R.raw.ding,
                android.media.AudioAttributes.USAGE_NOTIFICATION);
    }

    @JavascriptInterface
    public void requestNotif(String k) {
        if (!ok(k)) return;
        ui.post(new Runnable() {
            @Override
            public void run() {
                activity.requestNotificationPermission();
            }
        });
    }

    @JavascriptInterface
    public void startTracking(String k, final String bookingId, final String csrf) {
        if (!ok(k)) return;
        ui.post(new Runnable() {
            @Override
            public void run() {
                activity.startTracking(cap(bookingId, 20), cap(csrf, 200));
            }
        });
    }

    @JavascriptInterface
    public void stopTracking(String k) {
        if (!ok(k)) return;
        ui.post(new Runnable() {
            @Override
            public void run() {
                activity.stopTracking();
            }
        });
    }

    @JavascriptInterface
    public void session(String k, final String csrf, final String role, String uid, final String online) {
        if (!ok(k)) return;
        LiveService.updateCsrf(activity.getApplicationContext(), cap(csrf, 200));
        ui.post(new Runnable() {
            @Override
            public void run() {
                if (role != null && !role.isEmpty() && !BuildConfig.ROLE.equals(role)) {
                    activity.wrongRole(); // e.g. a technician session inside the customer app
                } else if (role == null || role.isEmpty()) {
                    activity.stopTracking(); // logged out
                } else if ("technician".equals(role) && "1".equals(online)) {
                    activity.startTracking("", csrf);
                } else if ("technician".equals(role) && "0".equals(online)) {
                    activity.stopTracking();
                }
            }
        });
    }
}
