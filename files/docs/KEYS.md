# Third-party keys (Admin > Integrations mein daalein)

Koi bhi key na ho to woh feature khud band rehta hai, baqi app chalti rahti hai.

| Feature | Kahan se milegi | Fields |
|---|---|---|
| Safepay | getsafepay.com > Developer (sandbox pehle) | API key, Secret key, Webhook secret. Webhook URL: `https://<domain>/pay/webhook.php` |
| JazzCash | sandbox.jazzcash.com.pk (merchant account) | Merchant ID, Password, Integrity salt. Return URL: `https://<domain>/pay/return.php` (app khud har payment ke saath bhejti hai) |
| Easypaisa | Easypay merchant portal | Store ID, Hash key, API username/password, Account no. Return URL: `https://<domain>/pay/return.php` |
| SMS OTP | Twilio, ya local SMS API (URL with {phone} {message}) | Twilio SID, Token, SMS from |
| WhatsApp OTP | Meta WhatsApp Cloud API (approved authentication template) ya Twilio WhatsApp | Token, Phone number ID, Template name, Language |
| Masked calls | Twilio voice number | Twilio SID/Token + voice number |
| Firebase push | console.firebase.google.com > Project settings | Web config (apiKey, authDomain, projectId, senderId, appId), VAPID key, Service account JSON |
| Maps route/ETA | Google Cloud console (Directions API) | Maps API key |
| Barish surge (auto) | openweathermap.org | API key |
| In-app call (optional) | Koi TURN server (e.g. metered.ca) | URL, user, password |
