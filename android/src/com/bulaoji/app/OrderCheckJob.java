package com.bulaoji.app;

import android.app.job.JobInfo;
import android.app.job.JobParameters;
import android.app.job.JobScheduler;
import android.app.job.JobService;
import android.content.BroadcastReceiver;
import android.content.ComponentName;
import android.content.Context;
import android.content.Intent;

import org.json.JSONArray;
import org.json.JSONObject;

/**
 * Background check for new orders / updates while the app is closed and the live service is not running
 * (Android runs it about every 15 minutes, only with internet). The live service checks every 8 seconds
 * while a technician is online or a customer's order is running.
 */
public class OrderCheckJob extends JobService {
    private static final int JOB_ID = 4202;
    private static final long EVERY_MS = 15 * 60 * 1000L;

    static void schedule(Context c) {
        JobScheduler js = (JobScheduler) c.getSystemService(Context.JOB_SCHEDULER_SERVICE);
        if (js == null) return;
        for (JobInfo j : js.getAllPendingJobs()) {
            if (j.getId() == JOB_ID) return;
        }
        JobInfo info = new JobInfo.Builder(JOB_ID, new ComponentName(c, OrderCheckJob.class))
                .setRequiredNetworkType(JobInfo.NETWORK_TYPE_ANY)
                .setPeriodic(EVERY_MS)
                .setPersisted(true)
                .build();
        try {
            js.schedule(info);
        } catch (Exception ignored) {
            // too many jobs / not allowed; the app still checks while it is open
        }
    }

    static String linkOf(JSONObject n) {
        String link = n.isNull("link") ? "" : n.optString("link", "");
        if (link.isEmpty() || link.contains("://") || link.startsWith("//")) return null;
        return BuildConfig.BASE_URL + link.replaceFirst("^/+", "");
    }

    @Override
    public boolean onStartJob(final JobParameters params) {
        if (MainActivity.inForeground) return false; // the page shows them itself
        new Thread(new Runnable() {
            @Override
            public void run() {
                check(getApplicationContext());
                jobFinished(params, false);
            }
        }, "bj-order-check").start();
        return true;
    }

    @Override
    public boolean onStopJob(JobParameters params) {
        return true;
    }

    /** Worker thread. */
    static void check(Context c) {
        long since = Notifier.lastShownId(c);
        String body = Http.get("api/poll.php?since=" + since);
        if (body == null) return; // offline or logged out
        try {
            JSONObject r = new JSONObject(body);
            if (!r.optBoolean("ok")) return;
            JSONArray items = r.optJSONArray("items");
            if (items == null) return;
            for (int i = 0; i < items.length(); i++) {
                JSONObject n = items.getJSONObject(i);
                long id = n.optLong("id");
                if (since == 0 || "call".equals(n.optString("type"))) {
                    Notifier.markSeen(c, id); // first run only remembers where we are
                    continue;
                }
                Notifier.showServer(c, id, n.optString("title"), n.optString("message"), linkOf(n), n.optString("type"));
            }
        } catch (Exception ignored) {
            // bad JSON, try next time
        }
    }

    /** Re-schedules the check after the phone restarts or the app is updated. */
    public static class Boot extends BroadcastReceiver {
        @Override
        public void onReceive(Context c, Intent intent) {
            String a = intent == null ? null : intent.getAction();
            if (Intent.ACTION_BOOT_COMPLETED.equals(a) || Intent.ACTION_MY_PACKAGE_REPLACED.equals(a)) {
                schedule(c);
            }
        }
    }
}
