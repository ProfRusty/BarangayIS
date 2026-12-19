<?php
$u = current_user(); $title = $title ?? config()['app']['name'];
$role = $u['role'] ?? ''; $notif = $u ? notifications() : null;
$showBell = $notif && $notif['title'] !== '';
$roleLabels = ['captain' => 'Punong Barangay', 'secretary' => 'Secretary', 'clerk' => 'Clerk', 'treasurer' => 'Treasurer'];

/* ---------- Sidebar menu (role-aware) ---------- */
$menu = [];
if ($u) {
    $cur  = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
    $at   = fn(string ...$rels) => in_array($cur, array_map('url', $rels), true);
    $view = $_GET['view'] ?? 'daily';
    $resForm = $at('residents/form.php'); $editing = $resForm && !empty($_GET['id']);
    $bc = (int)($notif['count'] ?? 0);
    $isApprover = in_array($role, ['captain', 'secretary'], true);

    $menu[] = ['icon' => 'grid', 'label' => 'Dashboard', 'href' => 'index.php', 'active' => $at('index.php', '')];
    if ($role !== 'treasurer') {
        $menu[] = ['icon' => 'users', 'label' => 'Residents', 'children' => [
            ['label' => 'Masterlist', 'href' => 'residents/index.php', 'active' => $at('residents/index.php', 'residents/view.php') || $editing],
            ['label' => 'Register resident', 'href' => 'residents/form.php', 'active' => $resForm && !$editing],
        ]];
        $menu[] = ['icon' => 'gift', 'label' => 'Benefits', 'children' => [
            ['label' => 'Distribution drives', 'href' => 'benefits/drives.php', 'active' => $at('benefits/drives.php')],
            ['label' => 'Eligibility & claims', 'href' => 'benefits/eligibility.php', 'active' => $at('benefits/eligibility.php', 'benefits/claim.php')],
        ]];
        $caseForm = $at('cases/form.php'); $caseEditing = $caseForm && !empty($_GET['id']);
        $menu[] = ['icon' => 'alert', 'label' => 'Cases', 'children' => [
            ['label' => 'Case list & summary', 'href' => 'cases/index.php', 'active' => $at('cases/index.php', 'cases/view.php') || $caseEditing],
            ['label' => 'Add case', 'href' => 'cases/form.php', 'active' => $caseForm && !$caseEditing],
        ]];
        $cert = [
            ['label' => 'New request', 'href' => 'certificates/new.php', 'active' => $at('certificates/new.php')],
            ['label' => 'All requests', 'href' => 'certificates/requests.php', 'active' => $at('certificates/requests.php'), 'badge' => in_array($role, ['secretary', 'clerk'], true) ? $bc : 0],
        ];
        if ($isApprover) $cert[] = ['label' => $role === 'captain' ? 'Approvals' : 'Approval queue', 'href' => 'certificates/approvals.php', 'active' => $at('certificates/approvals.php'), 'badge' => $role === 'captain' ? $bc : 0];
        $menu[] = ['icon' => 'file', 'label' => 'Certificates', 'children' => $cert];
    }
    if (can_view_finance()) {
        $menu[] = ['icon' => 'card', 'label' => $role === 'treasurer' ? 'Payment approval' : 'Payments', 'href' => 'payments/pending.php',
                   'active' => $at('payments/pending.php'), 'badge' => $role === 'treasurer' ? $bc : 0];
        $rep = [];
        foreach (['daily' => 'Daily', 'monthly' => 'Monthly', 'quarterly' => 'Quarterly', 'annual' => 'Annual', 'ledger' => 'All receipts'] as $k => $l)
            $rep[] = ['label' => $l, 'href' => 'reports/payments.php?view=' . $k, 'active' => $at('reports/payments.php') && $view === $k];
        $menu[] = ['icon' => 'chart', 'label' => 'Reports', 'children' => $rep];
    }
    if ($isApprover) $menu[] = ['icon' => 'pie', 'label' => 'Statistics', 'href' => 'reports/statistics.php', 'active' => $at('reports/statistics.php')];
    if ($isApprover) $menu[] = ['icon' => 'cog', 'label' => 'Setup', 'children' => [
        ['label' => 'Barangay profile', 'href' => 'setup/index.php', 'active' => $at('setup/index.php')],
        ['label' => 'Fees & rules', 'href' => 'setup/fees.php', 'active' => $at('setup/fees.php')],
    ]];
    foreach ($menu as &$g) if (isset($g['children'])) $g['active'] = in_array(true, array_column($g['children'], 'active'), true);
    unset($g);
}
$ico = function (string $n): string {
    $p = [
        'grid'  => '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/>',
        'users' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'gift'  => '<polyline points="20 12 20 22 4 22 4 12"/><rect x="2" y="7" width="20" height="5"/><line x1="12" y1="22" x2="12" y2="7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/>',
        'file'  => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>',
        'card'  => '<rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/>',
        'chart' => '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>',
        'alert' => '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
        'pie'   => '<path d="M21.21 15.89A10 10 0 1 1 8 2.83"/><path d="M22 12A10 10 0 0 0 12 2v10z"/>',
        'cog'   => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.68a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>',
        'chev'  => '<polyline points="6 9 12 15 18 9"/>',
        'menu'  => '<line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/>',
    ];
    return '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$n] ?? '') . '</svg>';
};
?>
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | BIC</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Atkinson+Hyperlegible:wght@400;700&display=swap" rel="stylesheet">
<link rel="icon" type="image/png" href="<?= favicon_url() ?>">
<link href="<?= url('assets/css/app.css') ?>" rel="stylesheet">
<style>
.app-shell{display:flex;min-height:100vh}
.app-main{flex:1;min-width:0;display:flex;flex-direction:column}
.sidebar{width:264px;flex:0 0 264px;background:var(--sea);color:#fff;position:sticky;top:0;height:100vh;overflow-y:auto;display:flex;flex-direction:column;z-index:1040}
.sidebar .brand{display:flex;gap:.75rem;align-items:center;padding:1.1rem 1.1rem 1rem;text-decoration:none;color:#fff;border-bottom:1px solid rgba(255,255,255,.14)}
.sidebar .brand img{width:46px;height:46px;border-radius:50%;border:2px solid rgba(255,255,255,.85);flex:none;object-fit:contain;background:#fff}
.sidebar .brand b{display:block;line-height:1.15}
.sidebar .brand small{color:rgba(255,255,255,.68);display:block;line-height:1.2;margin-top:.15rem}
.sb-menu{padding:.9rem .75rem 1.5rem;display:flex;flex-direction:column;gap:.25rem}
.sb-btn{display:flex;align-items:center;gap:.7rem;width:100%;padding:.64rem .85rem;border:0;border-radius:8px;background:transparent;color:rgba(255,255,255,.86);text-decoration:none;text-align:left;font:inherit;cursor:pointer}
.sb-btn:hover{background:rgba(255,255,255,.1);color:#fff}
.sb-btn svg{flex:none}
.sb-btn.active{background:#fff;color:var(--sea);font-weight:700}
.sb-parent.has-active{background:rgba(255,255,255,.15);color:#fff;font-weight:700;box-shadow:inset 3px 0 0 var(--mango)}
.sb-parent .chev{margin-left:auto;transition:transform .2s}
.sb-parent[aria-expanded="true"] .chev{transform:rotate(180deg)}
.sb-sub{margin:.2rem 0 .4rem 1.45rem;padding-left:.6rem;border-left:2px solid rgba(255,255,255,.22);display:flex;flex-direction:column;gap:.15rem}
.sb-link{display:flex;align-items:center;gap:.5rem;padding:.46rem .75rem;border-radius:7px;color:rgba(255,255,255,.82);text-decoration:none;font-size:.93rem}
.sb-link:hover{background:rgba(255,255,255,.1);color:#fff}
.sb-link.active{background:#fff;color:var(--sea);font-weight:700}
.sb-badge{margin-left:auto;background:var(--mango);color:var(--ink);font-size:.72rem;font-weight:700;border-radius:99px;padding:.05rem .5rem}
.topbar{background:#fff;border-bottom:1px solid var(--line);padding:.6rem 1.5rem;display:flex;align-items:center;gap:1rem;position:sticky;top:0;z-index:1030}
.topbar .who{margin-left:auto;display:flex;align-items:center;gap:.9rem}
.btn-bell{color:var(--ink);border:0}.btn-bell:hover{background:var(--paper)}
.bell-menu{min-width:340px;max-width:92vw}
.nav-backdrop{display:none}
@media (max-width:991.98px){
  .sidebar{position:fixed;left:0;top:0;transform:translateX(-100%)}
  body.nav-open .sidebar{transform:none;box-shadow:0 0 30px rgba(0,0,0,.35)}
  .nav-backdrop{position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:1039}
  body.nav-open .nav-backdrop{display:block}
  .topbar{padding:.6rem 1rem}
}
@media (prefers-reduced-motion:no-preference){.sidebar{transition:transform .2s}}
@media print{.sidebar,.topbar,.nav-backdrop,.no-print{display:none!important}.app-shell{display:block}}
</style>
</head><body>
<div class="app-shell">
<?php if ($u): ?>
<div class="nav-backdrop" id="navBackdrop"></div>
<aside class="sidebar no-print" aria-label="Main navigation">
  <a class="brand" href="<?= url('index.php') ?>"><img src="<?= logo_url() ?>" alt="">
    <span><b>Barangay Info Center</b><small><?= e(config()['barangay']['name']) ?></small></span></a>
  <nav class="sb-menu" id="sideMenu">
  <?php foreach ($menu as $gi => $g): ?>
    <?php if (empty($g['children'])): $b = (int)($g['badge'] ?? 0); ?>
      <a class="sb-btn <?= !empty($g['active']) ? 'active' : '' ?>" href="<?= url($g['href']) ?>"<?= !empty($g['active']) ? ' aria-current="page"' : '' ?>>
        <?= $ico($g['icon']) ?><span><?= e($g['label']) ?></span><?php if ($b > 0): ?><span class="sb-badge"><?= $b ?></span><?php endif; ?></a>
    <?php else: $open = !empty($g['active']); ?>
      <button type="button" class="sb-btn sb-parent <?= $open ? 'has-active' : '' ?>" data-bs-toggle="collapse" data-bs-target="#sg<?= $gi ?>" aria-expanded="<?= $open ? 'true' : 'false' ?>" aria-controls="sg<?= $gi ?>">
        <?= $ico($g['icon']) ?><span><?= e($g['label']) ?></span><span class="chev"><?= $ico('chev') ?></span></button>
      <div class="collapse <?= $open ? 'show' : '' ?>" id="sg<?= $gi ?>" data-bs-parent="#sideMenu">
        <div class="sb-sub">
        <?php foreach ($g['children'] as $c): $b = (int)($c['badge'] ?? 0); ?>
          <a class="sb-link <?= $c['active'] ? 'active' : '' ?>" href="<?= url($c['href']) ?>"<?= $c['active'] ? ' aria-current="page"' : '' ?>><?= e($c['label']) ?><?php if ($b > 0): ?><span class="sb-badge"><?= $b ?></span><?php endif; ?></a>
        <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
  <?php endforeach; ?>
  </nav>
</aside>
<?php endif; ?>
<div class="app-main">
<?php if ($u): ?>
<header class="topbar no-print">
  <button type="button" class="btn btn-light d-lg-none" id="navToggle" aria-label="Open menu"><?= $ico('menu') ?></button>
  <span class="text-muted small d-none d-md-inline"><?= e(config()['barangay']['name']) ?> &middot; <?= date('l, F j, Y') ?></span>
  <div class="who">
    <?php if ($showBell): ?>
    <div class="dropdown" id="bell" data-url="<?= url('notifications_api.php') ?>">
      <button type="button" class="btn btn-sm btn-bell position-relative" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notifications">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>
        <span id="bellCount" class="badge rounded-pill bg-danger position-absolute top-0 start-100 translate-middle" hidden>0</span>
      </button>
      <div class="dropdown-menu dropdown-menu-end p-0 bell-menu" id="bellMenu"></div>
    </div>
    <script>
    (function () {
      const box = document.getElementById('bell'), badge = document.getElementById('bellCount'), menu = document.getElementById('bellMenu');
      function render(n) {
        badge.textContent = n.count; badge.hidden = !n.count; menu.textContent = '';
        const head = document.createElement('div'); head.className = 'px-3 py-2 border-bottom fw-bold';
        head.textContent = n.count ? n.title + ' (' + n.count + ')' : 'No new notifications'; menu.appendChild(head);
        if (!n.count) { const p = document.createElement('div'); p.className = 'px-3 py-3 text-muted small'; p.textContent = 'You are all caught up.'; menu.appendChild(p); return; }
        n.items.forEach(i => { const a = document.createElement('a'); a.className = 'dropdown-item small py-2 text-wrap'; a.href = i.url; a.textContent = i.text; menu.appendChild(a); });
        const all = document.createElement('a'); all.className = 'dropdown-item text-center fw-bold border-top py-2'; all.href = n.url; all.textContent = 'Open the list'; menu.appendChild(all);
      }
      render(<?= json_encode($notif, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);
      setInterval(() => fetch(box.dataset.url, { credentials: 'same-origin' }).then(r => r.ok ? r.json() : null).then(n => n && n.title !== undefined && render(n)).catch(() => {}), 30000);
    })();
    </script>
    <?php endif; ?>
    <span class="small text-end lh-sm d-none d-sm-block"><strong><?= e($u['full_name']) ?></strong><br><span class="text-muted"><?= e($roleLabels[$role] ?? $role) ?></span></span>
    <a class="btn btn-sm btn-outline-secondary" href="<?= url('logout.php') ?>">Logout</a>
  </div>
</header>
<script>
(function () {
  const t = document.getElementById('navToggle'), b = document.getElementById('navBackdrop');
  if (t) t.addEventListener('click', () => document.body.classList.toggle('nav-open'));
  if (b) b.addEventListener('click', () => document.body.classList.remove('nav-open'));
})();
</script>
<?php endif; ?>
<main class="<?= $u ? 'container-fluid px-4 py-4' : 'container py-5' ?>">
<?php if ($f = flash()): ?><div class="alert alert-<?= e($f[1]) ?> no-print"><?= e($f[0]) ?></div><?php endif; ?>
