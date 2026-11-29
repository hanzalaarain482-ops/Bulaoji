# BulaoJi apps v1.3 (version code 4)

| File | Kis ke liye |
|---|---|
| BulaoJi-Customer.apk / BulaoJi-Partner.apk | Phone par seedha install kar ke test karein |
| BulaoJi-Customer.aab / BulaoJi-Partner.aab | Play Console (closed testing) par upload ke liye, upload key se signed |
| BulaoJi-android-source-v1.3.zip | Code |

## Naya kya hai
- App khulte hi 2 second ka loader: logo, bar aur awaaz. Phone silent / vibrate par ho to awaaz nahi.
- Har naya order (nayi request, offer, booking update) alag notification, "cha-ching" awaaz ke saath,
  sab ek "Orders" group mein. App khuli ho tab bhi wohi awaaz. Chat / account wali baaton par chhoti "ding".
- Ek notification kabhi do dafa nahi bajti.
- App band ho tab bhi har ~15 minute check. Technician online ho ya order chal raha ho to har 8 second.
  Bilkul foran (app poori band ho tab bhi) ke liye Firebase keys chahiye.
- Security: sirf HTTPS aur phone ke apne certificates, app ka data backup / naye phone mein copy nahi hota,
  login / sign-up / OTP / payment screens ka screenshot nahi hota, doosri websites app ke andar ke features
  istemal nahi kar saktin, Safe Browsing on, khatarnaak links bahar nahi khulte.

## Play Store
Naye AAB version code 4 hain. Play Console > Testing > Closed testing > Create new release > dono AAB upload.
