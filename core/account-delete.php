<?php
/**
 * Account deletion (Google Play requirement).
 * Personal data is removed: name, phone, email, CNIC, documents, photos, location, push tokens, chats, contacts.
 * Orders, wallet and fee rows stay for accounting, linked only to an anonymous "Deleted user" record.
 */

/** Why this account cannot be deleted right now, or null. */
function account_delete_blocker(string $type, int $id): ?string
{
    $col = $type === 'technician' ? 'technician_id' : 'customer_id';
    $active = q_val("SELECT id FROM bookings WHERE $col = ? AND status IN ('searching','booked','accepted','arrived','in_progress') LIMIT 1", [$id]);
    if ($active) {
        return 'First complete or cancel your ongoing / scheduled order #' . $active . ' first.';
    }
    return null;
}

function account_delete(string $type, int $id): void
{
    if (!in_array($type, ['customer', 'technician'], true)) {
        throw new RuntimeException('This account cannot be deleted from here.');
    }
    $files = [];
    $anonPhone = 'deleted-' . $id . '-' . bin2hex(random_bytes(4));
    $deadPass = password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT);
    av_forget($type, $id); // removes verification reports and OCR text (hashes of a blocked account stay)
    $pdo = db();
    $pdo->beginTransaction();
    try {
        if ($type === 'technician') {
            $t = q_one('SELECT avatar FROM technicians WHERE id = ?', [$id]);
            if (!$t) {
                throw new RuntimeException('Account not found.');
            }
            $files[] = $t['avatar'];
            foreach (q('SELECT file_path FROM technician_documents WHERE technician_id = ?', [$id])->fetchAll() as $d) {
                $files[] = $d['file_path'];
            }
            q('DELETE FROM technician_documents WHERE technician_id = ?', [$id]);
            q("UPDATE technicians SET name = 'Deleted technician', phone = ?, email = NULL, cnic = NULL, experience = NULL, city = NULL,
                   avatar = NULL, password = ?, is_online = 0, current_lat = NULL, current_lng = NULL, last_seen_at = NULL,
                   emergency_contact = NULL, payout_account = NULL, referral_code = NULL, admin_note = NULL, warning_note = NULL,
                   status = 'deleted', suspended_reason = 'Account deleted by user'
               WHERE id = ?", [$anonPhone, $deadPass, $id]);
            q("UPDATE booking_offers SET status = 'withdrawn' WHERE technician_id = ? AND status IN ('pending','countered')", [$id]);
            q("UPDATE payout_requests SET account = '(deleted)' WHERE technician_id = ?", [$id]);
            foreach (q('SELECT proof_path FROM fee_payments WHERE technician_id = ? AND proof_path IS NOT NULL', [$id])->fetchAll() as $p) {
                $files[] = $p['proof_path'];
            }
            q('UPDATE fee_payments SET proof_path = NULL WHERE technician_id = ?', [$id]);
        } else {
            $u = q_one("SELECT avatar, role FROM users WHERE id = ?", [$id]);
            if (!$u || $u['role'] !== 'customer') {
                throw new RuntimeException('Account not found.');
            }
            $files[] = $u['avatar'];
            foreach (q('SELECT customer_image_path FROM bookings WHERE customer_id = ? AND customer_image_path IS NOT NULL', [$id])->fetchAll() as $b) {
                $files[] = $b['customer_image_path'];
            }
            q("UPDATE users SET name = 'Deleted user', phone = ?, email = NULL, password = ?, avatar = NULL,
                   emergency_contact = NULL, referral_code = NULL, status = 'deleted'
               WHERE id = ?", [$anonPhone, $deadPass, $id]);
            q("UPDATE bookings SET customer_address = '(deleted)', customer_lat = 0, customer_lng = 0, customer_live_lat = NULL,
                   customer_live_lng = NULL, problem_details = '(deleted)', customer_image_path = NULL, route_polyline = NULL
               WHERE customer_id = ?", [$id]);
        }
        // shared personal data
        q('DELETE FROM push_tokens WHERE user_type = ? AND user_id = ?', [$type, $id]);
        q('DELETE FROM chat WHERE (sender_type = ? AND sender_id = ?) OR (receiver_type = ? AND receiver_id = ?)', [$type, $id, $type, $id]);
        q('DELETE FROM calls WHERE (caller_type = ? AND caller_id = ?) OR (callee_type = ? AND callee_id = ?)', [$type, $id, $type, $id]);
        q('UPDATE sos_alerts SET lat = NULL, lng = NULL, message = NULL WHERE user_type = ? AND user_id = ?', [$type, $id]);
        q('DELETE FROM notifications WHERE user_type = ? AND user_id = ?', [$type, $id]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    foreach (array_filter($files) as $f) {
        delete_upload($f);
    }
    if (function_exists('notify_admins')) {
        notify_admins('Account deleted', ucfirst($type) . ' #' . $id . ' deleted their account.', $type === 'technician' ? 'admin/technicians.php' : 'admin/customers.php');
    }
}

/** Logs the current browser out completely. */
function logout_now(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/** The delete box shown on both profile pages. */
function account_delete_box(): string
{
    return '<details class="card mt-4 p-5" id="delete-account"><summary class="cursor-pointer font-bold text-rose-600"><i class="fa-solid fa-user-xmark mr-1"></i> Delete account</summary>'
        . '<p class="mt-3 text-sm text-slate-600">Your name, phone, email, CNIC, documents, photos, location and chats will be deleted. Order and payment records are kept without your name for 1 year (for legal and fraud reasons). Any money left in your wallet will not be returned, so withdraw it first. This cannot be undone.</p>'
        . '<form method="post" action="' . e(url('delete-account.php')) . '" class="mt-3 grid gap-3" onsubmit="return confirm(\'Are you sure? The account will be deleted forever.\')">' . csrf_field()
        . '<input type="hidden" name="action" value="delete"><input class="field" type="password" name="password" placeholder="Enter your password" required autocomplete="current-password">'
        . '<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="sure" value="1" required> Yes, delete my account</label>'
        . '<button class="btn bg-rose-600 text-white hover:bg-rose-700">Delete account</button></form>'
        . '<p class="mt-2 text-xs text-slate-500">Forgot password? <a class="underline" href="' . e(url('delete-account.php')) . '">Send a request here</a>.</p></details>';
}
