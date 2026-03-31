<?php
require_once __DIR__ . '/../includes/init.php';
requireReseller();
$pageTitle = 'Routers';
$rid = (int)$_SESSION['reseller_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $name = sanitize($_POST['name'] ?? '');
        $host = sanitize($_POST['host'] ?? '');
        $port = (int)($_POST['port'] ?? 8728);
        $user = sanitize($_POST['username'] ?? '');
        $pass = sanitize($_POST['password'] ?? '');
        $vpn  = sanitize($_POST['vpn_type'] ?? 'direct');

        if ($name && $host && $user) {
            $id = DB::insert(
                "INSERT INTO routers (reseller_id, name, host, port, username, password, vpn_type) VALUES (?,?,?,?,?,?,?)",
                [$rid, $name, $host, $port, $user, $pass, $vpn]
            );
            // Test connection
            $router = DB::fetch("SELECT * FROM routers WHERE id=?", [$id]);
            $online = MikroTik::testConnection($router);
            DB::query("UPDATE routers SET status=?, last_checked=NOW() WHERE id=?", [$online?'online':'offline', $id]);
            flash('success', "Router '$name' " . ($online?'connected and online!':'added but currently unreachable.'));
        }
    } elseif ($action === 'test') {
        $id = (int)($_POST['id'] ?? 0);
        $router = DB::fetch("SELECT * FROM routers WHERE id=? AND reseller_id=?", [$id, $rid]);
        if ($router) {
            $online = MikroTik::testConnection($router);
            DB::query("UPDATE routers SET status=?, last_checked=NOW() WHERE id=?", [$online?'online':'offline', $id]);
            flash($online?'success':'warning', $online?'Router is online!':'Router did not respond.');
        }
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        DB::query("DELETE FROM routers WHERE id=? AND reseller_id=?", [$id, $rid]);
        flash('success', 'Router deleted.');
    }
    redirect(SITE_URL . '/reseller/routers.php');
}

$routers = DB::fetchAll("SELECT * FROM routers WHERE reseller_id=? ORDER BY created_at DESC", [$rid]);
include '_header.php';
?>
<div class="row g-3">
  <!-- Add Router Form -->
  <div class="col-md-4">
    <div class="card">
      <div class="card-header"><i class="fas fa-plus text-primary me-2"></i>Add Router</div>
      <div class="card-body">
        <form method="POST">
          <input type="hidden" name="action" value="add">
          <div class="mb-2">
            <label class="form-label small fw-semibold">Name la Router *</label>
            <input type="text" name="name" class="form-control form-control-sm" placeholder="Mfano: Router ya Nyumba" required>
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">IP Address *</label>
            <input type="text" name="host" class="form-control form-control-sm" placeholder="192.168.88.1" required>
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Port</label>
            <input type="number" name="port" class="form-control form-control-sm" value="8728">
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Username *</label>
            <input type="text" name="username" class="form-control form-control-sm" placeholder="admin" required>
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Password</label>
            <input type="password" name="password" class="form-control form-control-sm" placeholder="(Leave blank if none)">
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Connection Type</label>
            <select name="vpn_type" class="form-select form-select-sm">
              <option value="direct">Direct (Public IP)</option>
              <option value="sstp">VPN - SSTP</option>
              <option value="l2tp">VPN - L2TP</option>
            </select>
          </div>
          <div class="alert alert-info small py-2">
            <i class="fas fa-info-circle me-1"></i>For routers without a public IP, use a VPN tunnel (SSTP/L2TP)
          </div>
          <button type="submit" class="btn btn-primary btn-sm w-100">
            <i class="fas fa-plus me-2"></i>Add & Jaribu
          </button>
        </form>
      </div>
    </div>
  </div>

  <!-- Routers List -->
  <div class="col-md-8">
    <div class="card">
      <div class="card-header"><i class="fas fa-router text-primary me-2"></i>My Routers (<?= count($routers) ?>)</div>
      <div class="card-body p-0">
        <?php if (empty($routers)): ?>
          <div class="p-5 text-center">
            <i class="fas fa-router text-muted mb-3" style="font-size:40px"></i>
            <p class="text-muted">You haven't added a router yet. Start by adding one.</p>
          </div>
        <?php else: ?>
        <?php foreach ($routers as $r): ?>
        <div class="border-bottom p-3">
          <div class="d-flex justify-content-between align-items-start">
            <div>
              <div class="d-flex align-items-center gap-2 mb-1">
                <span class="fw-semibold"><?= sanitize($r['name']) ?></span>
                <?php $sc=['online'=>'success','offline'=>'danger','unknown'=>'secondary']; ?>
                <span class="badge bg-<?= $sc[$r['status']] ?>">
                  <i class="fas fa-circle me-1" style="font-size:8px"></i><?= ucfirst($r['status']) ?>
                </span>
                <span class="badge bg-light text-dark border"><?= strtoupper($r['vpn_type']) ?></span>
              </div>
              <div class="text-muted small">
                <i class="fas fa-server me-1"></i><?= sanitize($r['host']) ?>:<?= $r['port'] ?>
                &nbsp;|&nbsp;<i class="fas fa-user me-1"></i><?= sanitize($r['username']) ?>
              </div>
              <?php if ($r['last_checked']): ?>
              <div class="text-muted" style="font-size:11px">Last checked: <?= date('d/m H:i', strtotime($r['last_checked'])) ?></div>
              <?php endif; ?>
            </div>
            <div class="d-flex gap-1">
              <form method="POST" class="d-inline">
                <input type="hidden" name="action" value="test">
                <input type="hidden" name="id" value="<?= $r['id'] ?>">
                <button class="btn btn-xs btn-outline-info" style="font-size:11px;padding:3px 8px" title="Test connection">
                  <i class="fas fa-plug"></i>
                </button>
              </form>
              <a href="<?= SITE_URL ?>/reseller/packages.php?router_id=<?= $r['id'] ?>" class="btn btn-xs btn-outline-primary" style="font-size:11px;padding:3px 8px" title="View packages">
                <i class="fas fa-box"></i>
              </a>
              <form method="POST" class="d-inline" onsubmit="return confirm('Delete this router?')">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= $r['id'] ?>">
                <button class="btn btn-xs btn-danger" style="font-size:11px;padding:3px 8px">
                  <i class="fas fa-trash"></i>
                </button>
              </form>
            </div>
          </div>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php include '_footer.php'; ?>
