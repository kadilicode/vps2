# KADILI NET - WiFi SaaS Platform
## Domain: kadilihotspot.online
## Created by KADILI DEV | 0618240534 | kadiliy17@gmail.com

---

## 📁 MUUNDO WA MRADI

```
kadili_net/
├── index.php                  ← Homepage ya mfumo
├── database.sql               ← Schema ya MySQL (RUN KWANZA!)
├── .htaccess                  ← Apache config
│
├── includes/                  ← Core files (USIFUNGUE MOJA KWA MOJA)
│   ├── config.php             ← ⚙️ BADILISHA DB & URLs HAPA
│   ├── db.php                 ← PDO database class
│   ├── auth.php               ← Auth helper functions
│   ├── beem.php               ← Beem SMS/OTP API
│   ├── palmpesa.php           ← PalmPesa payment API
│   ├── mikrotik.php           ← RouterOS API integration
│   └── init.php               ← Bootstrap ya mfumo wote
│
├── admin/                     ← Admin Panel
│   ├── login.php              ← /admin/login.php
│   ├── dashboard.php          ← Dashibodi + charts
│   ├── resellers.php          ← Simamia wasambazaji
│   ├── transactions.php       ← Malipo yote
│   ├── withdrawals.php        ← Maombi ya kuondoa pesa
│   ├── announcements.php      ← Matangazo
│   ├── sms_blast.php          ← Tuma SMS kwa wote
│   ├── settings.php           ← Mipangilio ya mfumo
│   └── reset_password.php     ← ⚠️ Futa baada ya kutumia!
│
├── reseller/                  ← Reseller Panel
│   ├── register.php           ← Jiandikishe + OTP
│   ├── login.php              ← Ingia
│   ├── dashboard.php          ← Dashibodi ya msambazaji
│   ├── routers.php            ← Simamia routers
│   ├── packages.php           ← Simamia vifurushi
│   ├── vouchers.php           ← Vouchers + PDF print
│   ├── users.php              ← Watumiaji hai wa hotspot
│   ├── transactions.php       ← Historia ya malipo
│   ├── withdrawals.php        ← Omba kuondoa pesa
│   ├── subscription.php       ← Lipa usajili
│   ├── settings.php           ← Mipangilio ya akaunti
│   └── pay_setup.php          ← Lipa ada ya usanidi
│
├── portal/                    ← Captive Portal (WiFi Login)
│   └── index.php              ← URL: /portal/?r={reseller_id}
│
├── api/                       ← API Endpoints
│   ├── palmpesa_callback.php  ← Webhook ya PalmPesa
│   ├── router_check.php       ← AJAX router test
│   └── send_otp.php           ← AJAX OTP sender
│
├── cron/                      ← Cron Jobs
│   └── check_expiry.php       ← Run kila dakika 5
│
└── vendor/routeros/
    └── Client.php             ← RouterOS API PHP class
```

---

## 🚀 HATUA ZA USANIDI

### 1. Database
```sql
-- Import database.sql kwenye MySQL:
mysql -u root -p < database.sql
-- AU kupitia phpMyAdmin: Import > database.sql
```

### 2. Config
Fungua `includes/config.php` na badilisha:
```php
define('DB_HOST', 'localhost');      // Host ya database
define('DB_NAME', 'kadili_net');     // Jina la database
define('DB_USER', 'root');           // Username ya MySQL
define('DB_PASS', 'PASSWORD_YAKO'); // Nywila ya MySQL
define('SITE_URL', 'https://kadilihotspot.online'); // Domain yako
```

### 3. Upload Files
- Upload folder yote kwenye `/public_html/` au `/var/www/html/`
- Hakikisha PHP 7.4+ ipo
- Extension zinahitajika: `pdo_mysql`, `curl`, `sockets`

### 4. Permissions
```bash
chmod 755 -R kadili_net/
chmod 644 kadili_net/includes/config.php
```

### 5. Cron Job
Kwenye cPanel au server, weka cron:
```
*/5 * * * * php /var/www/html/cron/check_expiry.php >> /var/log/kadilinet.log 2>&1
```

---

## 🔐 KUINGIA

| Aina | URL | Email | Nywila |
|------|-----|-------|--------|
| **Admin** | `/admin/login.php` | kadiliy17@gmail.com | Kadili@123 |
| **Msambazaji** | `/reseller/login.php` | (jiandikishe) | (yako) |
| **Portal** | `/portal/?r=1` | — | — |

---

## 🌐 MIKROTIK - MUUNGANIKO WA ROUTER

### Direct (IP ya Umma)
- Router lazima iwe na IP ya umma
- Weka IP hiyo kwenye "host" wakati wa kuongeza router

### VPN Tunnel (bila IP ya umma)
Kwenye MikroTik:
```
/interface sstp-server server
set enabled=yes default-profile=default
/ip pool add name=vpn-pool ranges=10.0.0.2-10.0.0.254
/ppp profile add name=vpn-profile local-address=10.0.0.1 remote-address=vpn-pool
/ppp secret add name=kadili password=VPN_PASS profile=vpn-profile
```
Kisha kwenye server:
- Unda SSTP server
- Weka IP ya tunnel (10.0.0.x) kama "host" kwenye mfumo

---

## 📱 CAPTIVE PORTAL URL

URL ya portal kwa kila reseller:
```
https://kadilihotspot.online/portal/?r={RESELLER_ID}&router={ROUTER_ID}
```

Kwenye MikroTik Hotspot weka:
```
/ip hotspot profile set login-by=http-chap html-directory=hotspot
/ip hotspot set login-url=https://kadilihotspot.online/portal/?r=1
```

---

## 💰 MFUMO WA MALIPO (PalmPesa)

1. **Gateway ya Mfumo**: Admin anakusanya pesa → reseller anaomba kuondoa
2. **Gateway ya Msambazaji**: Reseller anaweka API key yake → pesa zinakwenda moja kwa moja

---

## 📨 PALMPESA CALLBACK

Weka URL hii kwenye PalmPesa account:
```
https://kadilihotspot.online/api/palmpesa_callback.php
```

---

## ⚙️ MIPANGILIO YA ADMIN

Nenda `/admin/settings.php` kubadilisha:
- Ada ya usanidi (150,000 TZS)
- Ada ya kila mwezi (10,000 TZS)
- SMS kuwezeshwa/kuzimwa
- Sender ID
- PalmPesa API key

---

## 🔧 TATIZO LA KAWAIDA

| Tatizo | Suluhisho |
|--------|-----------|
| DB error | Angalia config.php - DB credentials |
| SMS haziendi | Angalia Beem API keys kwenye settings |
| Router haifiki | Angalia IP, port 8728 imefunguliwa, firewall |
| OTP haiji | Check Beem balance |
| PalmPesa error | Check API key, callback URL inafikika |

---

## 📞 MSAADA

- **WhatsApp/Simu**: 0618240534
- **Email**: kadiliy17@gmail.com
- **Domain**: kadilihotspot.online

---
*KADILI NET © 2024 | Created by KADILI DEV*
