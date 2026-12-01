<?php
/**
 * Languages: the whole interface is written in English. Every other language is a dictionary
 * (English text => translated text) in core/lang/{code}.json. Admin edits and auto-translations
 * are saved in storage/lang/{code}.json and win over the shipped file.
 *
 * The page is translated in the browser by assets/i18n.js (text, placeholders, buttons, toasts
 * and anything added later), so PHP pages do not need a t() call around every string.
 *
 * Admin > App Settings > Languages turns languages on/off and picks the default.
 */

/** code => [English name, native name, direction, font family or ''] */
function bj_languages(): array
{
    return [
        'en' => ['English', 'English', 'ltr', ''],
        'ur' => ['Urdu', 'اردو', 'rtl', 'nastaliq'],
        'roman' => ['Roman Urdu', 'Roman Urdu', 'ltr', ''],
        'hi' => ['Hindi', 'हिन्दी', 'ltr', ''],
        'ar' => ['Arabic', 'العربية', 'rtl', 'naskh'],
        'pa' => ['Punjabi (Shahmukhi)', 'پنجابی', 'rtl', 'nastaliq'],
        'sd' => ['Sindhi', 'سنڌي', 'rtl', 'naskh'],
        'ps' => ['Pashto', 'پښتو', 'rtl', 'naskh'],
        'fa' => ['Persian', 'فارسی', 'rtl', 'naskh'],
        'bn' => ['Bengali', 'বাংলা', 'ltr', ''],
        'tr' => ['Turkish', 'Türkçe', 'ltr', ''],
        'zh' => ['Chinese (Simplified)', '简体中文', 'ltr', ''],
        'es' => ['Spanish', 'Español', 'ltr', ''],
        'fr' => ['French', 'Français', 'ltr', ''],
        'de' => ['German', 'Deutsch', 'ltr', ''],
        'pt' => ['Portuguese', 'Português', 'ltr', ''],
        'ru' => ['Russian', 'Русский', 'ltr', ''],
        'id' => ['Indonesian', 'Bahasa Indonesia', 'ltr', ''],
        'ms' => ['Malay', 'Bahasa Melayu', 'ltr', ''],
        'ja' => ['Japanese', '日本語', 'ltr', ''],
        'ko' => ['Korean', '한국어', 'ltr', ''],
        'it' => ['Italian', 'Italiano', 'ltr', ''],
    ];
}

/** Language codes that can be picked by users. English and Urdu first, then the order above. */
function bj_lang_enabled(): array
{
    $all = bj_languages();
    $on = array_filter(array_map('trim', explode(',', (string)setting('lang_enabled', 'en,ur'))), static fn($c) => isset($all[$c]));
    $def = bj_lang_default();
    if (!in_array($def, $on, true)) {
        $on[] = $def;
    }
    $order = array_keys($all);
    usort($on, static fn($a, $b) => array_search($a, $order, true) <=> array_search($b, $order, true));
    return array_values(array_unique($on));
}

function bj_lang_default(): string
{
    $d = (string)setting('lang_default', 'en');
    return isset(bj_languages()[$d]) ? $d : 'en';
}

/** Is the language picker shown to customers / technicians? (Admin > Languages) */
function bj_lang_picker_on(): bool
{
    return setting('urdu_enabled', '1') === '1' && count(bj_lang_enabled()) > 1;
}

/** Language of this visitor: their choice (cookie) if that language is on, else the default. */
function bj_lang(): string
{
    static $cur = null;
    if ($cur !== null) {
        return $cur;
    }
    $on = bj_lang_enabled();
    $c = (string)($_COOKIE['bj_lang'] ?? '');
    $cur = ($c !== '' && in_array($c, $on, true) && bj_lang_picker_on()) ? $c : bj_lang_default();
    return $cur;
}

function bj_lang_info(?string $code = null): array
{
    $code = $code ?? bj_lang();
    [$name, $native, $dir, $font] = bj_languages()[$code] ?? bj_languages()['en'];
    return ['code' => $code, 'name' => $name, 'native' => $native, 'dir' => $dir, 'font' => $font];
}

function bj_lang_file(string $code): string
{
    return BJ_CORE . '/lang/' . preg_replace('/[^a-z]/', '', $code) . '.json';
}

function bj_lang_override_file(string $code): string
{
    return BJ_ROOT . '/storage/lang/' . preg_replace('/[^a-z]/', '', $code) . '.json';
}

/** Full dictionary of a language: shipped file + admin edits. ['__patterns' => [[regex, replacement], ...]] is kept apart. */
function bj_lang_dict(string $code): array
{
    static $cache = [];
    if (isset($cache[$code])) {
        return $cache[$code];
    }
    $d = [];
    foreach ([bj_lang_file($code), bj_lang_override_file($code)] as $f) {
        if (is_file($f)) {
            $j = json_decode((string)file_get_contents($f), true);
            if (is_array($j)) {
                $d = array_merge($d, $j);
            }
        }
    }
    return $cache[$code] = $d;
}

/** Admin edits of one language (only these are written back). */
function bj_lang_overrides(string $code): array
{
    $f = bj_lang_override_file($code);
    $j = is_file($f) ? json_decode((string)file_get_contents($f), true) : [];
    return is_array($j) ? $j : [];
}

function bj_lang_save_overrides(string $code, array $over): bool
{
    $dir = BJ_ROOT . '/storage/lang';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        return false;
    }
    if (!is_file($dir . '/index.html')) {
        @file_put_contents($dir . '/index.html', '');
    }
    ksort($over);
    return file_put_contents(bj_lang_override_file($code), json_encode($over, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX) !== false;
}

/** English UI texts that can be translated (made by tools/i18n-catalog.php). */
function bj_lang_catalog(): array
{
    static $c = null;
    if ($c === null) {
        $f = BJ_CORE . '/lang/catalog.json';
        $c = is_file($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : [];
    }
    return $c;
}

/** Translate one text on the server (emails, push notifications). Falls back to English. */
function t(string $text, ?string $code = null): string
{
    $code = $code ?? bj_lang();
    if ($code === 'en') {
        return $text;
    }
    $d = bj_lang_dict($code);
    return isset($d[$text]) && is_string($d[$text]) && $d[$text] !== '' ? $d[$text] : $text;
}

/** Version string of a language's dictionary, for browser caching. */
function bj_lang_version(string $code): string
{
    $v = '';
    foreach ([bj_lang_file($code), bj_lang_override_file($code)] as $f) {
        $v .= is_file($f) ? filemtime($f) . filesize($f) : '0';
    }
    return substr(md5($v), 0, 10);
}

/** How many catalog texts a language has (shipped + edits). */
function bj_lang_coverage(string $code): array
{
    $cat = bj_lang_catalog();
    if ($code === 'en') {
        return [count($cat), count($cat)];
    }
    $d = bj_lang_dict($code);
    $n = 0;
    foreach ($cat as $s) {
        if (isset($d[$s]) && $d[$s] !== '') {
            $n++;
        }
    }
    return [$n, count($cat)];
}

/** Fonts needed by a language (Urdu Nastaleeq, Arabic Naskh). */
function bj_lang_font_link(string $font): string
{
    if ($font === 'nastaliq') {
        return '<link href="https://fonts.googleapis.com/css2?family=Noto+Nastaliq+Urdu:wght@400;600;700&display=swap" rel="stylesheet">';
    }
    if ($font === 'naskh') {
        return '<link href="https://fonts.googleapis.com/css2?family=Noto+Naskh+Arabic:wght@400;600;700&display=swap" rel="stylesheet">';
    }
    return '';
}

/**
 * Auto-translate missing texts with Google Cloud Translation (key in App Settings > Integrations > Translation).
 * Saves into the admin edits file. Returns [translated count, error or ''].
 */
function bj_lang_autotranslate(string $code, int $max = 400): array
{
    $key = ikey('google_translate_key');
    if ($key === '') {
        return [0, 'Add a Google Cloud Translation API key first (App Settings > Integrations > Translation).'];
    }
    if ($code === 'en' || $code === 'roman' || !isset(bj_languages()[$code])) {
        return [0, 'This language cannot be auto-translated.'];
    }
    $target = ['zh' => 'zh-CN', 'pa' => 'pa-Arab'][$code] ?? $code;
    $dict = bj_lang_dict($code);
    $missing = [];
    foreach (bj_lang_catalog() as $s) {
        if (!isset($dict[$s]) || $dict[$s] === '') {
            $missing[] = $s;
        }
        if (count($missing) >= $max) {
            break;
        }
    }
    if (!$missing) {
        return [0, ''];
    }
    $over = bj_lang_overrides($code);
    $done = 0;
    foreach (array_chunk($missing, 100) as $chunk) {
        $body = json_encode(['q' => $chunk, 'source' => 'en', 'target' => $target, 'format' => 'text']);
        $ch = curl_init('https://translation.googleapis.com/language/translate/v2?key=' . rawurlencode($key));
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_HTTPHEADER => ['Content-Type: application/json']]);
        $res = curl_exec($ch);
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $j = json_decode((string)$res, true);
        if ($http !== 200 || empty($j['data']['translations'])) {
            if ($done) {
                bj_lang_save_overrides($code, $over);
            }
            return [$done, 'Google said: ' . ($j['error']['message'] ?? ('HTTP ' . $http))];
        }
        foreach ($j['data']['translations'] as $i => $tr) {
            if (isset($chunk[$i]) && !empty($tr['translatedText'])) {
                $over[$chunk[$i]] = html_entity_decode($tr['translatedText'], ENT_QUOTES, 'UTF-8');
                $done++;
            }
        }
    }
    bj_lang_save_overrides($code, $over);
    return [$done, ''];
}

/** Language picker: a small pill in headers that opens the list of languages. */
function lang_picker(string $cls = ''): string
{
    if (!bj_lang_picker_on()) {
        return '';
    }
    $cur = bj_lang_info();
    $back = $_SERVER['REQUEST_URI'] ?? '';
    $enabled = array_values(bj_lang_enabled());
    if (count($enabled) === 2) {
        // Two languages (e.g. English + Urdu): one tap switches to the other one.
        $other = $enabled[0] === $cur['code'] ? $enabled[1] : $enabled[0];
        $o = bj_lang_info($other);
        return '<a href="' . e(url('lang.php?l=' . $other . '&back=' . rawurlencode($back))) . '" class="bj-notr grid h-10 min-w-10 place-items-center rounded-full bg-slate-100 px-3 text-sm font-extrabold text-ink ' . $cls . '" lang="' . e($other) . '" dir="' . e($o['dir']) . '" aria-label="Language: ' . e($o['name']) . '"><span><i class="fa-solid fa-language mr-1"></i>' . e($o['native']) . '</span></a>';
    }
    $label = $cur['code'] === 'en' ? 'EN' : ($cur['code'] === 'roman' ? 'RU' : $cur['native']);
    $items = '';
    foreach (bj_lang_enabled() as $code) {
        $l = bj_lang_info($code);
        $active = $code === $cur['code'];
        $items .= '<a href="' . e(url('lang.php?l=' . $code . '&back=' . rawurlencode($back))) . '" class="flex items-center justify-between gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold ' . ($active ? 'bg-brand-400 text-ink' : 'text-slate-700 hover:bg-slate-100') . '" lang="' . e($code) . '" dir="' . e($l['dir']) . '"><span>' . e($l['native']) . '</span><span class="text-[11px] font-bold ' . ($active ? 'text-ink' : 'text-slate-400') . '" dir="ltr">' . e($l['name']) . '</span></a>';
    }
    return '<details class="bj-notr bj-lang relative ' . $cls . '"><summary class="grid h-10 min-w-10 cursor-pointer list-none place-items-center rounded-full bg-slate-100 px-3 text-sm font-extrabold text-ink" aria-label="Language"><span><i class="fa-solid fa-language mr-1"></i>' . e($label) . '</span></summary>'
        . '<div class="absolute right-0 z-50 mt-2 max-h-[70vh] w-60 overflow-y-auto rounded-2xl border border-slate-100 bg-white p-2 shadow-xl">' . $items . '</div></details>';
}
