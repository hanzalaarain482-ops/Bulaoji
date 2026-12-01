<?php
/**
 * In-app voice call (WebRTC, browser to browser). ?booking=ID starts a call, ?id=CALL answers one.
 * Needs HTTPS on the live site (browsers allow the microphone only on https or localhost).
 */
require_once __DIR__ . '/core/bootstrap.php';
$me = require_role(['customer', 'technician']);
$callId = input_int('id');
$mode = 'outgoing';
if ($callId > 0) {
    $c = q_one('SELECT * FROM calls WHERE id = ? AND callee_type = ? AND callee_id = ?', [$callId, $me['type'], $me['id']]);
    if (!$c) {
        flash('error', 'Call not connected.');
        redirect(home_for($me['type']));
    }
    $b = booking_for((int)$c['booking_id'], $me);
    $mode = 'incoming';
    if ($c['status'] !== 'ringing') {
        flash('error', 'This call has ended.');
        redirect(($me['type'] === 'customer' ? 'customer/ride.php?id=' : 'technician/job.php?id=') . $c['booking_id']);
    }
} else {
    $b = booking_for(input_int('booking'), $me);
}
if (!$b || !$b['technician_id'] || !in_array($b['status'], BJ_ACTIVE_STATUSES, true)) {
    flash('error', 'Calls are only possible during an active order.');
    redirect(home_for($me['type']));
}
$other = $me['type'] === 'customer' ? $b['tech_name'] : $b['customer_name'];
$otherPhone = $me['type'] === 'customer' ? $b['tech_phone'] : $b['customer_phone'];
$back = ($me['type'] === 'customer' ? 'customer/ride.php?id=' : 'technician/job.php?id=') . $b['id'];
$ice = [['urls' => ['stun:stun.l.google.com:19302', 'stun:stun1.l.google.com:19302']]];
if (ikey('turn_url') !== '') {
    $ice[] = ['urls' => ikey('turn_url'), 'username' => ikey('turn_user'), 'credential' => ikey('turn_pass')];
}
app_header('Call', ['no_topbar' => true, 'bare' => true]);
?>
<div class="flex min-h-[100dvh] flex-col items-center justify-between bg-gradient-to-b from-ink to-ink-900 px-8 py-12 text-white">
  <div class="mt-10 text-center">
    <div id="avatar" class="mx-auto grid h-32 w-32 place-items-center rounded-full bg-white/10 text-5xl font-extrabold text-brand-400 ring-8 ring-white/5"><?= e(mb_substr((string)$other, 0, 1)) ?></div>
    <h1 class="mt-6 text-3xl font-extrabold"><?= e($other) ?></h1>
    <p id="status" class="mt-2 text-slate-300"><?= $mode === 'incoming' ? 'Incoming call…' : 'Connecting…' ?></p>
    <p id="timer" class="mt-1 font-mono text-lg text-brand-300"></p>
  </div>
  <audio id="remote" autoplay playsinline></audio>
  <div class="w-full max-w-xs">
    <div id="incomingBtns" class="<?= $mode === 'incoming' ? 'flex' : 'hidden' ?> justify-between">
      <button id="reject" class="grid h-16 w-16 place-items-center rounded-full bg-rose-500 text-2xl shadow-lg" aria-label="Reject"><i class="fa-solid fa-phone-slash"></i></button>
      <button id="accept" class="grid h-16 w-16 place-items-center rounded-full bg-emerald-500 text-2xl shadow-lg bj-shake" aria-label="Accept"><i class="fa-solid fa-phone"></i></button>
    </div>
    <div id="liveBtns" class="<?= $mode === 'incoming' ? 'hidden' : 'flex' ?> items-center justify-between">
      <button id="mute" class="grid h-14 w-14 place-items-center rounded-full bg-white/10 text-xl" aria-label="Mute"><i class="fa-solid fa-microphone"></i></button>
      <button id="hang" class="grid h-16 w-16 place-items-center rounded-full bg-rose-500 text-2xl shadow-lg" aria-label="End call"><i class="fa-solid fa-phone-slash"></i></button>
      <?php if (masking_on() && masked_calls_ready()): ?>
      <button type="button" onclick="BJ.maskedCall(<?= (int)$b['id'] ?>)" class="grid h-14 w-14 place-items-center rounded-full bg-white/10 text-xl" aria-label="Private phone call"><i class="fa-solid fa-user-shield"></i></button>
      <?php elseif (!masking_on()): ?>
      <a href="tel:<?= e($otherPhone) ?>" class="grid h-14 w-14 place-items-center rounded-full bg-white/10 text-xl" aria-label="Normal phone call"><i class="fa-solid fa-mobile-screen"></i></a>
      <?php else: ?><span class="h-14 w-14"></span><?php endif; ?>
    </div>
    <?php if (masking_on() && masked_calls_ready()): ?>
    <p class="mt-6 text-center text-xs text-slate-400">No sound? <button type="button" onclick="BJ.maskedCall(<?= (int)$b['id'] ?>)" class="font-bold text-brand-300 underline">Make a private phone call</button> (number stays hidden)</p>
    <?php elseif (!masking_on()): ?>
    <p class="mt-6 text-center text-xs text-slate-400">No sound? <a href="tel:<?= e($otherPhone) ?>" class="font-bold text-brand-300 underline">Make a normal phone call</a></p>
    <?php endif; ?>
  </div>
</div>
<?php ob_start(); ?>
<script>
(function () {
  var MODE = <?= json_encode($mode) ?>, BOOKING = <?= (int)$b['id'] ?>, CALL = <?= (int)$callId ?>, BACK = BJ.url(<?= json_encode($back) ?>);
  var ICE = <?= json_encode($ice, JSON_UNESCAPED_SLASHES) ?>;
  var pc = null, stream = null, pollT = null, startedAt = null, tickT = null, ended = false, answerSet = false;
  var statusEl = document.getElementById('status');
  function setStatus(t) { statusEl.textContent = t; }

  function gather() {
    return new Promise(function (res) {
      if (pc.iceGatheringState === 'complete') return res();
      var done = false, fin = function () { if (!done) { done = true; res(); } };
      pc.addEventListener('icegatheringstatechange', function () { if (pc.iceGatheringState === 'complete') fin(); });
      setTimeout(fin, 3500);
    });
  }
  function setup() {
    return navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } }).then(function (s) {
      stream = s;
      pc = new RTCPeerConnection({ iceServers: ICE });
      s.getTracks().forEach(function (t) { pc.addTrack(t, s); });
      pc.ontrack = function (e) { document.getElementById('remote').srcObject = e.streams[0]; };
      pc.onconnectionstatechange = function () {
        if (pc.connectionState === 'connected') { connected(); }
        if (pc.connectionState === 'failed') { setStatus('Connection failed. Try a normal call.'); }
        if (pc.connectionState === 'disconnected') { setStatus('Connection is weak…'); }
      };
    });
  }
  function connected() {
    if (startedAt) return;
    BJ.stopRing(); startedAt = Date.now(); setStatus('Connected');
    tickT = setInterval(function () { var s = Math.floor((Date.now() - startedAt) / 1000); document.getElementById('timer').textContent = String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0'); }, 1000);
  }
  function finish(msg, notify) {
    if (ended) return; ended = true;
    BJ.stopRing(); clearInterval(pollT); clearInterval(tickT);
    if (notify && CALL) BJ.api('api/call.php', { action: 'end', call_id: CALL });
    if (stream) stream.getTracks().forEach(function (t) { t.stop(); });
    if (pc) pc.close();
    setStatus(msg || 'Call ended');
    setTimeout(function () { location.href = BACK; }, 1500);
  }
  function poll() {
    BJ.api('api/call.php?action=get&call_id=' + CALL).then(function (r) {
      if (!r.ok) return;
      if (['ended', 'rejected', 'missed'].indexOf(r.status) !== -1) { finish(r.status === 'rejected' ? 'Call rejected' : (r.status === 'missed' ? 'No answer' : 'Call ended'), false); return; }
      if (MODE === 'outgoing' && r.answer && !answerSet) {
        answerSet = true; setStatus('Connecting…');
        pc.setRemoteDescription({ type: 'answer', sdp: r.answer }).catch(function () { setStatus('Call could not connect'); });
      }
    });
  }
  function fail(e) {
    console.warn(e);
    var msg = location.protocol !== 'https:' && location.hostname !== 'localhost' ? 'The site must be on HTTPS for in-app calls.' : 'Allow microphone access.';
    setStatus(msg + ' Tap the normal call button.');
  }

  function outgoing() {
    setup().then(function () { return pc.createOffer(); }).then(function (o) { return pc.setLocalDescription(o); }).then(gather).then(function () {
      return BJ.api('api/call.php', { action: 'start', booking_id: BOOKING, sdp: pc.localDescription.sdp });
    }).then(function (r) {
      if (!r.ok) { setStatus(r.error || 'Call could not be made'); return; }
      CALL = r.call_id; setStatus('Ringing…');
      var ringback = setInterval(function () { if (startedAt || ended) clearInterval(ringback); else { try { var c = new (window.AudioContext || window.webkitAudioContext)(), o = c.createOscillator(), g = c.createGain(); o.frequency.value = 440; o.connect(g); g.connect(c.destination); g.gain.value = 0.05; o.start(); o.stop(c.currentTime + 0.8); } catch (e) {} } }, 3000);
      pollT = setInterval(poll, 1500);
      setTimeout(function () { if (!startedAt && !answerSet) finish('No answer', true); }, 45000);
    }).catch(fail);
  }
  function incoming() {
    BJ.startRing();
    document.getElementById('reject').onclick = function () { finish('Call rejected', true); };
    document.getElementById('accept').onclick = function () {
      BJ.stopRing();
      document.getElementById('incomingBtns').classList.add('hidden'); document.getElementById('liveBtns').classList.remove('hidden'); document.getElementById('liveBtns').classList.add('flex');
      setStatus('Connecting…');
      BJ.api('api/call.php?action=get&call_id=' + CALL).then(function (r) {
        if (!r.ok || r.status !== 'ringing' || !r.offer) { finish('The call has already ended', false); return; }
        return setup().then(function () { return pc.setRemoteDescription({ type: 'offer', sdp: r.offer }); })
          .then(function () { return pc.createAnswer(); }).then(function (a) { return pc.setLocalDescription(a); }).then(gather)
          .then(function () { return BJ.api('api/call.php', { action: 'answer', call_id: CALL, sdp: pc.localDescription.sdp }); })
          .then(function (res) { if (!res.ok) { finish(res.error, false); return; } pollT = setInterval(poll, 2000); });
      }).catch(fail);
    };
    pollT = setInterval(poll, 2000);
    if (location.search.indexOf('go=1') !== -1) document.getElementById('accept').click();
  }
  document.getElementById('hang').onclick = function () { finish('Call ended', true); };
  document.getElementById('mute').onclick = function () {
    if (!stream) return; var t = stream.getAudioTracks()[0]; t.enabled = !t.enabled;
    this.innerHTML = t.enabled ? '<i class="fa-solid fa-microphone"></i>' : '<i class="fa-solid fa-microphone-slash"></i>';
    this.classList.toggle('bg-white'); this.classList.toggle('text-ink');
  };
  window.addEventListener('pagehide', function () { if (!ended && CALL) navigator.sendBeacon && navigator.sendBeacon(BJ.url('api/call.php'), (function () { var f = new FormData(); f.append('action', 'end'); f.append('call_id', CALL); f.append('csrf', BJ.cfg.csrf); return f; })()); });
  if (MODE === 'outgoing') outgoing(); else incoming();
})();
</script>
<?php app_footer('', ['no_nav' => true, 'scripts' => ob_get_clean()]); ?>
