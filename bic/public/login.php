<?php
require __DIR__ . '/../includes/bootstrap.php';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $s = db()->prepare('SELECT * FROM users WHERE username = ? AND is_active = 1');
    $s->execute([trim($_POST['username'] ?? '')]);
    $user = $s->fetch();
    if ($user && password_verify($_POST['password'] ?? '', $user['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => (int)$user['id'], 'full_name' => $user['full_name'], 'role' => $user['role']];
        audit('login', 'users', (int)$user['id']);
        redirect('index.php');
    }
    $error = 'Invalid username or password.';
}
$title = 'Login';
require __DIR__ . '/../includes/header.php';

$barangayPrograms = [
    [
        'num'      => '01 / 10',
        'agency'   => 'DSWD • Social Protection',
        'title'    => 'Pantawid Pamilyang Pilipino Program (4Ps)',
        'desc'     => 'Conditional cash grants and family development sessions helping qualified barangay households keep children in school and healthy.',
        'benefit'  => 'Household Health & Education Grants',
        'accent'   => '#38bdf8',
        'gradient' => 'linear-gradient(125deg, rgba(15,23,42,0.90) 0%, rgba(12,74,110,0.78) 100%)',
        'image'    => 'https://images.unsplash.com/photo-1488521787991-ed7bbaae773c?auto=format&fit=crop&w=1600&q=80'
    ],
    [
        'num'      => '02 / 10',
        'agency'   => 'DSWD • Crisis Aid',
        'title'    => 'Assistance to Individuals in Crisis (AICS)',
        'desc'     => 'Direct medical, burial, food, and transportation support for barangay residents facing urgent family or financial emergencies.',
        'benefit'  => 'Rapid Medical, Food & Crisis Relief',
        'accent'   => '#f59e0b',
        'gradient' => 'linear-gradient(125deg, rgba(15,23,42,0.90) 0%, rgba(120,53,15,0.78) 100%)',
        'image'    => 'https://images.unsplash.com/photo-1593113598332-cd288d649433?auto=format&fit=crop&w=1600&q=80'
    ],
    [
        'num'      => '03 / 10',
        'agency'   => 'DILG • Education Support',
        'title'    => 'Bagong Pilipinas Barangay Scholars',
        'desc'     => 'Barangay-identified college finisher scholarships assisting vulnerable students at risk of dropping out to complete their degree.',
        'benefit'  => 'Barangay-Nominated College Finisher Aid',
        'accent'   => '#facc15',
        'gradient' => 'linear-gradient(125deg, rgba(15,23,42,0.90) 0%, rgba(30,58,138,0.80) 100%)',
        'image'    => 'https://images.unsplash.com/photo-1523240795612-9a054b0db644?auto=format&fit=crop&w=1600&q=80'
    ],
    [
        'num'      => '04 / 10',
        'agency'   => 'DSWD • Livelihood',
        'title'    => 'Sustainable Livelihood Program (SLP)',
        'desc'     => 'Skills training, livelihood seed capital, and employment support empowering barangay associations and low-income families.',
        'benefit'  => 'Micro-Enterprise & Skills Training',
        'accent'   => '#34d399',
        'gradient' => 'linear-gradient(125deg, rgba(15,23,42,0.90) 0%, rgba(6,78,59,0.80) 100%)',
        'image'    => 'https://images.unsplash.com/photo-1556740758-90de374c12ad?auto=format&fit=crop&w=1600&q=80'
    ],
    [
        'num'      => '05 / 10',
        'agency'   => 'DSWD & LGU • Community Grants',
        'title'    => 'KALAHI-CIDSS Community Sub-Projects',
        'desc'     => 'Community-prioritized barangay projects including water access, footpaths, drainage, and local service facilities.',
        'benefit'  => 'Citizen-Driven Barangay Infrastructure',
        'accent'   => '#60a5fa',
        'gradient' => 'linear-gradient(125deg, rgba(15,23,42,0.90) 0%, rgba(30,41,59,0.82) 100%)',
        'image'    => 'https://images.unsplash.com/photo-1541888946425-d81bb19240f5?auto=format&fit=crop&w=1600&q=80'
    ],
    [
        'num'      => '06 / 10',
        'agency'   => 'DOH & Barangay Health • Wellness',
        'title'    => 'Supplemental Feeding & Health Missions',
        'desc'     => 'Child nutrition feeding, immunization, maternal care, and medicine distribution through barangay health stations.',
        'benefit'  => 'Child Nutrition & Primary Care Access',
        'accent'   => '#4ade80',
        'gradient' => 'linear-gradient(125deg, rgba(15,23,42,0.90) 0%, rgba(20,83,45,0.80) 100%)',
        'image'    => 'https://images.unsplash.com/photo-1576091160550-2173dba999ef?auto=format&fit=crop&w=1600&q=80'
    ],
    [
        'num'      => '07 / 10',
        'agency'   => 'Barangay & DSWD • Relief Drives',
        'title'    => 'Calamity Relief & Ayuda Distribution',
        'desc'     => 'Timely distribution of food packs, hygiene kits, and relief assistance to affected families during typhoons and emergencies.',
        'benefit'  => 'Transparent Beneficiary Relief Rollout',
        'accent'   => '#fb923c',
        'gradient' => 'linear-gradient(125deg, rgba(15,23,42,0.90) 0%, rgba(154,52,18,0.80) 100%)',
        'image'    => 'https://images.unsplash.com/photo-1469571486292-0ba58a3f068b?auto=format&fit=crop&w=1600&q=80'
    ],
    [
        'num'      => '08 / 10',
        'agency'   => 'DA & LGU • Food Security',
        'title'    => 'Seeds, Farming & Livelihood Input Drives',
        'desc'     => 'Distribution of seeds, agricultural inputs, and starter resources to support barangay farmers, growers, and households.',
        'benefit'  => 'Grassroots Agri & Livelihood Support',
        'accent'   => '#a3e635',
        'gradient' => 'linear-gradient(125deg, rgba(15,23,42,0.90) 0%, rgba(54,83,20,0.80) 100%)',
        'image'    => 'https://images.unsplash.com/photo-1500937386664-56d1dfef3854?auto=format&fit=crop&w=1600&q=80'
    ],
    [
        'num'      => '09 / 10',
        'agency'   => 'DILG & BDRRMC • Resilience',
        'title'    => 'BDRRM & Operation L!STO Readiness',
        'desc'     => 'Barangay disaster preparedness, early warning alerts, evacuation readiness, and rapid response for safer communities.',
        'benefit'  => 'Disaster-Resilient Barangay Response',
        'accent'   => '#f87171',
        'gradient' => 'linear-gradient(125deg, rgba(15,23,42,0.90) 0%, rgba(127,29,29,0.78) 100%)',
        'image'    => 'https://images.unsplash.com/photo-1504711434969-e33886168f5c?auto=format&fit=crop&w=1600&q=80'
    ],
    [
        'num'      => '10 / 10',
        'agency'   => 'DILG & Barangay • Peace & Order',
        'title'    => 'Lupon, Barangay Tanod & Family Protection',
        'desc'     => 'Community dispute resolution, tanod patrol support, and anti-drug / VAWC protection committees serving every purok.',
        'benefit'  => 'Safe, Peaceful & Orderly Barangays',
        'accent'   => '#c084fc',
        'gradient' => 'linear-gradient(125deg, rgba(15,23,42,0.90) 0%, rgba(59,7,100,0.78) 100%)',
        'image'    => 'https://images.unsplash.com/photo-1521737604893-d14cc237f11d?auto=format&fit=crop&w=1600&q=80'
    ]
];
?>

<style>
  /* Break out of boxed container to maximize full screen width/height */
  body {
    overflow-x: hidden;
  }

  .fullscreen-portal {
    position: relative;
    width: 100vw;
    margin-left: calc(50% - 50vw);
    min-height: 100dvh;
    display: flex;
    align-items: center;
    background: #0f172a;
    overflow: hidden;
  }

  .portal-slides {
    position: absolute;
    inset: 0;
    z-index: 1;
  }

  .portal-slide {
    position: absolute;
    inset: 0;
    opacity: 0;
    visibility: hidden;
    transition: opacity 0.85s ease, visibility 0.85s ease;
  }

  .portal-slide.active {
    opacity: 1;
    visibility: visible;
  }

  .portal-slide-bg {
    position: absolute;
    inset: 0;
    background-size: cover;
    background-position: center;
    transform: scale(1.0);
    transition: transform 7.5s ease-out;
  }

  .portal-slide.active .portal-slide-bg {
    transform: scale(1.07);
  }

  .portal-slide-overlay {
    position: absolute;
    inset: 0;
  }

  .portal-content {
    position: relative;
    z-index: 2;
    width: 100%;
    padding: 2rem 1rem;
  }

  .program-counter-pill {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 6px 14px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.14);
    border: 1px solid rgba(255, 255, 255, 0.25);
    backdrop-filter: blur(8px);
    color: #f8fafc;
    font-size: 0.78rem;
    font-weight: 700;
    letter-spacing: 0.03em;
    margin-bottom: 1rem;
  }

  .program-dot {
    width: 9px;
    height: 9px;
    border-radius: 50%;
    flex-shrink: 0;
  }

  .program-headline {
    color: #ffffff;
    font-size: clamp(1.55rem, 3.4vw, 2.7rem);
    font-weight: 800;
    line-height: 1.15;
    margin-bottom: 0.85rem;
    text-shadow: 0 3px 18px rgba(0, 0, 0, 0.4);
  }

  .program-summary {
    color: rgba(241, 245, 249, 0.92);
    font-size: clamp(0.95rem, 1.35vw, 1.1rem);
    line-height: 1.6;
    max-width: 640px;
    margin-bottom: 1.25rem;
  }

  .program-highlight {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 9px 15px;
    border-radius: 12px;
    background: rgba(15, 23, 42, 0.62);
    border: 1px solid rgba(255, 255, 255, 0.2);
    backdrop-filter: blur(8px);
    color: #fef08a;
    font-size: 0.86rem;
    font-weight: 600;
  }

  .program-nav-row {
    display: flex;
    align-items: center;
    gap: 8px;
    flex-wrap: wrap;
    margin-top: 1.4rem;
  }

  .prog-step-btn {
    min-width: 34px;
    height: 34px;
    padding: 0 9px;
    border-radius: 999px;
    border: 1px solid rgba(255, 255, 255, 0.28);
    background: rgba(15, 23, 42, 0.55);
    color: #e2e8f0;
    font-size: 0.78rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.2s ease;
  }

  .prog-step-btn:hover {
    background: rgba(255, 255, 255, 0.2);
    color: #ffffff;
  }

  .prog-step-btn.active {
    background: #facc15;
    border-color: #facc15;
    color: #0f172a;
  }

  .prog-arrow-btn {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    border: 1px solid rgba(255, 255, 255, 0.3);
    background: rgba(15, 23, 42, 0.65);
    color: #ffffff;
    font-size: 1rem;
    font-weight: 700;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
  }

  .prog-arrow-btn:hover {
    background: #2563eb;
    border-color: #2563eb;
  }

  .login-panel-card {
    background: rgba(255, 255, 255, 0.96);
    backdrop-filter: blur(14px);
    border: 1px solid rgba(255, 255, 255, 0.85);
    border-radius: 18px;
  }

  /* Tablet & Mobile refinements */
  @media (max-width: 991.98px) {
    .fullscreen-portal {
      align-items: flex-start;
      padding-top: 0.75rem;
      padding-bottom: 1.5rem;
    }
    .portal-content {
      padding: 1.25rem 0.75rem;
    }
    .program-nav-row {
      gap: 6px;
      margin-top: 1rem;
    }
    .prog-step-btn {
      min-width: 30px;
      height: 30px;
      font-size: 0.74rem;
      padding: 0 7px;
    }
  }

  @media (max-width: 575.98px) {
    .login-panel-card .card-body {
      padding: 1.35rem !important;
    }
    .barangay-seal-img {
      width: 82px !important;
      height: 82px !important;
    }
  }
</style>

<div class="fullscreen-portal">
  <!-- Full-Screen Background Slides for All 10 Barangay Programs -->
  <div class="portal-slides" id="portalSlides">
    <?php foreach ($barangayPrograms as $idx => $prog): ?>
      <div class="portal-slide <?= $idx === 0 ? 'active' : '' ?>" data-index="<?= $idx ?>">
        <div class="portal-slide-bg" style="background-image: url('<?= e($prog['image']) ?>');"></div>
        <div class="portal-slide-overlay" style="background: <?= e($prog['gradient']) ?>;"></div>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- Responsive Main Container -->
  <div class="container-fluid px-3 px-md-4 px-xl-5 portal-content">
    <div class="row align-items-center justify-content-between g-4 g-lg-5">

      <!-- Left / Top on Mobile & Tablet: 10 Barangay Programs Showcase -->
      <div class="col-12 col-lg-7 col-xl-8">
        <div class="program-counter-pill">
          <span class="program-dot" id="progDot" style="background: <?= e($barangayPrograms[0]['accent']) ?>;"></span>
          <span id="progNum"><?= e($barangayPrograms[0]['num']) ?></span>
          <span>•</span>
          <span id="progAgency"><?= e($barangayPrograms[0]['agency']) ?></span>
        </div>

        <h1 class="program-headline" id="progTitle"><?= e($barangayPrograms[0]['title']) ?></h1>
        <p class="program-summary" id="progDesc"><?= e($barangayPrograms[0]['desc']) ?></p>

        <div class="program-highlight">
          <span>★</span>
          <span id="progBenefit"><?= e($barangayPrograms[0]['benefit']) ?></span>
        </div>

        <div class="program-nav-row" aria-label="Barangay programs 1 to 10">
          <button type="button" class="prog-arrow-btn" id="prevProgBtn" aria-label="Previous program">&lsaquo;</button>
          <?php foreach ($barangayPrograms as $idx => $prog): ?>
            <button
              type="button"
              class="prog-step-btn <?= $idx === 0 ? 'active' : '' ?>"
              data-prog-btn="<?= $idx ?>"
              title="<?= e($prog['title']) ?>"
            ><?= $idx + 1 ?></button>
          <?php endforeach; ?>
          <button type="button" class="prog-arrow-btn" id="nextProgBtn" aria-label="Next program">&rsaquo;</button>
        </div>
      </div>

      <!-- Right / Bottom on Mobile & Tablet: Sign-In Form -->
      <div class="col-12 col-md-8 col-lg-5 col-xl-4 mx-auto mx-lg-0">
        <div class="card login-panel-card shadow-lg">
          <div class="card-body p-4">
            <div class="text-center mb-3">
              <img
                src="<?= logo_url() ?>"
                width="100"
                height="100"
                alt="Barangay seal"
                class="barangay-seal-img"
                style="object-fit:contain"
              >
              <div class="fw-bold mt-2 fs-5">Barangay Information Center</div>
              <div class="text-muted small"><?= e(config()['barangay']['name']) ?></div>
            </div>

            <hr class="my-3 opacity-25">
            <h5 class="mb-3 fw-semibold">Sign in to Portal</h5>

            <?php if ($error): ?>
              <div class="alert alert-danger py-2 small"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="post">
              <?= csrf_field() ?>
              <div class="mb-3">
                <label class="form-label small fw-semibold">Username</label>
                <input name="username" class="form-control form-control-lg fs-6" placeholder="Enter your username" required autofocus>
              </div>
              <div class="mb-3">
                <label class="form-label small fw-semibold">Password</label>
                <input type="password" name="password" class="form-control form-control-lg fs-6" placeholder="Enter your password" required>
              </div>
              <button class="btn btn-primary btn-lg w-100 fs-6 fw-semibold py-2">Login</button>
            </form>
          </div>
        </div>
      </div>

    </div>
  </div>
</div>

<script>
  const programsData = <?= json_encode($barangayPrograms, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
  const slideNodes = document.querySelectorAll('.portal-slide');
  const stepBtns = document.querySelectorAll('[data-prog-btn]');
  const prevBtn = document.getElementById('prevProgBtn');
  const nextBtn = document.getElementById('nextProgBtn');

  const dotEl = document.getElementById('progDot');
  const numEl = document.getElementById('progNum');
  const agencyEl = document.getElementById('progAgency');
  const titleEl = document.getElementById('progTitle');
  const descEl = document.getElementById('progDesc');
  const benefitEl = document.getElementById('progBenefit');

  let currentIdx = 0;
  let timerId = null;

  function renderProgram(index) {
    currentIdx = (index + programsData.length) % programsData.length;
    const item = programsData[currentIdx];

    slideNodes.forEach((el, i) => el.classList.toggle('active', i === currentIdx));
    stepBtns.forEach((btn, i) => btn.classList.toggle('active', i === currentIdx));

    dotEl.style.background = item.accent;
    numEl.textContent = item.num;
    agencyEl.textContent = item.agency;
    titleEl.textContent = item.title;
    descEl.textContent = item.desc;
    benefitEl.textContent = item.benefit;
  }

  function resetTimer() {
    clearInterval(timerId);
    timerId = setInterval(() => renderProgram(currentIdx + 1), 5000);
  }

  stepBtns.forEach((btn) => {
    btn.addEventListener('click', () => {
      renderProgram(Number(btn.dataset.progBtn));
      resetTimer();
    });
  });

  prevBtn.addEventListener('click', () => {
    renderProgram(currentIdx - 1);
    resetTimer();
  });

  nextBtn.addEventListener('click', () => {
    renderProgram(currentIdx + 1);
    resetTimer();
  });

  resetTimer();
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>