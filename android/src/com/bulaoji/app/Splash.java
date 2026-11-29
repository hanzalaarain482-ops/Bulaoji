package com.bulaoji.app;

import android.animation.ObjectAnimator;
import android.animation.ValueAnimator;
import android.app.Activity;
import android.content.Context;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.media.AudioAttributes;
import android.media.AudioManager;
import android.media.MediaPlayer;
import android.os.Handler;
import android.os.Looper;
import android.view.Gravity;
import android.view.View;
import android.view.ViewGroup;
import android.view.animation.OvershootInterpolator;
import android.widget.FrameLayout;
import android.widget.ImageView;
import android.widget.LinearLayout;
import android.widget.ProgressBar;
import android.widget.TextView;

/**
 * 2-second branded loader shown when the app opens: logo pops in, a chime plays, a bar fills,
 * then it fades out to the app. The WebView loads behind it in the meantime.
 */
final class Splash {
    static final long SHOW_MS = 2000;

    private Splash() {}

    static void show(final Activity a, final FrameLayout root) {
        final FrameLayout cover = new FrameLayout(a);
        cover.setBackgroundColor(0xFF1E1B4B);
        cover.setClickable(true); // swallow taps while it is on screen

        LinearLayout col = new LinearLayout(a);
        col.setOrientation(LinearLayout.VERTICAL);
        col.setGravity(Gravity.CENTER_HORIZONTAL);

        final ImageView logo = new ImageView(a);
        logo.setImageResource(R.mipmap.ic_launcher);
        GradientDrawable glow = new GradientDrawable();
        glow.setShape(GradientDrawable.OVAL);
        glow.setColor(0x33FACC15);
        logo.setBackground(glow);
        int pad = dp(a, 14);
        logo.setPadding(pad, pad, pad, pad);
        col.addView(logo, new LinearLayout.LayoutParams(dp(a, 128), dp(a, 128)));

        TextView name = new TextView(a);
        name.setText(a.getString(R.string.app_name));
        name.setTextColor(0xFFFACC15);
        name.setTextSize(30);
        name.setTypeface(Typeface.DEFAULT_BOLD);
        name.setGravity(Gravity.CENTER);
        LinearLayout.LayoutParams nlp = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        nlp.topMargin = dp(a, 18);
        col.addView(name, nlp);

        TextView tag = new TextView(a);
        tag.setText(AppPolicy.isTech() ? "Kaam aap ke qareeb" : "Ghar baithe technician bulao");
        tag.setTextColor(0xCCFFFFFF);
        tag.setTextSize(14);
        tag.setGravity(Gravity.CENTER);
        LinearLayout.LayoutParams tlp = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        tlp.topMargin = dp(a, 6);
        col.addView(tag, tlp);

        final ProgressBar bar = new ProgressBar(a, null, android.R.attr.progressBarStyleHorizontal);
        bar.setMax(1000);
        bar.setProgressTintList(android.content.res.ColorStateList.valueOf(0xFFFACC15));
        bar.setProgressBackgroundTintList(android.content.res.ColorStateList.valueOf(0x33FFFFFF));
        LinearLayout.LayoutParams blp = new LinearLayout.LayoutParams(dp(a, 180), dp(a, 4));
        blp.topMargin = dp(a, 34);
        col.addView(bar, blp);

        FrameLayout.LayoutParams clp = new FrameLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT, Gravity.CENTER);
        cover.addView(col, clp);
        root.addView(cover, new FrameLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.MATCH_PARENT));

        // logo pops in with a little bounce
        logo.setScaleX(0.3f);
        logo.setScaleY(0.3f);
        logo.setAlpha(0f);
        logo.animate().scaleX(1f).scaleY(1f).alpha(1f).setDuration(650).setInterpolator(new OvershootInterpolator(2.2f)).start();
        name.setAlpha(0f);
        name.setTranslationY(dp(a, 16));
        name.animate().alpha(1f).translationY(0).setStartDelay(300).setDuration(450).start();
        tag.setAlpha(0f);
        tag.animate().alpha(1f).setStartDelay(550).setDuration(450).start();

        ObjectAnimator fill = ObjectAnimator.ofInt(bar, "progress", 0, 1000);
        fill.setDuration(SHOW_MS - 150);
        fill.start();

        // gentle pulse on the glow
        ValueAnimator pulse = ValueAnimator.ofFloat(1f, 1.06f);
        pulse.setDuration(500);
        pulse.setStartDelay(700);
        pulse.setRepeatMode(ValueAnimator.REVERSE);
        pulse.setRepeatCount(2);
        pulse.addUpdateListener(new ValueAnimator.AnimatorUpdateListener() {
            @Override
            public void onAnimationUpdate(ValueAnimator v) {
                float s = (Float) v.getAnimatedValue();
                logo.setScaleX(s);
                logo.setScaleY(s);
            }
        });
        pulse.start();

        playChime(a);

        new Handler(Looper.getMainLooper()).postDelayed(new Runnable() {
            @Override
            public void run() {
                cover.animate().alpha(0f).setDuration(280).withEndAction(new Runnable() {
                    @Override
                    public void run() {
                        root.removeView(cover);
                    }
                }).start();
            }
        }, SHOW_MS);
    }

    /** Plays the opening chime, unless the phone is on silent / vibrate. */
    private static void playChime(Context c) {
        Sounds.play(c, R.raw.splash_chime, AudioAttributes.USAGE_ASSISTANCE_SONIFICATION);
    }

    private static int dp(Context c, int v) {
        return Math.round(v * c.getResources().getDisplayMetrics().density);
    }
}

/** Short one-shot sounds (opening chime, cha-ching for orders while the app is on screen). */
final class Sounds {
    private Sounds() {}

    static boolean ringerAllowsSound(Context c) {
        AudioManager am = (AudioManager) c.getSystemService(Context.AUDIO_SERVICE);
        return am == null || am.getRingerMode() == AudioManager.RINGER_MODE_NORMAL;
    }

    static void play(Context c, int rawRes, int usage) {
        if (!ringerAllowsSound(c)) return;
        try {
            MediaPlayer mp = MediaPlayer.create(c.getApplicationContext(), rawRes,
                    new AudioAttributes.Builder().setUsage(usage).setContentType(AudioAttributes.CONTENT_TYPE_SONIFICATION).build(),
                    ((AudioManager) c.getSystemService(Context.AUDIO_SERVICE)).generateAudioSessionId());
            if (mp == null) return;
            mp.setOnCompletionListener(new MediaPlayer.OnCompletionListener() {
                @Override
                public void onCompletion(MediaPlayer m) {
                    m.release();
                }
            });
            mp.start();
        } catch (Exception ignored) {
            // no audio right now
        }
    }
}
