# BulaoJi v2: Install / Upgrade guide

## 1. Pehle backup (sirf upgrade ke liye)
1. Hosting File Manager se purana poora folder download kar lein (backup).
2. phpMyAdmin > Export se database ka backup lein.

## 2. Files upload karein
**Sab se behtar: purane folder ki saari files delete kar ke nayi files upload karein.**
Purane v1 ke bahut se admin pages (masalan `admin/technician-approvals.php`, `admin/assignments.php`,
`db_test.php`) mein login check nahi tha. Agar wo server par reh gaye to koi bhi admin data dekh sakta hai.
`install.php` khud bata deta hai agar koi purani file abhi bhi maujood ho.

- XAMPP: ZIP ko `C:\xampp\htdocs\BulaoJi\` mein extract karein.
- Byethost / cPanel: ZIP ko `htdocs` (ya `public_html`) mein upload kar ke Extract karein.
- Folders `storage/` aur `uploads/` writable hon (permission 755).

## 3. Database settings
`core/config.example.php` ko copy kar ke `core/config.local.php` banayein aur bharein:

| Setting | XAMPP | Byethost |
|---|---|---|
| db_host | 127.0.0.1 | sql201.byethost10.com (control panel mein dekhein) |
| db_name | bulaoji | b10_XXXXXXXX_bulaoji |
| db_user | root | b10_XXXXXXXX |
| db_pass | (khaali) | aap ka DB password |

`cron_key` ko lamba random text kar dein. `base_url` khaali chhor dein (khud detect hota hai) ya
`https://aapki-site.com/` likh dein.

## 4. Installer chalayein
Browser mein kholein: `https://aapki-site.com/install.php`
- **Nayi install:** pehla admin (naam, phone, password) banayega.
- **Upgrade:** purana data (users, technicians, bookings, chat) mehfooz rehta hai, sirf naye tables/columns add hote hain.
  Purane accounts ke plain-text passwords pehli login par khud secure hash mein badal jate hain.
  Agar admin ka password abhi bhi `admin123` hai to login ke baad usay badalna lazmi hai.
- Install ke baad `install.php` delete kar dein.

Aage jab bhi naya update upload karein, database khud update ho jata hai (koi SQL chalane ki zaroorat nahi).

## 5. Admin mein pehle ye karein
1. **Settings:** commission % (default 10), suspension ka waqt (default subah 9 baje), fee bhejne ke JazzCash/Easypaisa/bank accounts, contact details, donation accounts.
2. **Services & fares:** har service ka base fare, per km rate aur minimum fare.
3. **Home page editor:** home page ke sections edit karein. Right side par live preview hai, preview mein kisi section par click karein to wahi edit ho jata hai.
4. **Pages / Blog / App banners.**

## 6. HTTPS zaroori hai
Live location (GPS) aur in-app call (microphone) browsers sirf **https** par chalne dete hain
(localhost par test ho jata hai). Byethost free par SSL ke liye Cloudflare (free) ya paid plan istemal karein,
phir `.htaccess` mein "force HTTPS" wali lines uncomment kar dein.

## 7. Rozana platform fee check (cron)
Ye bina cron ke bhi chalta hai (site use hone par har 10 minute mein khud chalta hai).
Zyada pakka karne ke liye cron lagayein, har 30 minute:
- cPanel: `php /home/USER/public_html/cron/nightly-fees.php`
- Byethost free (cron nahi hota): https://cron-job.org par ye URL har 30 minute: `https://aapki-site.com/cron/nightly-fees.php?key=AAP_KA_CRON_KEY`

**Rule:** har mukammal order par commission technician ke wallet mein likha jata hai. Technician raat ko fee bhej kar
Wallet mein transaction ID / screenshot submit karta hai. Admin **Finance** page par approve karta hai.
Agle din `fee_check_hour` (default 9 AM) ke baad jis technician ki pichle din ki fee approve nahi hui,
us ka account band ho jata hai aur app par likha aata hai: *"Suspended: You have not paid the platform fee."*
Admin payment approve karte hi account khud chalu ho jata hai.

## 8. Optional keys (aap ko khud lena hoga)
| Feature | Kya chahiye | Kahan daalein |
|---|---|---|
| Verification emails | SMTP (Gmail App Password, Zoho, ya hosting email). Byethost free SMTP block karta hai, Brevo/Zoho SMTP istemal karein | `core/config.local.php` smtp_* |
| Push notifications (app band ho tab bhi) | Firebase project: Web app config + VAPID key + service account JSON | `core/config.local.php` fcm_* aur `storage/firebase-service-account.json` |
| Calls har network par | TURN server (Metered.ca free tier ya Twilio) | `core/config.local.php` turn_* |

Bina keys ke bhi: in-app notifications (awaaz + browser notification jab app khuli ho), in-app call (zyada tar Wi-Fi/4G par),
aur normal phone call ka button kaam karte hain. Admin > Settings mein neeche har key ka status aur "Test email" button hai.

## 9. Maps
Maps OpenStreetMap (free, koi key nahi) se aate hain. Zyada traffic par OSM ke rules ke mutabiq
apna tile provider (masalan MapTiler/Stadia free tier) `assets/app.js` mein `BJ.map` ke andar badal dein.

## 10. Folder structure
```
index.php about.php contact.php complaint.php donate.php blog.php post.php page.php   public website
login.php register.php logout.php install.php chat.php call.php                       shared
customer/     customer app (home, request, live ride, history, profile)
technician/   technician app (register + documents, requests feed, job, wallet, history)
admin/        admin panel (dashboard, live map, orders, technicians, finance, CMS, settings)
api/          JSON endpoints used by the apps
core/         config, database schema, business logic, layouts (blocked from web)
cron/         nightly-fees.php
assets/       css, js, icons, vendor libraries (Font Awesome, Leaflet, Quill) bundled locally
uploads/      public/ (images) and private/ (CNIC, payment proofs: only admins can open)
storage/      logs, lock files (blocked from web)
```
