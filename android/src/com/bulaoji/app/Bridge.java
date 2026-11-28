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
    static final String SHIM = "(function(){\n"
            + "var A=window.BulaoJiApp;if(!A||window.__bjShim)return;window.__bjShim=1;\n"
            + "var seq=0,live={};\n"
            + "function N(title,o){o=o||{};var id='n'+(++seq)+'_'+Date.now();this.onclick=null;this.title=title;this.body=o.body||'';live[id]=this;\n"
            + " try{A.notify(id,String(title||''),String(o.body||''),String(o.tag||''))}catch(e){}\n"
            + " this.close=function(){delete live[id]};}\n"
            + "Object.defineProperty(N,'permission',{get:function(){try{return A.notifPermission()}catch(e){return 'default'}}});\n"
            + "N.requestPermission=function(cb){return new Promise(function(res){window.__bjPermCb=function(p){window.__bjPermCb=null;if(cb)try{cb(p)}catch(e){}res(p)};try{A.requestNotif()}catch(e){res('denied')}})};\n"
            + "window.Notification=N;\n"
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
            + "})();";

    /** Run after each page load: tells the app who is logged in and whether the technician is online. */
    static final String PAGE_STATE = "(function(){var A=window.BulaoJiApp,c=window.BJ_CFG;if(!A||!c)return;\n"
            + "var p=location.pathname,on='';\n"
            + "if(c.role==='technician'){if(/\\/technician\\/job\\.php$/.test(p))on='1';\n"
            + " var t=document.getElementById('toggle');if(t&&/\\/technician\\/(index\\.php)?$/.test(p))on=t.getAttribute('aria-checked')==='true'?'1':'0';}\n"
            + "try{A.session(String(c.csrf||''),String(c.role||''),String(c.uid||''),on)}catch(e){}})();";

    private final MainActivity activity;
    private final Handler ui = new Handler(Looper.getMainLooper());

    Bridge(MainActivity activity) {
        this.activity = activity;
    }

    @JavascriptInterface
    public String role() {
        return BuildConfig.ROLE;
    }

    @JavascriptInterface
    public void notify(String id, String title, String body, String tag) {
        Notifier.showFromPage(activity.getApplicationContext(), id, title, body, tag);
    }

    @JavascriptInterface
    public String notifPermission() {
        return Notifier.hasPermission(activity) ? "granted" : "default";
    }

    @JavascriptInterface
    public void requestNotif() {
        ui.post(new Runnable() {
            @Override
            public void run() {
                activity.requestNotificationPermission();
            }
        });
    }

    @JavascriptInterface
    public void startTracking(final String bookingId, final String csrf) {
        ui.post(new Runnable() {
            @Override
            public void run() {
                activity.startTracking(bookingId, csrf);
            }
        });
    }

    @JavascriptInterface
    public void stopTracking() {
        ui.post(new Runnable() {
            @Override
            public void run() {
                activity.stopTracking();
            }
        });
    }

    @JavascriptInterface
    public void session(final String csrf, final String role, String uid, final String online) {
        LiveService.updateCsrf(activity.getApplicationContext(), csrf);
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
