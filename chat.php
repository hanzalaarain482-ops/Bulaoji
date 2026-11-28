<?php
/** Chat between customer and technician during an active order. Closed for ever after completion. */
require_once __DIR__ . '/core/bootstrap.php';
$me = require_role(['customer', 'technician']);
$b = booking_for(input_int('booking'), $me);
$back = $me['type'] === 'customer' ? 'customer/ride.php?id=' : 'technician/job.php?id=';
if (!$b || !$b['technician_id']) {
    flash('error', 'Chat available nahi.');
    redirect(home_for($me['type']));
}
if (booking_is_closed($b)) {
    app_header('Chat band hai', ['back' => $me['type'] . '/history.php']);
    ?>
    <div class="py-16 text-center">
      <div class="mx-auto grid h-24 w-24 place-items-center rounded-full bg-slate-200 text-4xl text-slate-500"><i class="fa-solid fa-lock"></i></div>
      <h2 class="mt-6 text-xl font-extrabold text-ink">Ye chat band ho chuki hai</h2>
      <p class="mx-auto mt-2 max-w-xs text-slate-500">Order #<?= (int)$b['id'] ?> <?= $b['status'] === 'completed' ? 'mukammal' : 'band' ?> ho gaya hai, is liye chat dobara nahi khul sakti. Order ki detail History mein hai.</p>
      <a class="btn btn-primary mt-8" href="<?= e(url($me['type'] . '/history.php')) ?>">History dekhein</a>
    </div>
    <?php
    app_footer('history');
    exit;
}
$other = $me['type'] === 'customer' ? $b['tech_name'] : $b['customer_name'];
$otherPhone = $me['type'] === 'customer' ? $b['tech_phone'] : $b['customer_phone'];
$quick = $me['type'] === 'customer' ? ['Kahan pohanche?', 'Main bahar khara hoon', 'Gate number 2 par aayein', 'Shukriya!'] : ['Main raste mein hoon', '5 minute mein pohanch raha hoon', 'Main pohanch gaya hoon', 'Location bhej dein'];
$right = '<a href="' . e(url('call.php?booking=' . $b['id'])) . '" class="grid h-10 w-10 place-items-center rounded-full bg-emerald-500 text-white" aria-label="App call"><i class="fa-solid fa-phone"></i></a>';
app_header($other, ['back' => $back . $b['id'], 'bare' => true, 'title_right' => $right]);
?>
<div class="flex h-[calc(100dvh-68px)] flex-col">
  <div class="bg-amber-50 px-4 py-2 text-center text-[11px] font-semibold text-amber-800"><i class="fa-solid fa-shield-halved"></i> Order #<?= (int)$b['id'] ?> · Order mukammal hone par ye chat band ho jayegi</div>
  <div id="msgs" class="flex-1 space-y-2 overflow-y-auto px-4 py-4"></div>
  <div class="no-scrollbar flex gap-2 overflow-x-auto px-4 pb-2">
    <?php foreach ($quick as $qr): ?><button type="button" class="quick flex-none rounded-full bg-white px-3 py-2 text-xs font-bold text-ink shadow-sm ring-1 ring-slate-200"><?= e($qr) ?></button><?php endforeach; ?>
  </div>
  <form id="sendForm" class="flex items-end gap-2 border-t border-slate-100 bg-white px-3 pb-[max(12px,env(safe-area-inset-bottom))] pt-3">
    <textarea id="msg" rows="1" maxlength="1000" class="max-h-28 flex-1 resize-none rounded-3xl bg-slate-100 px-4 py-3 font-medium outline-none" placeholder="Message likhein…"></textarea>
    <button class="grid h-12 w-12 flex-none place-items-center rounded-full bg-brand-400 text-ink shadow" aria-label="Send"><i class="fa-solid fa-paper-plane"></i></button>
  </form>
</div>
<?php ob_start(); ?>
<script>
(function () {
  var BID = <?= (int)$b['id'] ?>, last = 0, box = document.getElementById('msgs'), busy = false;
  function add(m) {
    var wrap = document.createElement('div');
    wrap.className = 'flex ' + (m.mine ? 'justify-end' : 'justify-start');
    wrap.innerHTML = '<div class="max-w-[78%] rounded-3xl px-4 py-2.5 shadow-sm ' + (m.mine ? 'rounded-br-md bg-ink text-white' : 'rounded-bl-md bg-white text-slate-800') + '"><p class="whitespace-pre-wrap break-words text-[15px]"></p><p class="mt-1 text-right text-[10px] ' + (m.mine ? 'text-slate-300' : 'text-slate-400') + '">' + m.time + '</p></div>';
    wrap.querySelector('p').textContent = m.text;
    box.appendChild(wrap);
  }
  var first = true;
  function load() {
    if (busy) return; busy = true;
    BJ.api('api/chat.php?booking_id=' + BID + '&after=' + last).then(function (r) {
      busy = false;
      if (r.locked) { location.reload(); return; }
      if (!r.ok) return;
      var atBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 80;
      r.messages.forEach(function (m) { add(m); last = m.id; if (!m.mine && !first) BJ.ding(); });
      if (r.messages.length && (atBottom || first)) box.scrollTop = box.scrollHeight;
      first = false;
    });
  }
  function send(text) {
    text = text.trim(); if (!text) return;
    BJ.api('api/chat.php', { booking_id: BID, message: text }).then(function (r) { if (!r.ok) BJ.toast(r.error, 'error'); load(); });
  }
  document.getElementById('sendForm').onsubmit = function (e) { e.preventDefault(); var t = document.getElementById('msg'); send(t.value); t.value = ''; t.style.height = ''; };
  document.getElementById('msg').addEventListener('input', function () { this.style.height = 'auto'; this.style.height = this.scrollHeight + 'px'; });
  document.getElementById('msg').addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey && window.innerWidth > 700) { e.preventDefault(); document.getElementById('sendForm').requestSubmit(); } });
  document.querySelectorAll('.quick').forEach(function (q) { q.onclick = function () { send(q.textContent); }; });
  load();
  setInterval(function () { if (!document.hidden) load(); }, 2500);
})();
</script>
<?php app_footer('', ['no_nav' => true, 'scripts' => ob_get_clean()]); ?>
