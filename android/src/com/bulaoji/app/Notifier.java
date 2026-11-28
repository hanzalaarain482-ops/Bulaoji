package com.bulaoji.app;

import android.app.Notification;
import android.app.NotificationChannel;
import android.app.NotificationManager;
import android.app.PendingIntent;
import android.content.Context;
import android.content.Intent;
import android.content.pm.PackageManager;
import android.media.AudioAttributes;
import android.media.RingtoneManager;
import android.os.Build;

final class Notifier {
    static final String CH_GENERAL = "general";
    static final String CH_CALLS = "calls";
    static final String CH_TRACKING = "tracking";

    private Notifier() {}

    static boolean hasPermission(Context c) {
        if (Build.VERSION.SDK_INT >= 33
                && c.checkSelfPermission("android.permission.POST_NOTIFICATIONS") != PackageManager.PERMISSION_GRANTED) {
            return false;
        }
        NotificationManager nm = (NotificationManager) c.getSystemService(Context.NOTIFICATION_SERVICE);
        return nm.areNotificationsEnabled();
    }

    static void ensureChannels(Context c) {
        if (Build.VERSION.SDK_INT < 26) return;
        NotificationManager nm = c.getSystemService(NotificationManager.class);
        NotificationChannel g = new NotificationChannel(CH_GENERAL, "Orders aur messages", NotificationManager.IMPORTANCE_HIGH);
        g.enableVibration(true);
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

    /** A notification raised by the site's own JavaScript (it does this only while the app is in the background). */
    static void showFromPage(Context c, String id, String title, String body, String tag) {
        show(c, key(tag == null || tag.isEmpty() ? id : tag), title, body, null, id, "call".equals(tag));
    }

    /** A notification found by the app's own background check (LiveService). Same key as the page uses, so no doubles. */
    static void showPolled(Context c, String tag, String title, String body, String link, boolean call) {
        show(c, key(tag), title, body, link, null, call);
    }

    static void cancel(Context c, String tag) {
        ((NotificationManager) c.getSystemService(Context.NOTIFICATION_SERVICE)).cancel(key(tag));
    }

    private static int key(String tag) {
        return (tag.hashCode() & 0x7ffffff) + 10;
    }

    @SuppressWarnings("deprecation")
    private static void show(Context c, int nid, String title, String body, String link, String notifId, boolean call) {
        if (!hasPermission(c)) return;
        ensureChannels(c);
        PendingIntent pi = open(c, nid, link, notifId);
        Notification.Builder b = builder(c, call ? CH_CALLS : CH_GENERAL)
                .setSmallIcon(R.drawable.ic_stat)
                .setColor(0xFF1E1B4B)
                .setContentTitle(title)
                .setContentText(body)
                .setStyle(new Notification.BigTextStyle().bigText(body))
                .setAutoCancel(true)
                .setOnlyAlertOnce(true)
                .setPriority(Notification.PRIORITY_HIGH)
                .setCategory(call ? Notification.CATEGORY_CALL : Notification.CATEGORY_MESSAGE)
                .setContentIntent(pi);
        if (call) {
            b.setFullScreenIntent(pi, true);
            if (Build.VERSION.SDK_INT >= 26) b.setTimeoutAfter(45000);
        } else {
            b.setDefaults(Notification.DEFAULT_ALL);
        }
        try {
            ((NotificationManager) c.getSystemService(Context.NOTIFICATION_SERVICE)).notify(nid, b.build());
        } catch (SecurityException ignored) {
            // permission revoked
        }
    }
}
