/* BulaoJi Urdu interface: translates the Roman Urdu / English UI text into Urdu script.
   Works on page text, placeholders, titles and anything added later (live updates, toasts).
   Elements (and their children) with class "bj-notr" are left as they are (names, codes, numbers). */
(function () {
  'use strict';
  if (document.documentElement.lang !== 'ur') return;

  var D = {
    // v4 new features
    'Mahana packages': 'ماہانہ پیکج', 'Mere favourite': 'میرے پسندیدہ', 'Loyalty points': 'لائلٹی پوائنٹس', 'Meri qistein': 'میری قسطیں',
    'Meri kamai': 'میری کمائی', 'Spare parts': 'اسپیئر پارٹس', 'Training': 'ٹریننگ', 'WhatsApp par booking karein': 'واٹس ایپ پر بکنگ کریں',
    'Likhna mushkil? Bol kar batayein': 'لکھنا مشکل؟ بول کر بتائیں', 'Aaj ka target': 'آج کا ہدف', 'Mere points': 'میرے پوائنٹس',
    'Mere orders': 'میرے آرڈرز', 'Order karein': 'آرڈر کریں', 'Dobara bulayein': 'دوبارہ بلائیں', 'Bulayein': 'بلائیں', 'Hatayein': 'ہٹائیں',
    'Favourite': 'پسندیدہ', 'Favourite technician': 'پسندیدہ ٹیکنیشن', 'Warranty': 'وارنٹی', 'Muft re-visit maangein': 'مفت دوبارہ وزٹ مانگیں',
    'Wallet se': 'والٹ سے', 'Cash / bank': 'کیش / بینک', 'Wallet se ada': 'والٹ سے ادا', 'Test shuru karein': 'ٹیسٹ شروع کریں',
    'Test jama karein': 'ٹیسٹ جمع کریں', 'Video kholein': 'ویڈیو کھولیں', 'Dekh li': 'دیکھ لی', 'Pichle 7 din': 'پچھلے 7 دن',
    'Mera rozana target (Rs)': 'میرا روزانہ ہدف (روپے)', 'Kitne': 'کتنے', 'Delivery ka pata': 'ڈیلیوری کا پتہ',
    // navigation and common
    'Home': 'ہوم', 'Orders': 'آرڈرز', 'Wallet': 'والٹ', 'Profile': 'پروفائل', 'History': 'ہسٹری', 'Login': 'لاگ ان',
    'Logout': 'لاگ آؤٹ', 'Sign up': 'سائن اپ', 'Sign up karein': 'سائن اپ کریں', 'Donate': 'عطیہ', 'About': 'ہمارے بارے میں',
    'Blog': 'بلاگ', 'Contact': 'رابطہ', 'Complaint': 'شکایت', 'Rabta': 'رابطہ', 'Save': 'محفوظ کریں', 'Update': 'اپڈیٹ',
    'Wapas': 'واپس', 'Bhejein': 'بھیجیں', 'Copy': 'کاپی', 'Pay': 'ادا کریں', 'Accept': 'قبول کریں', 'Chat': 'چیٹ',
    'Phone': 'فون', 'App call': 'ایپ کال', 'Navigate': 'راستہ دیکھیں', 'Notifications': 'نوٹیفکیشنز', 'Notification': 'نوٹیفکیشن',
    'Email': 'ای میل', 'Email (optional)': 'ای میل (اختیاری)', 'Password': 'پاس ورڈ', 'Mobile number': 'موبائل نمبر',
    'Naam': 'نام', 'Poora naam': 'پورا نام', 'Shehar': 'شہر', 'Tajurba': 'تجربہ', 'Kaam': 'کام', 'Qeemat': 'قیمت',
    'Raqam (Rs)': 'رقم (روپے)', 'Tareeqa': 'طریقہ', 'Cash': 'نقد', 'Online': 'آن لائن', 'Payment': 'ادائیگی', 'Timeline': 'ٹائم لائن',
    'Request': 'درخواست', 'Accepted': 'قبول ہو گیا', 'Mukammal': 'مکمل', 'Error': 'خرابی', 'Naya': 'نیا', 'Jobs': 'کام',
    'Customer': 'کسٹمر', 'Technician': 'ٹیکنیشن', 'Technicians': 'ٹیکنیشنز', 'Rating': 'ریٹنگ', 'Verification': 'تصدیق',
    'Documents': 'دستاویزات', 'Kharch': 'خرچ', 'Hisaab': 'حساب', 'Before': 'پہلے', 'After': 'بعد', '(lazmi)': '(لازمی)',
    'Sab dekhein': 'سب دیکھیں', 'Sab parhein': 'سب پڑھیں', 'Band karein': 'بند کریں', 'Chunein…': 'منتخب کریں…',
    'Service chunein': 'سروس منتخب کریں', 'Incoming call': 'آنے والی کال', 'Shukriya!': 'شکریہ!', 'Abhi': 'ابھی', 'Baad mein': 'بعد میں',
    'Zaban: اردو (Urdu)': 'زبان: اردو', 'Zaban': 'زبان',

    // SOS
    'SOS': 'ایس او ایس', 'SOS / Emergency': 'ایس او ایس / ایمرجنسی', 'Police': 'پولیس', 'par call': 'پر کال کریں',
    'Family ko WhatsApp': 'گھر والوں کو واٹس ایپ', 'SMS bhejein': 'ایس ایم ایس بھیجیں', 'BulaoJi support ko call': 'بلاؤجی سپورٹ کو کال',
    'Admin ko bata rahe hain…': 'ایڈمن کو اطلاع دی جا رہی ہے…', 'Emergency contact (SOS par SMS)': 'ایمرجنسی رابطہ (ایس او ایس پر ایس ایم ایس)',
    'BulaoJi call aa rahi hai': 'بلاؤجی کال آ رہی ہے',

    // customer home / request
    'Aaj aap ko kya chahiye?': 'آج آپ کو کیا چاہیے؟', 'Kya masla hai? Request daalein…': 'کیا مسئلہ ہے؟ درخواست ڈالیں…',
    'Apni qeemat, apni marzi': 'اپنی قیمت، اپنی مرضی', 'Technician ka offer pasand nahi? Apna offer bhejein!': 'ٹیکنیشن کی پیشکش پسند نہیں؟ اپنی پیشکش بھیجیں!',
    'Recent orders': 'حالیہ آرڈرز', 'Aap ka order chal raha hai': 'آپ کا آرڈر چل رہا ہے', 'Apni qeemat bhejein': 'اپنی قیمت بھیجیں',
    'Aap ka aik order pehle se chal raha hai.': 'آپ کا ایک آرڈر پہلے سے چل رہا ہے۔', 'Order history': 'آرڈر ہسٹری',
    'Technician aa raha hai': 'ٹیکنیشن آ رہا ہے', 'Technician dhoond rahe hain…': 'ٹیکنیشن ڈھونڈ رہے ہیں…',
    'Technician pohanch gaya!': 'ٹیکنیشن پہنچ گیا!', 'Bahar ja kar technician se milein': 'باہر جا کر ٹیکنیشن سے ملیں',
    'Kaam jari hai': 'کام جاری ہے', 'Kaam mukammal hone par order khatam hoga': 'کام مکمل ہونے پر آرڈر ختم ہوگا',
    'Offer accept ho gaya!': 'پیشکش قبول ہو گئی!', 'Ye order cancel ho gaya.': 'یہ آرڈر منسوخ ہو گیا۔', 'Order nahi mila.': 'آرڈر نہیں ملا۔',
    'Request qareeb ke technicians ko bhej di': 'درخواست قریب کے ٹیکنیشنز کو بھیج دی', 'Location load ho rahi hai…': 'لوکیشن لوڈ ہو رہی ہے…',
    'Qeemat thori barha kar dobara try karein.': 'قیمت تھوڑی بڑھا کر دوبارہ کوشش کریں۔', 'Order kyun chhor rahe hain?': 'آرڈر کیوں چھوڑ رہے ہیں؟',
    'Rating dein': 'ریٹنگ دیں', 'Tay shuda': 'طے شدہ', 'Pohanch gaya': 'پہنچ گیا', 'Kaam shuru': 'کام شروع',
    'Kaam se pehle': 'کام سے پہلے', 'Kaam ke baad': 'کام کے بعد', 'Kaam ki photos': 'کام کی تصاویر', 'Promo discount': 'پرومو رعایت',
    'Before photo': 'پہلے کی تصویر', 'After photo': 'بعد کی تصویر', 'Payment ho chuki hai. Shukriya!': 'ادائیگی ہو چکی ہے۔ شکریہ!',
    'Ye order band ho chuka hai, is ki chat ab nahi khul sakti.': 'یہ آرڈر بند ہو چکا ہے، اس کی چیٹ اب نہیں کھل سکتی۔',
    'Is order ki complaint karein': 'اس آرڈر کی شکایت کریں', 'Chat band': 'چیٹ بند', 'Scheduled (confirm)': 'شیڈول (کنفرم)',
    'Abhi rating nahi': 'ابھی ریٹنگ نہیں', 'Date aur waqt chunein.': 'تاریخ اور وقت منتخب کریں۔', 'Link copy ho gaya': 'لنک کاپی ہو گیا',
    'Location nahi mili. Map hila kar chunein.': 'لوکیشن نہیں ملی۔ نقشہ ہلا کر منتخب کریں۔',
    'Location on karein taa ke qareeb ke technician dikh sakein.': 'لوکیشن آن کریں تاکہ قریب کے ٹیکنیشن دکھ سکیں۔',
    'Internet connection check karein.': 'انٹرنیٹ کنکشن چیک کریں۔', 'Upload nahi hui': 'اپلوڈ نہیں ہوئی',
    'Photo upload ho rahi hai…': 'تصویر اپلوڈ ہو رہی ہے…', 'Photo lag gayi ✓': 'تصویر لگ گئی ✓', 'Offer bhej diya!': 'پیشکش بھیج دی!',
    'Aap ki qeemat bhej di gayi': 'آپ کی قیمت بھیج دی گئی', 'Notifications on ho gayi!': 'نوٹیفکیشنز آن ہو گئیں!',
    'Ye browser notifications support nahi karta.': 'یہ براؤزر نوٹیفکیشنز سپورٹ نہیں کرتا۔', 'Shabash! Order mukammal.': 'شاباش! آرڈر مکمل۔',
    'Online ada': 'آن لائن ادا', 'Wallet se ada': 'والٹ سے ادا', 'Demo payment (testing)': 'ڈیمو ادائیگی (ٹیسٹنگ)',

    // profile / wallet
    'Meri maloomat': 'میری معلومات', 'Password update': 'پاس ورڈ اپڈیٹ', 'Password badlein': 'پاس ورڈ بدلیں',
    'Complaint / Help': 'شکایت / مدد', 'Refund & cancellation policy': 'ریفنڈ اور منسوخی پالیسی', 'About BulaoJi': 'بلاؤجی کے بارے میں',
    'BulaoJi wallet': 'بلاؤجی والٹ', 'Order ki payment wallet se karein. Cancel hone par refund bhi yahin aata hai.': 'آرڈر کی ادائیگی والٹ سے کریں۔ منسوخ ہونے پر ریفنڈ بھی یہیں آتا ہے۔',
    'Paise dalein (top-up)': 'پیسے ڈالیں (ٹاپ اپ)', 'Top-up karein': 'ٹاپ اپ کریں', 'Dost ko bulao, Rs 100 kamao 🎁': 'دوست کو بلاؤ، 100 روپے کماؤ 🎁',
    'WhatsApp par bhejein': 'واٹس ایپ پر بھیجیں', 'Order payment': 'آرڈر ادائیگی', 'Admin adjustment': 'ایڈمن ایڈجسٹمنٹ',
    'Refund policy': 'ریفنڈ پالیسی', 'Cancellation policy': 'منسوخی پالیسی', 'Refund Policy': 'ریفنڈ پالیسی', 'Cancellation Policy': 'منسوخی پالیسی',
    'Privacy Policy': 'پرائیویسی پالیسی', 'Terms & Conditions': 'شرائط و ضوابط', 'Terms': 'شرائط', 'Refund': 'ریفنڈ', 'Promo code': 'پرومو کوڈ',
    'Referral code (optional)': 'ریفرل کوڈ (اختیاری)', 'Dost ko bulao (code:': 'دوست کو بلاؤ (کوڈ:',

    // technician
    'Aap online hain': 'آپ آن لائن ہیں', 'Aap offline hain': 'آپ آف لائن ہیں', 'Main pohanch gaya': 'میں پہنچ گیا',
    'Kaam shuru karein': 'کام شروع کریں', 'Account suspend hai': 'اکاؤنٹ معطل ہے', 'Account suspended': 'اکاؤنٹ معطل',
    'Documents check ho rahe hain': 'دستاویزات چیک ہو رہی ہیں', 'Application qubool nahi hui': 'درخواست قبول نہیں ہوئی',
    'Documents dobara upload karein ya support se rabta karein.': 'دستاویزات دوبارہ اپلوڈ کریں یا سپورٹ سے رابطہ کریں۔',
    'Online hone ke liye location on karein.': 'آن لائن ہونے کے لیے لوکیشن آن کریں۔',
    'Wallet & platform fee': 'والٹ اور پلیٹ فارم فیس', 'Platform fee baqi': 'پلیٹ فارم فیس باقی', 'Aaj ki fee': 'آج کی فیس',
    'Purani (overdue)': 'پرانی (واجب الادا)', 'Online kamai wallet': 'آن لائن کمائی والٹ', 'Plan lein': 'پلان لیں',
    'Wallet hisaab': 'والٹ حساب', 'Platform fee (auto)': 'پلیٹ فارم فیس (خودکار)', 'Online kamai': 'آن لائن کمائی',
    'Fee kahan bhejein?': 'فیس کہاں بھیجیں؟', 'Payment ki tasdeeq bhejein': 'ادائیگی کی تصدیق بھیجیں', 'Bank transfer': 'بینک ٹرانسفر',
    'Cash to office': 'دفتر میں نقد', 'Transaction ID': 'ٹرانزیکشن آئی ڈی', 'Screenshot lagayein': 'اسکرین شاٹ لگائیں',
    'Payment bhej di': 'ادائیگی بھیج دی', 'Hisaab (ledger)': 'حساب (لیجر)', 'Payment approve': 'ادائیگی منظور', 'Platform fee': 'پلیٹ فارم فیس',
    'Aap ka level:': 'آپ کا لیول:', 'Gold ko request sab se pehle, phir Silver, phir Bronze ko jati hai.': 'درخواست سب سے پہلے گولڈ، پھر سلور، پھر برونز کو جاتی ہے۔',
    'Technician dost ko bulao 🎁': 'ٹیکنیشن دوست کو بلاؤ 🎁', 'Withdraw account (JazzCash / Easypaisa / IBAN)': 'رقم نکلوانے کا اکاؤنٹ (جاز کیش / ایزی پیسہ / آئی بین)',
    'Profile photo': 'پروفائل تصویر', 'Monthly plan (kam commission)': 'ماہانہ پلان (کم کمیشن)', 'Documents & verification': 'دستاویزات اور تصدیق',
    'Support / complaint': 'سپورٹ / شکایت', 'Monthly plans': 'ماہانہ پلان', 'Abhi aap ka commission': 'ابھی آپ کا کمیشن',
    'Koi plan nahi (normal commission)': 'کوئی پلان نہیں (عام کمیشن)', 'Mere orders': 'میرے آرڈرز', 'Kul kamai': 'کل کمائی', 'Is hafte': 'اس ہفتے',
    'Cash mein plan lena ho to support se rabta karein, admin aap ko plan de dega.': 'نقد میں پلان لینا ہو تو سپورٹ سے رابطہ کریں، ایڈمن آپ کو پلان دے دے گا۔',
    'Account delete karein': 'اکاؤنٹ ڈیلیٹ کریں', 'Delete request bhejein': 'ڈیلیٹ کی درخواست بھیجیں', 'Haan, mera account delete kar dein': 'ہاں، میرا اکاؤنٹ ڈیلیٹ کر دیں', 'Apna password likhein': 'اپنا پاس ورڈ لکھیں',
    'Upcoming': 'آنے والے', 'Withdraw': 'رقم نکلوائیں', 'Withdraw request': 'رقم نکلوانے کی درخواست',

    // public / auth
    'Har service, aik tap par': 'ہر سروس، ایک ٹیپ پر', 'Gaari puncture? Bijli ka masla? BulaoJi!': 'گاڑی پنکچر؟ بجلی کا مسئلہ؟ بلاؤجی!',
    'Request daalein, apni qeemat batayein aur qareeb ka verified technician minton mein aap ke paas.': 'درخواست ڈالیں، اپنی قیمت بتائیں اور قریب کا تصدیق شدہ ٹیکنیشن منٹوں میں آپ کے پاس۔',
    'Service mangwayein': 'سروس منگوائیں', 'Hamari services': 'ہماری سروسز', 'Jo chahiye, aik tap par': 'جو چاہیے، ایک ٹیپ پر',
    'Kaise kaam karta hai?': 'کیسے کام کرتا ہے؟', 'Sirf 3 aasaan steps': 'صرف 3 آسان مراحل', 'Request daalein': 'درخواست ڈالیں',
    'Service chunein, masla likhein, location confirm karein.': 'سروس منتخب کریں، مسئلہ لکھیں، لوکیشن کنفرم کریں۔', 'Qeemat tay karein': 'قیمت طے کریں',
    'System qeemat suggest karta hai, technician offer karte hain, aap behtareen chunein.': 'سسٹم قیمت تجویز کرتا ہے، ٹیکنیشن پیشکش کرتے ہیں، آپ بہترین چنیں۔',
    'Live track karein': 'لائیو ٹریک کریں', 'Technician ko map par aata dekhein, chat ya call karein.': 'ٹیکنیشن کو نقشے پر آتا دیکھیں، چیٹ یا کال کریں۔',
    'BulaoJi kyun?': 'بلاؤجی کیوں؟', 'Verified technicians': 'تصدیق شدہ ٹیکنیشنز', 'Har technician ka CNIC aur documents check hote hain.': 'ہر ٹیکنیشن کا شناختی کارڈ اور دستاویزات چیک ہوتی ہیں۔',
    'Apni qeemat': 'اپنی قیمت', 'Tez service': 'تیز سروس', 'Qareeb ka technician, kam intezar.': 'قریب کا ٹیکنیشن، کم انتظار۔', '24/7 support': '24/7 سپورٹ',
    'Koi masla ho to complaint ya call karein.': 'کوئی مسئلہ ہو تو شکایت یا کال کریں۔', 'Avg. arrival': 'اوسط آمد', 'Abhi register karein': 'ابھی رجسٹر کریں',
    'Customers kya kehte hain': 'کسٹمرز کیا کہتے ہیں', 'Blog se': 'بلاگ سے', 'Complaint darj karein': 'شکایت درج کریں',
    'Khush aamdeed! 👋': 'خوش آمدید! 👋', 'Apne phone number se login karein.': 'اپنے فون نمبر سے لاگ ان کریں۔', 'Account nahi hai?': 'اکاؤنٹ نہیں ہے؟',
    'Account banayein': 'اکاؤنٹ بنائیں', 'Sirf 30 second. Phir aik tap mein service.': 'صرف 30 سیکنڈ۔ پھر ایک ٹیپ میں سروس۔',
    'Pehle se account hai?': 'پہلے سے اکاؤنٹ ہے؟', 'Technician banein': 'ٹیکنیشن بنیں', 'BulaoJi Partner banein': 'بلاؤجی پارٹنر بنیں',
    'Aap ki maloomat': 'آپ کی معلومات', 'Poora naam (CNIC wala)': 'پورا نام (شناختی کارڈ والا)', 'Aap ki service': 'آپ کی سروس',
    'CNIC number': 'شناختی کارڈ نمبر', 'CNIC front photo': 'شناختی کارڈ سامنے کی تصویر', 'CNIC back photo': 'شناختی کارڈ پیچھے کی تصویر',
    'Selfie (chehra saaf ho)': 'سیلفی (چہرہ صاف ہو)', 'Certificate / license (optional)': 'سرٹیفکیٹ / لائسنس (اختیاری)', 'Application bhejein': 'درخواست بھیجیں',
    'OTP se login': 'او ٹی پی سے لاگ ان', 'Password se login': 'پاس ورڈ سے لاگ ان', 'Code bhejein': 'کوڈ بھیجیں', 'Code': 'کوڈ',
    'Car Mechanic': 'کار مکینک', 'Bike Mechanic': 'بائیک مکینک', 'Electrician': 'الیکٹریشن', 'Plumber': 'پلمبر', 'AC Service': 'اے سی سروس',
    'Battery Jump Start': 'بیٹری جمپ اسٹارٹ', 'Cleaning': 'صفائی', 'Car Puncture & Tyre': 'کار پنکچر اور ٹائر',
    'Tyre puncture': 'ٹائر پنکچر', 'Gaari start nahi ho rahi': 'گاڑی اسٹارٹ نہیں ہو رہی', 'Battery down': 'بیٹری ڈاؤن', 'Pani leak': 'پانی لیک', 'Fitting chahiye': 'فٹنگ چاہیے'
  };

  // patterns for text with numbers / names inside
  var P = [
    [/^Shuru Rs ([\d,]+) se$/, 'شروع $1 روپے سے'],
    [/^Salam, (.+)$/, 'سلام، $1'],
    [/^Wallet · Rs ([\d,.-]+)$/, 'والٹ · $1 روپے'],
    [/^Wallet se \(Rs ([\d,.]+)\)$/, 'والٹ سے ($1 روپے)'],
    [/^(\d+) orders mukammal$/, '$1 آرڈرز مکمل'],
    [/^(\d+) dost join kar chuke$/, '$1 دوست شامل ہو چکے'],
    [/^Commission sirf (\d+)%$/, 'کمیشن صرف $1٪'],
    [/^30 din tak sirf (\d+)% commission\.$/, '30 دن تک صرف $1٪ کمیشن۔'],
    [/^(\d+) din$/, '$1 دن'],
    [/^Kam se kam Rs ([\d,]+) par withdraw kar sakte hain\.$/, 'کم از کم $1 روپے پر رقم نکلوا سکتے ہیں۔'],
    [/^Order #(\d+)$/, 'آرڈر #$1'],
    [/^Fee: Order #(\d+)$/, 'فیس: آرڈر #$1'],
    [/^Taqreeban (.+)$/, 'تقریباً $1'],
    [/^(Aaj|Kal), (.+)$/, function (m, d, t) { return (d === 'Aaj' ? 'آج' : 'کل') + '، ' + t; }],
    [/^Payment kamyab! (.+)$/, 'ادائیگی کامیاب! $1']
  ];

  function tr(s) {
    var t = s.trim();
    if (!t || !/[A-Za-z]/.test(t)) return null;
    var hit = D[t];
    if (hit === undefined) {
      // "Page | BulaoJi" titles
      var bar = t.match(/^(.+) \| BulaoJi$/);
      if (bar && D[bar[1]]) hit = D[bar[1]] + ' | بلاؤجی';
    }
    if (hit === undefined) {
      for (var i = 0; i < P.length; i++) {
        if (P[i][0].test(t)) { hit = t.replace(P[i][0], P[i][1]); break; }
      }
    }
    if (hit === undefined) return null;
    return s.replace(t, hit);
  }

  function skip(el) {
    for (var n = el; n && n.nodeType === 1; n = n.parentNode) {
      if (n.classList && n.classList.contains('bj-notr')) return true;
      var tag = n.tagName;
      if (tag === 'SCRIPT' || tag === 'STYLE' || tag === 'TEXTAREA' || tag === 'CODE' || tag === 'PRE') return true;
    }
    return false;
  }

  function doNode(node) {
    if (node.nodeType === 3) {
      if (node.parentNode && !skip(node.parentNode)) {
        var r = tr(node.nodeValue);
        if (r !== null && r !== node.nodeValue) node.nodeValue = r;
      }
      return;
    }
    if (node.nodeType !== 1 || skip(node)) return;
    ['placeholder', 'title', 'aria-label'].forEach(function (a) {
      if (node.hasAttribute(a)) { var r = tr(node.getAttribute(a)); if (r !== null) node.setAttribute(a, r); }
    });
    if (node.tagName === 'INPUT' && (node.type === 'submit' || node.type === 'button') && node.value) {
      var v = tr(node.value); if (v !== null) node.value = v;
    }
    var w = document.createTreeWalker(node, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT, null);
    var list = [], n;
    while ((n = w.nextNode())) list.push(n);
    list.forEach(function (x) { if (x !== node) doNode1(x); });
  }
  function doNode1(x) {
    if (x.nodeType === 3) { doNode(x); return; }
    if (skip(x)) return;
    ['placeholder', 'title', 'aria-label'].forEach(function (a) {
      if (x.hasAttribute(a)) { var r = tr(x.getAttribute(a)); if (r !== null) x.setAttribute(a, r); }
    });
    if (x.tagName === 'INPUT' && (x.type === 'submit' || x.type === 'button') && x.value) {
      var v = tr(x.value); if (v !== null) x.value = v;
    }
  }

  window.BJ_UR = { t: function (s) { var r = tr(String(s)); return r === null ? s : r; } };

  function start() {
    var tt = tr(document.title); if (tt !== null) document.title = tt;
    doNode(document.body);
    new MutationObserver(function (muts) {
      muts.forEach(function (m) {
        if (m.type === 'characterData') { doNode(m.target); return; }
        m.addedNodes.forEach(doNode);
      });
    }).observe(document.body, { childList: true, subtree: true, characterData: true });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
