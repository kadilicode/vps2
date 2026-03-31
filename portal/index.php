<?php
require_once __DIR__ . '/../includes/init.php';

// Get reseller from subdomain or query param
$resellerId = (int)($_GET['r'] ?? 1);
$routerId   = (int)($_GET['router'] ?? 0);
$userIp     = $_SERVER['REMOTE_ADDR'] ?? '';
$userMac    = sanitize($_GET['mac'] ?? '');
$linkLogin  = sanitize($_GET['link-login'] ?? '');

$reseller = DB::fetch("SELECT * FROM resellers WHERE id=? AND status='active'", [$resellerId]);
if (!$reseller) die('<h2 style="font-family:sans-serif;text-align:center;color:#dc3545;margin-top:50px">Portal hii haipo. Wasiliana na msimamizi.</h2>');

$bizName = $reseller['business_name'] ?: 'KADILI NET WiFi';
$bizLogo = $reseller['logo_url'] ?: SITE_LOGO;

$packages = DB::fetchAll(
    "SELECT p.*, r.name as router_name FROM packages p JOIN routers r ON r.id=p.router_id WHERE p.reseller_id=? AND p.status='active'" . ($routerId?" AND p.router_id=$routerId":"") . " ORDER BY p.price ASC",
    [$resellerId]
);

$step  = $_SESSION['portal_step_' . $resellerId] ?? 'select';
$error = '';

// Handle package selection
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'select_package') {
        $packageId = (int)$_POST['package_id'];
        $pkg = DB::fetch("SELECT * FROM packages WHERE id=? AND reseller_id=?", [$packageId, $resellerId]);
        if ($pkg) {
            $_SESSION['portal_package_' . $resellerId] = $pkg;
            $_SESSION['portal_step_'   . $resellerId]  = 'enter_phone';
        }
        redirect($_SERVER['REQUEST_URI']);
    }

    if ($action === 'enter_phone') {
        $phone = sanitize($_POST['phone'] ?? '');
        $name  = sanitize($_POST['name'] ?? 'WiFi User');
        if (!$phone) { $error = 'Weka nambari ya simu.'; }
        else {
            $pkg   = $_SESSION['portal_package_' . $resellerId] ?? null;
            $txId  = 'PORTAL_' . $resellerId . '_' . time();

            // Save pending transaction
            $txDbId = DB::insert(
                "INSERT INTO transactions (reseller_id, package_id, customer_phone, customer_name, amount, type, payment_status) VALUES (?,?,?,?,?,'voucher_sale','pending')",
                [$resellerId, $pkg['id'], $phone, $name, $pkg['price']]
            );
            $_SESSION['portal_tx_' . $resellerId]    = $txDbId;
            $_SESSION['portal_phone_' . $resellerId]  = $phone;
            $_SESSION['portal_name_'  . $resellerId]  = $name;
            $_SESSION['portal_step_'  . $resellerId]  = 'pay';

            // Init PalmPesa
            $apiKey = ($reseller['use_own_gateway'] && $reseller['palmpesa_api_key'])
                ? $reseller['palmpesa_api_key'] : PALMPESA_API_KEY;

            $palmResult = PalmPesa::initiate([
                'name'           => $name,
                'email'          => $phone . '@wifi.local',
                'phone'          => $phone,
                'amount'         => (int)$pkg['price'],
                'transaction_id' => $txId,
                'address'        => 'Tanzania',
                'postcode'       => '00000',
                'callback_url'   => SITE_URL . '/api/palmpesa_callback.php?reseller_id=' . $resellerId . '&tx_id=' . $txDbId . '&mac=' . urlencode($userMac) . '&ip=' . urlencode($userIp),
            ], $apiKey);

            if ($palmResult['success']) {
                $_SESSION['portal_order_' . $resellerId] = $palmResult['order_id'];
            } else {
                $error = 'Failed to initiate payment. Please try again.';
                $_SESSION['portal_step_' . $resellerId] = 'enter_phone';
            }
            redirect($_SERVER['REQUEST_URI']);
        }
    }

    if ($action === 'check_payment') {
        $txDbId = $_SESSION['portal_tx_' . $resellerId] ?? null;
        if ($txDbId) {
            $tx = DB::fetch("SELECT * FROM transactions WHERE id=? AND payment_status='completed'", [$txDbId]);
            if ($tx) {
                $_SESSION['portal_step_' . $resellerId] = 'success';
                redirect($_SERVER['REQUEST_URI']);
            }
        }
        echo json_encode(['paid' => false]);
        exit;
    }

    if ($action === 'back') {
        unset($_SESSION['portal_step_' . $resellerId], $_SESSION['portal_package_' . $resellerId]);
        redirect($_SERVER['REQUEST_URI']);
    }
}

$step    = $_SESSION['portal_step_'   . $resellerId] ?? 'select';
$pkg     = $_SESSION['portal_package_' . $resellerId] ?? null;
$phone   = $_SESSION['portal_phone_'  . $resellerId] ?? '';
$orderId = $_SESSION['portal_order_'  . $resellerId] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
<title><?= htmlspecialchars($bizName) ?> - WiFi Access</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700;800&display=swap" rel="stylesheet">
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
:root {
  --primary: #007bff;
  --primary-dark: #0056b3;
  --success: #28a745;
  --bg: #f0f6ff;
}
body {
  font-family: 'Poppins', sans-serif;
  background: var(--bg);
  min-height: 100vh;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  padding: 15px;
  position: relative;
  overflow-x: hidden;
}
body::before {
  content: '';
  position: fixed;
  top: -50%;
  left: -50%;
  width: 200%;
  height: 200%;
  background: radial-gradient(ellipse at 30% 30%, rgba(0,123,255,.08) 0%, transparent 60%),
              radial-gradient(ellipse at 70% 70%, rgba(0,86,179,.06) 0%, transparent 60%);
  pointer-events: none;
}
.portal-wrap {
  width: 100%;
  max-width: 420px;
  position: relative;
  z-index: 1;
}
.portal-header {
  background: linear-gradient(135deg, var(--primary), var(--primary-dark));
  border-radius: 24px 24px 0 0;
  padding: 30px 25px 25px;
  text-align: center;
  position: relative;
  overflow: hidden;
}
.portal-header::before {
  content: '';
  position: absolute;
  top: -30px;
  right: -30px;
  width: 100px;
  height: 100px;
  background: rgba(255,255,255,.08);
  border-radius: 50%;
}
.portal-header::after {
  content: '';
  position: absolute;
  bottom: -20px;
  left: -20px;
  width: 80px;
  height: 80px;
  background: rgba(255,255,255,.05);
  border-radius: 50%;
}
.portal-logo {
  width: 65px;
  height: 65px;
  border-radius: 18px;
  object-fit: contain;
  background: rgba(255,255,255,.15);
  padding: 8px;
  margin-bottom: 10px;
}
.portal-title {
  color: #fff;
  font-size: 20px;
  font-weight: 800;
  letter-spacing: 1px;
  margin-bottom: 3px;
}
.portal-sub {
  color: rgba(255,255,255,.75);
  font-size: 12px;
}
.wifi-badge {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  background: rgba(255,255,255,.2);
  border-radius: 20px;
  padding: 5px 14px;
  font-size: 11px;
  color: #fff;
  margin-top: 10px;
}
.portal-body {
  background: #fff;
  border-radius: 0 0 24px 24px;
  padding: 25px;
  box-shadow: 0 20px 60px rgba(0,0,0,.12);
}
.section-title {
  font-size: 14px;
  font-weight: 700;
  color: #333;
  margin-bottom: 15px;
}
/* Package Cards */
.pkg-card {
  border: 2px solid #e9ecef;
  border-radius: 14px;
  padding: 14px;
  margin-bottom: 10px;
  cursor: pointer;
  transition: all .2s;
  position: relative;
  display: flex;
  align-items: center;
  gap: 12px;
  background: #fff;
}
.pkg-card:hover, .pkg-card.selected {
  border-color: var(--primary);
  background: #f0f6ff;
  transform: translateX(2px);
}
.pkg-icon {
  width: 42px;
  height: 42px;
  border-radius: 12px;
  background: linear-gradient(135deg, var(--primary), var(--primary-dark));
  display: flex;
  align-items: center;
  justify-content: center;
  flex-shrink: 0;
}
.pkg-icon i { color: #fff; font-size: 16px; }
.pkg-info { flex: 1; }
.pkg-name { font-weight: 700; font-size: 14px; color: #333; }
.pkg-duration { font-size: 11px; color: #777; }
.pkg-price {
  font-size: 17px;
  font-weight: 800;
  color: var(--primary);
  text-align: right;
}
.pkg-price small { font-size: 10px; font-weight: 400; color: #999; display: block; }
/* Networks */
.network-logos {
  display: flex;
  gap: 10px;
  justify-content: center;
  margin: 15px 0;
}
.network-logo {
  height: 28px;
  filter: grayscale(20%);
  transition: filter .2s;
}
.network-logo:hover { filter: none; }
/* Form */
.form-control {
  border-radius: 12px;
  border: 2px solid #e9ecef;
  padding: 12px 15px;
  font-size: 14px;
  font-family: 'Poppins', sans-serif;
}
.form-control:focus {
  border-color: var(--primary);
  box-shadow: 0 0 0 3px rgba(0,123,255,.1);
}
.btn-pay {
  background: linear-gradient(135deg, var(--primary), var(--primary-dark));
  border: none;
  border-radius: 14px;
  padding: 14px;
  font-size: 15px;
  font-weight: 700;
  color: #fff;
  width: 100%;
  cursor: pointer;
  transition: all .2s;
  font-family: 'Poppins', sans-serif;
}
.btn-pay:hover { transform: translateY(-2px); box-shadow: 0 8px 25px rgba(0,123,255,.4); }
.btn-back {
  background: none;
  border: 2px solid #e9ecef;
  border-radius: 12px;
  padding: 10px;
  color: #777;
  font-size: 13px;
  cursor: pointer;
  width: 100%;
  font-family: 'Poppins', sans-serif;
  transition: all .2s;
}
.btn-back:hover { border-color: #999; color: #333; }
/* Waiting spinner */
.spinner-wrap { text-align: center; padding: 20px 0; }
.spinner-ring {
  width: 65px;
  height: 65px;
  border: 5px solid #e3f2fd;
  border-top-color: var(--primary);
  border-radius: 50%;
  animation: spin 1s linear infinite;
  margin: 0 auto 20px;
}
@keyframes spin { to { transform: rotate(360deg); } }
/* Success */
.success-icon {
  width: 80px;
  height: 80px;
  background: linear-gradient(135deg, #28a745, #1e7e34);
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  margin: 10px auto 20px;
  animation: pop .4s cubic-bezier(.34,1.56,.64,1);
}
@keyframes pop { 0%{transform:scale(0)} 100%{transform:scale(1)} }
.success-icon i { color: #fff; font-size: 35px; }
.selected-pkg-summary {
  background: #f0f6ff;
  border-radius: 12px;
  padding: 12px;
  margin-bottom: 15px;
  display: flex;
  justify-content: space-between;
  align-items: center;
}
.portal-footer {
  text-align: center;
  margin-top: 15px;
  font-size: 11px;
  color: #aaa;
}
</style>
</head>
<body>

<div class="portal-wrap">
  <!-- Header -->
  <div class="portal-header">
    <img src="<?= htmlspecialchars($bizLogo) ?>" class="portal-logo" alt="<?= htmlspecialchars($bizName) ?>" onerror="this.src='<?= SITE_LOGO ?>'">
    <div class="portal-title"><?= htmlspecialchars($bizName) ?></div>
    <div class="portal-sub">Karibu! Chagua kifurushi kupata WiFi</div>
    <div class="wifi-badge"><i class="fas fa-wifi"></i> WiFi ya Haraka</div>
  </div>

  <!-- Body -->
  <div class="portal-body">

    <?php if ($error): ?>
      <div class="alert alert-danger rounded-3 small mb-3"><i class="fas fa-exclamation-circle me-2"></i><?= $error ?></div>
    <?php endif; ?>

    <?php if ($step === 'select'): ?>
    <!-- Step 1: Select Package -->
    <div class="section-title"><i class="fas fa-box me-2 text-primary"></i>Chagua Package</div>

    <?php if (empty($packages)): ?>
      <div class="text-center py-4 text-muted">
        <i class="fas fa-exclamation-circle mb-2" style="font-size:30px"></i>
        <p>Hakuna vifurushi. Wasiliana na mmiliki wa mtandao.</p>
      </div>
    <?php else: ?>
    <form method="POST">
      <input type="hidden" name="action" value="select_package">
      <?php foreach ($packages as $p): ?>
      <label class="pkg-card" for="pkg<?= $p['id'] ?>">
        <input type="radio" name="package_id" id="pkg<?= $p['id'] ?>" value="<?= $p['id'] ?>" style="display:none" required>
        <div class="pkg-icon">
          <?php
          $icon = 'fa-clock';
          if (in_array($p['duration_unit'], ['days','weeks','months'])) $icon = 'fa-calendar';
          if ($p['duration_value'] <= 30 && $p['duration_unit'] === 'minutes') $icon = 'fa-bolt';
          ?>
          <i class="fas <?= $icon ?>"></i>
        </div>
        <div class="pkg-info">
          <div class="pkg-name"><?= htmlspecialchars($p['name']) ?></div>
          <div class="pkg-duration">
            <?= $p['duration_value'] ?> <?= $p['duration_unit'] ?>
            <?php if ($p['speed_limit']): ?> • <?= htmlspecialchars($p['speed_limit']) ?><?php endif; ?>
          </div>
        </div>
        <div class="pkg-price">
          TZS <?= number_format((float)$p['price']) ?>
          <small>Lipa kwa simu</small>
        </div>
      </label>
      <?php endforeach; ?>
      <button type="submit" class="btn-pay mt-2">
        <i class="fas fa-arrow-right me-2"></i>Endelea
      </button>
    </form>
    <?php endif; ?>

    <?php elseif ($step === 'enter_phone'): ?>
    <!-- Step 2: Enter Phone -->
    <div class="selected-pkg-summary">
      <div>
        <div style="font-size:13px;font-weight:700"><?= htmlspecialchars($pkg['name']) ?></div>
        <div style="font-size:11px;color:#777"><?= $pkg['duration_value'] ?> <?= $pkg['duration_unit'] ?></div>
      </div>
      <div style="font-size:18px;font-weight:800;color:var(--primary)">TZS <?= number_format((float)$pkg['price']) ?></div>
    </div>

    <div class="section-title"><i class="fas fa-mobile-alt me-2 text-primary"></i>Weka Nambari ya Phone</div>

    <form method="POST">
      <input type="hidden" name="action" value="enter_phone">
      <div class="mb-3">
        <input type="text" name="name" class="form-control mb-2" placeholder="Name lako (hiari)" value="">
        <input type="tel" name="phone" class="form-control" placeholder="0712 345 678" required inputmode="tel" autofocus>
        <div style="font-size:11px;color:#888;margin-top:6px;text-align:center">Ombi la malipo litatumwa kwa simu hii</div>
      </div>

      <div class="network-logos">
        <img src="https://i.ibb.co/5Xmzv2kq/M-pesa-logo-removebg-preview.webp" class="network-logo" alt="M-Pesa">
        <img src="https://i.ibb.co/zVJrmYn1/images-removebg-preview.webp" class="network-logo" alt="Airtel">
        <img src="https://i.ibb.co/FLQ2MVxQ/mixx-logo-removebg-preview.webp" class="network-logo" alt="Tigo">
        <img src="https://i.ibb.co/S4mp6TbX/applications-system-removebg-preview.webp" class="network-logo" alt="Halo">
      </div>

      <button type="submit" class="btn-pay">
        <i class="fas fa-mobile-alt me-2"></i>Send Request la Payments
      </button>
    </form>
    <form method="POST" class="mt-2">
      <input type="hidden" name="action" value="back">
      <button type="submit" class="btn-back"><i class="fas fa-arrow-left me-2"></i>Rudi</button>
    </form>

    <?php elseif ($step === 'pay'): ?>
    <!-- Step 3: Waiting for Payment -->
    <div class="spinner-wrap">
      <div class="spinner-ring"></div>
      <div style="font-size:16px;font-weight:700;color:#333;margin-bottom:8px">Inasubiri Payments...</div>
      <p style="font-size:13px;color:#666">View simu <strong><?= htmlspecialchars(substr($phone,0,4).'***'.substr($phone,-3)) ?></strong> na thibitisha malipo ya
        <strong style="color:var(--primary)">TZS <?= number_format((float)$pkg['price']) ?></strong>
      </p>
      <div style="background:#f8f9fa;border-radius:10px;padding:10px;margin:12px 0;font-size:11px;color:#888">
        <?php if ($orderId): ?>Order: <strong><?= htmlspecialchars($orderId) ?></strong><?php endif; ?>
      </div>
      <form method="POST">
        <input type="hidden" name="action" value="check_payment">
        <button type="submit" class="btn-pay" style="font-size:14px">
          <i class="fas fa-sync me-2"></i>Nimelipa - View
        </button>
      </form>
      <form method="POST" class="mt-2">
        <input type="hidden" name="action" value="back">
        <button type="submit" class="btn-back">Rudi</button>
      </form>
    </div>

    <?php elseif ($step === 'success'): ?>
    <!-- Step 4: Success -->
    <div class="text-center">
      <div class="success-icon"><i class="fas fa-check"></i></div>
      <div style="font-size:20px;font-weight:800;color:#28a745;margin-bottom:8px">Payments Yamekamilika!</div>
      <p style="font-size:13px;color:#666;margin-bottom:20px">Umefanikiwa kupata WiFi. Unaweza kutumia mtandao sasa.</p>
      <div style="background:#f0fff4;border:2px solid #28a745;border-radius:14px;padding:15px;margin-bottom:20px">
        <div style="font-size:12px;color:#555">Package</div>
        <div style="font-size:16px;font-weight:700"><?= htmlspecialchars($pkg['name'] ?? '') ?></div>
        <div style="font-size:13px;color:#28a745"><?= $pkg['duration_value'] ?? '' ?> <?= $pkg['duration_unit'] ?? '' ?></div>
      </div>
      <button class="btn-pay" onclick="window.location.reload()">
        <i class="fas fa-wifi me-2"></i>Furahia WiFi!
      </button>
    </div>
    <?php endif; ?>

  </div><!-- end portal-body -->
</div><!-- end portal-wrap -->

<div class="portal-footer">
  Powered by <strong style="color:var(--primary)">KADILI NET</strong> &bull; kadilihotspot.online
</div>

<script>
// Auto-highlight package card on click
document.querySelectorAll('.pkg-card').forEach(card => {
  card.addEventListener('click', () => {
    document.querySelectorAll('.pkg-card').forEach(c => c.classList.remove('selected'));
    card.classList.add('selected');
    card.querySelector('input[type="radio"]').checked = true;
  });
});

<?php if ($step === 'pay'): ?>
// Auto-check payment every 15 seconds
let checkCount = 0;
const autoCheck = setInterval(() => {
  checkCount++;
  if (checkCount > 20) { clearInterval(autoCheck); return; }
  fetch('', {method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body:'action=check_payment'})
    .then(r => r.json())
    .then(d => { if (d.paid) location.reload(); })
    .catch(() => {});
}, 15000);
<?php endif; ?>
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
