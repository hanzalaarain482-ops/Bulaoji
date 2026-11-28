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
