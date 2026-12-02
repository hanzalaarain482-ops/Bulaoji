# AI verification and fraud detection

On/off switch: **Admin > App Features > AI verification + fraud detection** (off until you turn it on).
Admin page: **Admin > People > AI Verification Center** (`admin/ai-verification.php`).
User page: **My verification** (`my-verification.php`), linked from the customer profile and the technician documents page.
Tables are created on first use (setting `av_schema`).

## What is checked
| Check | How | Result |
|---|---|---|
| Phone, email, CNIC used by another account | Live tables + a hashed index of every value an account has used (HMAC-SHA256) | Duplicate (high). Same person as customer and technician is only a note |
| Matches a blocked / suspended account | Same lookups, account status | Suspicious Activity |
| Matches an application rejected before | Same lookups | Manual review |
| Name + father's name + date of birth together | Exact match on all three. A name alone is never a flag | Manual review |
| Same file on another account | SHA-256 | Duplicate |
| Near-copy image (resized / re-saved) | 64-bit dHash, Hamming distance (default max 6) | Manual review. Not proof of identity |
| Missing / rejected required documents | Technician verification rules | Documents Incomplete |
| Low resolution, blurry | Pixel size, variance of the Laplacian | Low notes |
| Editing app in file metadata | Photoshop, Canva, PicsArt ... in the file header | Manual review |
| OCR (needs a key and the technician's permission) | Google Cloud Vision or OCR.space | CNIC number, name, date of birth vs the form, expired documents, old police certificate |
| Many sign-ups from one network in 24 h | Hashed IP | Low note |

Statuses: Pending Verification, Basic Checks Passed, Duplicate Information Detected, Suspicious Activity, Documents Incomplete,
Manual Review Required, Official Verification Pending, Approved, Rejected by Authorized Reviewer.
Only a reviewer can set Approved or Rejected. Nothing is rejected automatically.
**Official Verification Pending** stays until a reviewer records an official check (e.g. NADRA Verisys reference, police letter).
By default a technician cannot be approved here before that (setting).

## Keys (core/config.local.php or environment variables)
```php
'base44_api_key'    => '...',          // or env BULAOJI_BASE44_KEY
'base44_endpoint'   => 'https://nexus-burrowing-core-ai.base44.app/api/v1/chat',  // default
'ocr_provider'      => 'google',       // google | ocrspace
'google_vision_key' => '...',          // or env BULAOJI_GOOGLE_VISION_KEY
'ocrspace_key'      => '...',          // or env BULAOJI_OCRSPACE_KEY
'av_secret'         => '64+ random chars', // optional; otherwise generated once in storage/av-secret.php
```
Settings > **Test connection** sends a harmless message to Base44 from your server and shows the raw reply,
so you can see what the endpoint accepts.

## Privacy
- Base44 only gets a de-identified summary: account type, sign-up source, status, document types, flag titles.
  No name, phone, email, CNIC, photo or document is sent.
- Documents go to the OCR service only when a key is set and the technician ticked the permission box (they can turn it off
  in My verification, which also deletes the stored text).
- OCR text is encrypted (libsodium) and deleted N days after a decision (default 365). Opening it is logged.
- Every automatic run, report view, decision, flag change, official check, message and appeal is in the audit log.
- City admins only see their city, and only customers / technicians if their franchise has that permission.
- Deleting an account removes its report, files and OCR text. Hashes of blocked or rejected accounts are kept so the
  same details are caught again.

## Runs
Right after sign-up and document upload (local checks), then OCR + Base44 in the 10-minute housekeeping.
Optional cron: `php cron/ai-verify.php` (or `cron/ai-verify.php?key=CRON_KEY`). Existing accounts are checked
automatically, 40 per run.

## Verdict and automatic decisions (Dec 2026)
Every account gets a **score out of 100**, a recommendation (**Approve / Reject / Needs a person**) and the reasons in plain words.
The report also lists every check that was done, passed ones included ("What the system checked").

Settings > **Automatic decisions**:
- **Off**: the system only recommends.
- **Approve clear accounts** (default): accounts with no problem and a score of at least 90 are approved by themselves.
  Technicians also need the CNIC card read by OCR and matching the form, and (if ticked) the official CNIC / police check.
- **Approve clear + reject clear fraud**: also rejects accounts that use a blocked account's details, or an older technician's
  CNIC together with the same document file. The newer account is the copy; the older one is never rejected for it.
- Everything else goes to a person. Every automatic decision is in the audit log, shows "automatically" in the report,
  and **Undo automatic decision** gives it back to a person (the system then only recommends for that account).
- If a new problem shows up later, an automatic approval is removed by itself and admins get a notification.
- Optional: "Also open the technician's account" approves the technician account too (not with 3-step verification or an open training test).
