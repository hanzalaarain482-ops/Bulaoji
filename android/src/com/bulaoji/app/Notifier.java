package com.bulaoji.app;

import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.content.ContentResolver;
import android.content.Context;
import android.content.Intent;
import android.content.SharedPreferences;
import android.content.pm.PackageManager;
import android.media.AudioAttributes;
import android.media.RingtoneManager;
import android.net.Uri;
import android.os.Build;

final class Notifier {
    static final String CH_GENERAL = "general";
    static final String CH_ORDERS = "orders_v1";
    static final String CH_CALLS = "calls";
    static final String CH_TRACKING = "tracking";

    private static final String GROUP_ORDERS = "bj_orders";
    private static final int SUMMARY_ID = 9;
    private static final long[] ORDER_VIBRATE = {0, 250, 120, 250, 120, 450};

    private Notifier() {}

    /** Server notification types that are about an order (new request, offer, booking status). */
    static boolean isOrderType(String type) {
        return "request".equals(type) || "offer".equals(type) || "booking".equals(type);
    }

    static boolean hasPermission(Context c) {
        if (Build.VERSION.SDK_INT >= 33
                && c.checkSelfPermission("android.permission.POST_NOTIFICATIONS") != PackageManager.PERMISSION_GRANTED) {
            return false;
        }
        NotificationManager nm = (NotificationManager) c.getSystemService(Context.NOTIFICATION_SERVICE);
        return nm.areNotificationsEnabled();
    }

    static Uri orderSound(Context c) {
        return Uri.parse(ContentResolver.SCHEME_ANDROID_RESOURCE + "://" + c.getPackageName() + "/" + R.raw.cha_ching);
    }

    static void ensureChannels(Context c) {
        if (Build.VERSION.SDK_INT < 26) return;
        NotificationManager nm = c.getSystemService(NotificationManager.class);
        AudioAttributes notifAttrs = new AudioAttributes.Builder().setUsage(AudioAttributes.USAGE_NOTIFICATION)
                .setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION).build();

        NotificationChannel orders = new NotificationChannel(CH_ORDERS, "Naye orders", NotificationManager.IMPORTANCE_HIGH);
        orders.setDescription("Har naye order, offer aur order update par cha-ching awaaz");
        orders.enableVibration(true);
        orders.setVibrationPattern(ORDER_VIBRATE);
        orders.enableLights(true);
        orders.setLightColor(0xFFFACC15);
        orders.setSound(orderSound(c), notifAttrs);
        orders.setLockscreenVisibility(Notification.VISIBILITY_PRIVATE);
        nm.createNotificationChannel(orders);

        NotificationChannel g = new NotificationChannel(CH_GENERAL, "Messages aur account", NotificationManager.IMPORTANCE_HIGH);
        g.enableVibration(true);
        g.setLockscreenVisibility(Notification.VISIBILITY_PRIVATE);
        nm.createNotificationChannel(g);

        NotificationChannel calls = new NotificationChannel(CH_CALLS, "Incoming calls", NotificationManager.IMPORTANCE_HIGH);
        calls.enableVibration(true);
        calls.setVibrationPattern(new long[]{0, 600, 300, 600, 300, 600});
        calls.setSound(RingtoneManager.getDefaultUri(RingtoneManager.TYPE_RINGTONE),
                new AudioAttributes.Builder().setUsage(AudioAttributes.USAGE_NOTIFICATION_RINGTONE)
                        .setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION).build());
        nm.createNotificationChannel(calls);

        NotificationChannel t = new NotificationChannel(CH_TRACKING, "Live location", NotificationManager.IMPORTANCE_LOW);
        t.setShowBadge(false);
        nm.createNotificationChannel(t);
    }

    @SuppressWarnings("deprecation")
    static Notification.Builder builder(Context c, String channel) {
        return Build.VERSION.SDK_INT >= 26 ? new Notification.Builder(c, channel) : new Notification.Builder(c);
    }

    static PendingIntent open(Context c, int req, String link, String notifId) {
        Intent i = new Intent(c, MainActivity.class);
        i.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK | Intent.FLAG_ACTIVITY_SINGLE_TOP);
        if (link != null && !link.isEmpty()) i.putExtra(MainActivity.EXTRA_LINK, link);
        if (notifId != null) i.putExtra(MainActivity.EXTRA_NOTIF_ID, notifId);
        return PendingIntent.getActivity(c, req, i, PendingIntent.FLAG_UPDATE_CURRENT | PendingIntent.FLAG_IMMUTABLE);
    }

    // ------------------------------------------------------------------ "shown once" bookkeeping
    // The page, the live service and the background check can all see the same server notification.
    // Server ids only go up, so remembering the highest id shown is enough to never alert twice.
    private static SharedPreferences seen(Context c) {
        return c.getSharedPreferences("notif_seen", Context.MODE_PRIVATE);
    }

    static synchronized long lastShownId(Context c) {
        return seen(c).getLong("max", 0);
    }

    static synchronized void markSeen(Context c, long id) {
        if (id > lastShownId(c)) seen(c).edit().putLong("max", id).apply();
    }

    /** True the first time an id is offered; false if it (or a newer one) was already shown. */
    private static synchronized boolean claim(Context c, long id) {
        if (id <= 0) return true;
        if (id <= lastShownId(c)) return false;
        seen(c).edit().putLong("max", id).apply();
        return true;
    }

    static long idFromTag(String tag) {
        if (tag == null || !tag.matches("n\\d{1,18}")) return 0;
        try {
            return Long.parseLong(tag.substring(1));
        } catch (NumberFormatException e) {
            return 0;
        }
    }

    /** A notification raised by the site's own JavaScript (it does this only while the app is in the background). */
    static void showFromPage(Context c, String id, String title, String body, String tag, String link, String type) {
        boolean call = "call".equals(tag);
        long serverId = idFromTag(tag);
        if (!call && !claim(c, serverId)) return;
        String safeLink = link != null && MainActivity.isOwnUrl(Uri.parse(link)) ? link : null;
        show(c, key(tag == null || tag.isEmpty() ? id : tag), title, body, safeLink, id, call, !call && isOrderType(type));
    }

    /** A notification found by the app's own background check. */
    static void showServer(Context c, long serverId, String title, String body, String link, String type) {
        if (!claim(c, serverId)) return;
        show(c, key("n" + serverId), title, body, link, null, false, isOrderType(type));
    }

    static void showCall(Context c, String title, String body, String link) {
        show(c, key("call"), title, body, link, null, true, false);
    }

    static void cancel(Context c, String tag) {
        ((NotificationManager) c.getSystemService(Context.NOTIFICATION_SERVICE)).cancel(key(tag));
    }

    private static int key(String tag) {
        return (tag.hashCode() & 0x7ffffff) + 10;
    }

    @SuppressWarnings("deprecation")
    private static void show(Context c, int nid, String title, String body, String link, String notifId, boolean call, boolean order) {
        if (!hasPermission(c)) return;
        ensureChannels(c);
        NotificationManager nm = (NotificationManager) c.getSystemService(Context.NOTIFICATION_SERVICE);
        PendingIntent pi = open(c, nid, link, notifId);
        String channel = call ? CH_CALLS : order ? CH_ORDERS : CH_GENERAL;
        Notification.Builder b = builder(c, channel)
                .setSmallIcon(R.drawable.ic_stat)
                .setColor(order ? 0xFFFACC15 : 0xFF1E1B4B)
                .setContentTitle(title)
                .setContentText(body)
                .setStyle(new Notification.BigTextStyle().bigText(body))
                .setAutoCancel(true)
                .setShowWhen(true)
                .setWhen(System.currentTimeMillis())
                .setPriority(Notification.PRIORITY_HIGH)
                .setVisibility(Notification.VISIBILITY_PRIVATE)
                .setPublicVersion(builder(c, channel).setSmallIcon(R.drawable.ic_stat)
                        .setContentTitle(order ? "Naya order" : c.getString(R.string.app_name))
                        .setContentText("Dekhne ke liye phone kholein").build())
                .setCategory(call ? Notification.CATEGORY_CALL : order ? Notification.CATEGORY_EVENT : Notification.CATEGORY_MESSAGE)
                .setContentIntent(pi);
        if (call) {
            b.setFullScreenIntent(pi, true);
            b.setOnlyAlertOnce(true);
            if (Build.VERSION.SDK_INT >= 26) b.setTimeoutAfter(45000);
        } else if (order) {
            // one notification per order, each one rings (cha-ching), stacked like a shop's order feed
            b.setSubText("Naya order");
            b.setGroup(GROUP_ORDERS);
            if (Build.VERSION.SDK_INT >= 26) b.setGroupAlertBehavior(Notification.GROUP_ALERT_CHILDREN);
            if (Build.VERSION.SDK_INT < 26) {
                b.setSound(orderSound(c));
                b.setVibrate(ORDER_VIBRATE);
                b.setLights(0xFFFACC15, 800, 1200);
            }
        } else {
            b.setOnlyAlertOnce(true);
            b.setDefaults(Notification.DEFAULT_ALL);
        }
        try {
            nm.notify(nid, b.build());
            if (order) {
                Notification.Builder sum = builder(c, CH_ORDERS)
                        .setSmallIcon(R.drawable.ic_stat)
                        .setColor(0xFFFACC15)
                        .setContentTitle(c.getString(R.string.app_name))
                        .setContentText("Naye orders")
                        .setSubText("Orders")
                        .setGroup(GROUP_ORDERS)
                        .setGroupSummary(true)
                        .setAutoCancel(true)
                        .setOnlyAlertOnce(true)
                        .setContentIntent(open(c, SUMMARY_ID, null, null));
                if (Build.VERSION.SDK_INT >= 26) sum.setGroupAlertBehavior(Notification.GROUP_ALERT_CHILDREN);
                nm.notify(SUMMARY_ID, sum.build());
            }
        } catch (SecurityException ignored) {
            // permission revoked
        }
    }
}
