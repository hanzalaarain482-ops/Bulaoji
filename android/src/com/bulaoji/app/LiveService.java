package com.bulaoji.app;

import android.Manifest;
import android.annotation.SuppressLint;
import android.app.Notification;
import android.app.Service;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.PackageManager;
import android.content.pm.ServiceInfo;
import android.location.Location;
import android.location.LocationListener;
import android.location.LocationManager;
import android.os.Build;
import android.os.Bundle;
import android.os.Handler;
import android.os.HandlerThread;
import android.os.IBinder;
import android.os.Looper;

import org.json.JSONArray;
import org.json.JSONObject;

import java.util.HashMap;
import java.util.Locale;
import java.util.Map;

/**
 * Foreground service ("Aap online hain"):
 *  - technician app: runs while the technician is online, sends live location even with the screen off,
 *  - customer app: runs during an active order (live location for the technician),
 *  - both: checks for new notifications / incoming calls every few seconds and rings the phone.
 */
public class LiveService extends Service implements LocationListener {
    private static final int NOTIF_ID = 4201;
    private static final long SEND_EVERY_MS = 15000, HEARTBEAT_MS = 30000, POLL_MS = 8000;
    private static final long CUSTOMER_MAX_MS = 3 * 60 * 60 * 1000L;
    private static final String PREFS = "live";

    private LocationManager lm;
    private HandlerThread thread;
    private Handler worker;
    private Location last;
    private long lastSent, startedAt;
    private String bookingId = "";
    private boolean callShown;

    static void start(Context c, String bookingId, String csrf) {
        updateCsrf(c, csrf);
        Intent i = new Intent(c, LiveService.class).putExtra("booking", bookingId == null ? "" : bookingId);
        try {
            if (Build.VERSION.SDK_INT >= 26) c.startForegroundService(i);
            else c.startService(i);
        } catch (Exception ignored) {
            // not allowed right now (app in background on Android 12+); the next page load retries
        }
    }

    static void stop(Context c) {
        c.stopService(new Intent(c, LiveService.class));
    }

    static void updateCsrf(Context c, String csrf) {
        if (csrf != null && !csrf.isEmpty()) prefs(c).edit().putString("csrf", csrf).apply();
    }

    private static SharedPreferences prefs(Context c) {
        return c.getSharedPreferences(PREFS, MODE_PRIVATE);
    }

    @Override
    public IBinder onBind(Intent intent) {
        return null;
    }

    @Override
    public void onCreate() {
        super.onCreate();
        Notifier.ensureChannels(this);
        thread = new HandlerThread("bj-live");
        thread.start();
        worker = new Handler(thread.getLooper());
        lm = (LocationManager) getSystemService(LOCATION_SERVICE);
        startedAt = System.currentTimeMillis();
        prefs(this).edit().putLong("since", 0).apply(); // first check only marks where we are
    }

    private boolean granted(String p) {
        return checkSelfPermission(p) == PackageManager.PERMISSION_GRANTED;
    }

    @SuppressLint("MissingPermission")
    @Override
    public int onStartCommand(Intent intent, int flags, int startId) {
        if (intent != null && intent.hasExtra("booking")) {
            String b = intent.getStringExtra("booking");
            if (b != null && !b.isEmpty()) bookingId = b;
        }
        boolean fine = granted(Manifest.permission.ACCESS_FINE_LOCATION);
        boolean coarse = granted(Manifest.permission.ACCESS_COARSE_LOCATION);
        try {
            if (Build.VERSION.SDK_INT >= 29) {
                startForeground(NOTIF_ID, buildNotification(), ServiceInfo.FOREGROUND_SERVICE_TYPE_LOCATION);
            } else {
                startForeground(NOTIF_ID, buildNotification());
            }
        } catch (Exception e) {
            stopSelf();
            return START_NOT_STICKY;
        }
        if (!fine && !coarse) {
            stopSelf();
            return START_NOT_STICKY;
        }
        try {
            lm.removeUpdates(this);
        } catch (Exception ignored) { }
        Looper looper = thread.getLooper();
        try {
            if (fine && lm.isProviderEnabled(LocationManager.GPS_PROVIDER)) {
                lm.requestLocationUpdates(LocationManager.GPS_PROVIDER, 5000, 10, this, looper);
            }
        } catch (Exception ignored) { }
        try {
            if (lm.isProviderEnabled(LocationManager.NETWORK_PROVIDER)) {
                lm.requestLocationUpdates(LocationManager.NETWORK_PROVIDER, 10000, 20, this, looper);
            }
        } catch (Exception ignored) { }
        try {
            Location gps = fine ? lm.getLastKnownLocation(LocationManager.GPS_PROVIDER) : null;
            Location net = lm.getLastKnownLocation(LocationManager.NETWORK_PROVIDER);
            Location best = gps != null ? gps : net;
            if (best != null && last == null) last = best;
        } catch (Exception ignored) { }
        worker.removeCallbacksAndMessages(null);
        worker.post(heartbeat);
        worker.postDelayed(poller, 1000);
        return START_STICKY;
    }

    @SuppressWarnings("deprecation")
    private Notification buildNotification() {
        boolean tech = "technician".equals(BuildConfig.ROLE);
        return Notifier.builder(this, Notifier.CH_TRACKING)
                .setSmallIcon(R.drawable.ic_stat)
                .setColor(0xFF1E1B4B)
                .setContentTitle(tech ? "Aap online hain" : "Order chal raha hai")
                .setContentText(tech ? "Nayi requests aur live location chal rahi hai" : "Technician ko aap ki live location dikh rahi hai")
                .setOngoing(true)
                .setOnlyAlertOnce(true)
                .setPriority(Notification.PRIORITY_LOW)
                .setContentIntent(Notifier.open(this, 0, null, null))
                .build();
    }

    private final Runnable heartbeat = new Runnable() {
        @Override
        public void run() {
            if (!"technician".equals(BuildConfig.ROLE) && System.currentTimeMillis() - startedAt > CUSTOMER_MAX_MS) {
                stopSelf();
                return;
            }
            if (System.currentTimeMillis() - lastSent >= HEARTBEAT_MS - 1000) send();
            worker.postDelayed(this, HEARTBEAT_MS);
        }
    };

    private final Runnable poller = new Runnable() {
        @Override
        public void run() {
            poll();
            worker.postDelayed(this, POLL_MS);
        }
    };

    @Override
    public void onLocationChanged(Location location) {
        if (last == null || location.getAccuracy() <= last.getAccuracy() + 30 || location.getTime() - last.getTime() > 20000) {
            last = location;
        }
        if (System.currentTimeMillis() - lastSent >= SEND_EVERY_MS) send();
    }

    /** Worker thread. */
    private void send() {
        lastSent = System.currentTimeMillis();
        Map<String, String> form = new HashMap<String, String>();
        form.put("lat", last != null ? String.format(Locale.US, "%.7f", last.getLatitude()) : "");
        form.put("lng", last != null ? String.format(Locale.US, "%.7f", last.getLongitude()) : "");
        form.put("booking_id", bookingId == null ? "" : bookingId);
        int code = Http.post("api/location.php", form, prefs(this).getString("csrf", ""));
        if (code == 401 || code == 403) stopSelf(); // logged out
    }

    /** Worker thread: new notifications + incoming call, shown while the app is not on screen. */
    private void poll() {
        SharedPreferences p = prefs(this);
        long since = p.getLong("since", 0);
        String body = Http.get("api/poll.php?since=" + since);
        if (body == null) {
            if (Http.lastCode == 401 || Http.lastCode == 403) stopSelf();
            return;
        }
        try {
            JSONObject r = new JSONObject(body);
            if (!r.optBoolean("ok")) return;
            JSONArray items = r.optJSONArray("items");
            long max = since;
            boolean show = since > 0 && !MainActivity.inForeground;
            if (items != null) {
                for (int i = 0; i < items.length(); i++) {
                    JSONObject n = items.getJSONObject(i);
                    long id = n.optLong("id");
                    if (id > max) max = id;
                    if (show && !"call".equals(n.optString("type"))) {
                        String link = n.isNull("link") ? "" : n.optString("link", "");
                        Notifier.showPolled(this, "n" + id, n.optString("title"), n.optString("message"),
                                link.isEmpty() ? null : BuildConfig.BASE_URL + link.replaceFirst("^/", ""), false);
                    }
                }
            }
            p.edit().putLong("since", max).apply();

            JSONObject call = r.optJSONObject("call");
            if (call != null && !MainActivity.inForeground) {
                if (!callShown) {
                    Notifier.showPolled(this, "call", "Incoming call", call.optString("name") + " aap ko call kar raha hai",
                            BuildConfig.BASE_URL + "call.php?id=" + call.optLong("id"), true);
                    callShown = true;
                }
            } else if (call == null && callShown) {
                Notifier.cancel(this, "call");
                callShown = false;
            }
        } catch (Exception ignored) {
            // bad JSON, try again next time
        }
    }

    @Override public void onStatusChanged(String provider, int status, Bundle extras) { }
    @Override public void onProviderEnabled(String provider) { }
    @Override public void onProviderDisabled(String provider) { }

    @Override
    public void onDestroy() {
        try {
            lm.removeUpdates(this);
        } catch (Exception ignored) { }
        worker.removeCallbacksAndMessages(null);
        thread.quitSafely();
        super.onDestroy();
    }
}
