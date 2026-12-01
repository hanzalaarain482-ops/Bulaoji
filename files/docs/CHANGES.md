# Developer API + MCP server

1. **MCP server** at `/mcp/` with read-only tools for orders and technicians (see docs/DEVELOPER-API.md).
2. **Developer accounts** at `/developer/`: request access, and after the super admin approves, create API keys.
3. **Admin > Developers > API directory** (super admin only): approve/reject/block developers, revoke keys,
   on/off switch for the whole API and for each tool, usage counts. Off by default.

# App Features, auto messages, time-of-day pricing

1. **Admin > App Features** (big colourful block at the top of the sidebar): every feature of the app as a colourful card
   with an on/off switch, category tabs and search. Each card opens its own page with the feature's settings and the
   API keys it uses (saved in the same place as App Settings > Integrations). New Features from nf_list() show up automatically.
2. **Auto message:** when a technician gets an order (offer accepted, or a scheduled order starts) the customer gets
   "I'm coming" in chat, in Urdu for customers using the app in Urdu, otherwise English. Texts editable, on by default.
3. **Time-of-day pricing** (off by default): morning, office hours, afternoon, evening rush and late night, each with its
   own times and a + / - percent or fixed Rs change. While its Late night slot is on, the night part of surge is skipped.

# BulaoJi v3: kya naya hai

1. **Online payment + wallet:** JazzCash, Easypaisa, Safepay (sandbox/live switch). Customer wallet (top-up, order payment,
   cancel par refund). Technician earnings wallet: online/wallet/promo raqam aati hai, platform fee khud kat jati hai, withdraw request.
   Keys: Admin > Integrations. Testing mode mein "Demo payment" bhi.
2. **SOS button** (customer + technician): admin ko alert + push, emergency contact ko SMS, WhatsApp/SMS share, 15 call. Admin > SOS.
3. **Promo codes** (Admin > Promos) aur **referral** (customer: dono ko Rs 100 pehle order ke baad; technician: 5 jobs par fee maaf).
4. **Urdu interface** (header mein اردو / EN button), Nastaleeq font, RTL.
5. **OTP login** SMS ya WhatsApp se (Admin > Settings > OTP on/off). Signup par OTP lazmi bhi kar sakte hain.
6. **Number masking:** chat mein numbers chhup jate hain; Twilio voice number ho to call bhi bridge hoti hai.
7. **Surge pricing:** raat (time settings) aur barish (dashboard toggle ya OpenWeather auto).
8. **Scheduled booking:** "Baad mein" se date/time; technician ke "Upcoming"; waqt se pehle khud active; reminders.
9. **Technician monthly plans** (Admin > Plans): kam commission, online ya admin se activate.
10. **Before/after photos** (settings se lazmi).
11. **Bronze / Silver / Gold** levels (Gold ko request pehle), kam rating / zyada cancel par warning aur auto-block.
12. **Firebase push** (service account JSON, HTTP v1).
13. **Google Maps route + ETA** (key na ho to OSRM / seedhi line).
14. **Refund policy** aur **Cancellation policy** pages, Terms update.

Database khud update hoti hai (schema v12) pehli request par.

# BulaoJi v2: kya badla

## Naya (customer + technician app)
- inDrive style request: service chunein, map par pin, masla + photo, **system qeemat suggest karta hai**
  (base fare + per km x qareeb ke online technician ka faasla), customer apni qeemat rakh sakta hai.
- Qareeb ke online technicians ko request jati hai (radius settings se). Technician accept kare ya apni qeemat bheje,
  customer accept / counter / reject kare, jo pehle accept kare order us ka (dono taraf se bargaining).
- Accept ke baad **dono ki live location** map par, ETA, Google Maps navigation.
- **Chat** (quick replies) aur **in-app call** (WebRTC) + normal phone call button, dono taraf se.
  Incoming call par poori screen par ghanti.
- Order mukammal / cancel hote hi **chat hamesha ke liye band**, order History mein, history mein chat nahi dikhti.
- Rating & review, technician ka order chhorna (request dobara market mein chali jati hai).
- Technician sign-up with **CNIC front/back, selfie, certificate**; admin verify kare to **email + notification**.
- **Platform fee wallet:** rozana commission, payment proof upload, admin approve, warna agle din auto-suspend
  "Suspended: You have not paid the platform fee".
- Notifications: in-app (awaaz + vibration + browser notification), Firebase push (keys dein to), PWA install.

## Website + CMS
- Home (CMS sections, live preview editor), About, Contact, Complaint (guest bhi), Donate, Blog, custom pages.
- Admin: dashboard, live map, orders (offers + chat log), technicians, customers, finance (CSV export),
  donations, complaints (jawab), contact messages, reviews, home editor, pages, blog, app banners,
  services & fares, settings, admin users.

## Security fixes
- Har admin/customer/technician page par role check (pehle zyada tar admin pages khule the).
- CSRF token har form aur API par; login rate-limit; session cookie HttpOnly/SameSite; session regenerate.
- Plain-text passwords khatam (purane login par khud hash ho jate hain); default `admin123` badalna lazmi.
- Install ke liye admin password khud set hota hai; `install.php` lock ho jata hai.
- Uploads: asal file type check, random naam, `uploads/` mein PHP nahi chal sakti, CNIC/proofs `uploads/private` mein (sirf admin).
- `core/`, `storage/`, `docs/` web se blocked; `db_test.php` hata diya; CMS HTML sanitize.
- Chat/calls/location sirf order ke participants ke liye; ID badal kar kisi aur ka order nahi dikhta.

## Hataye gaye / replace hue (v1)
`booking/*` wizard, `chat/*`, `admin-users/*`, `reports/*`, `technicians/*`, `services/*`, `classes/*`,
`middleware/*`, `includes/*`, `public/*`, `config/*`, `config.php`, `db_test.php`, purane `admin/*`,
`customer/*`, `technician/*` pages, aur khaali placeholder files. Database tables wohi hain (sirf naye add hue).
