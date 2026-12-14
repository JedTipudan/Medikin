<?php use App\Core\Helpers; $isDark = (($cookiePrefs['theme'] ?? 'light') === 'dark'); ?>
<!-- A. Sticky Responsive Navigation Bar -->
<header class="lp-header">
  <div class="lp-container lp-nav-bar">
    <a href="<?= Helpers::e($baseUrl) ?>/" class="lp-brand">
      <img src="<?= Helpers::e($baseUrl) ?>/assets/img/medikin-logo.svg" alt="MediKin Logo">
      <span>MediKin</span>
    </a>

    <nav class="lp-nav-links" aria-label="Main Navigation">
      <a href="#why-medikin">Why MediKin</a>
      <a href="#how-it-works">How It Works</a>
      <a href="#care-modes">Care Modes</a>
      <a href="#features">Features</a>
      <a href="#faq">FAQ</a>
    </nav>

    <div class="lp-nav-actions">
      <button type="button" id="lp-theme-toggle" class="lp-btn lp-btn-secondary" style="padding:8px 12px;" aria-label="Toggle theme">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
        <span id="lp-theme-label"><?= $isDark ? 'Light' : 'Dark' ?></span>
      </button>
      <a href="<?= Helpers::e($baseUrl) ?>/login" class="lp-btn lp-btn-ghost lp-hide-sm">Sign In</a>
      <a href="<?= Helpers::e($baseUrl) ?>/register" class="lp-btn lp-btn-primary lp-hide-sm">Get Started</a>
      <button type="button" id="lp-hamburger" class="lp-hamburger" aria-label="Open menu" aria-expanded="false">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
      </button>
    </div>
  </div>

  <div id="lp-mobile-drawer" class="lp-mobile-drawer" aria-label="Mobile Navigation">
    <a href="#why-medikin">Why MediKin</a>
    <a href="#how-it-works">How It Works</a>
    <a href="#care-modes">Care Modes</a>
    <a href="#features">Features</a>
    <a href="#faq">FAQ</a>
    <div style="display:flex;gap:10px;padding-top:8px;">
      <a href="<?= Helpers::e($baseUrl) ?>/login" class="lp-btn lp-btn-secondary" style="flex:1;border-bottom:none;">Sign In</a>
      <a href="<?= Helpers::e($baseUrl) ?>/register" class="lp-btn lp-btn-primary" style="flex:1;border-bottom:none;">Get Started</a>
    </div>
  </div>
</header>

<main>
  <!-- B. Hero Section -->
  <section class="lp-hero">
    <div class="lp-container lp-hero-grid">
      <div>
        <div class="lp-eyebrow-pill">OFFLINE-FIRST MEDICATION MANAGEMENT</div>
        <h1>Never wonder if a dose was taken.</h1>
        <p class="lp-hero-desc">
          Keep medications organized, reminders on track, and the people you care about connected—all in one private, easy-to-use application.
        </p>
        <div class="lp-hero-ctas">
          <a href="<?= Helpers::e($baseUrl) ?>/register" class="lp-btn lp-btn-primary lp-btn-lg">Get Started</a>
          <a href="#features" class="lp-btn lp-btn-secondary lp-btn-lg">Explore Features</a>
        </div>
        <div class="lp-hero-benefits">
          <span><b>&#10003;</b> Offline-ready access</span>
          <span><b>&#10003;</b> Private by design</span>
          <span><b>&#10003;</b> Simple medication tracking</span>
        </div>
      </div>

      <!-- Balanced, Realistic Illustrative Dashboard Preview -->
      <div class="lp-mock-card" aria-label="Illustrative MediKin dashboard preview">
        <div class="lp-mock-top">
          <div>
            <div style="font-size:12px;font-weight:700;color:var(--lp-primary);">TODAY'S MEDICATION PROGRESS</div>
            <div style="font-size:18px;font-weight:800;">Daily Routine Overview</div>
          </div>
          <span class="lp-pill lp-pill-teal">2 of 3 Taken</span>
        </div>
        <div style="display:flex;justify-content:space-between;font-size:12.5px;font-weight:600;color:var(--lp-muted);">
          <span>Illustrative daily progress</span>
          <span style="color:var(--lp-primary);">67%</span>
        </div>
        <div class="lp-progress-track"><div class="lp-progress-fill" style="width:67%;"></div></div>

        <div class="lp-mock-dose">
          <div>
            <strong>Morning Supplement</strong>
            <div style="font-size:12px;color:var(--lp-muted);">08:00 AM · Reminder completed</div>
          </div>
          <span class="lp-pill lp-pill-green">Taken</span>
        </div>
        <div class="lp-mock-dose">
          <div>
            <strong>Daily Prescription A</strong>
            <div style="font-size:12px;color:var(--lp-muted);">12:30 PM · With lunch</div>
          </div>
          <span class="lp-pill lp-pill-green">Taken</span>
        </div>
        <div class="lp-mock-dose" style="margin-bottom:0;">
          <div>
            <strong>Evening Prescription B</strong>
            <div style="font-size:12px;color:var(--lp-muted);">08:00 PM · Upcoming reminder</div>
          </div>
          <span class="lp-pill lp-pill-amber">Pending</span>
        </div>

        <div class="lp-mini-cal" aria-hidden="true">
          <div class="lp-mini-day done">M</div>
          <div class="lp-mini-day done">T</div>
          <div class="lp-mini-day done">W</div>
          <div class="lp-mini-day today">T</div>
          <div class="lp-mini-day">F</div>
          <div class="lp-mini-day">S</div>
          <div class="lp-mini-day">S</div>
        </div>
      </div>
    </div>
  </section>

  <!-- C. Benefits Section (4 Benefits) -->
  <section class="lp-section lp-section-alt">
    <div class="lp-container">
      <div class="lp-grid-4">
        <div class="lp-card">
          <div class="lp-icon"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 12a10 10 0 0 1 18-6"/><path d="M5 12a7 7 0 0 1 12-4"/><path d="M8.5 16.5a3.5 3.5 0 0 1 7 0"/><line x1="2" y1="2" x2="22" y2="22"/></svg></div>
          <h3>Offline-First Experience</h3>
          <p>Access schedules, log doses, and check inventory even when internet connectivity is unavailable.</p>
        </div>
        <div class="lp-card">
          <div class="lp-icon"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg></div>
          <h3>Privacy-Focused Design</h3>
          <p>Strict account ownership and privacy-protected records keep personal health routines strictly yours.</p>
        </div>
        <div class="lp-card">
          <div class="lp-icon"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></div>
          <h3>Flexible Medication Schedules</h3>
          <p>Configure daily, multi-time, weekday, interval-hour, specific-date, or as-needed (PRN) schedules.</p>
        </div>
        <div class="lp-card">
          <div class="lp-icon"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg></div>
          <h3>Family &amp; Caregiver Support</h3>
          <p>Manage multiple profiles and coordinate caregiver handoffs with clear Taken and Given records.</p>
        </div>
      </div>
    </div>
  </section>

  <!-- D. Why MediKin (4 Feature Cards) -->
  <section id="why-medikin" class="lp-section">
    <div class="lp-container">
      <div class="lp-head">
        <div class="lp-head-tag">WHY MEDIKIN</div>
        <h2>Calm, structured medication organization</h2>
        <p>Replace scattered notes and guesswork with one dependable daily system.</p>
      </div>
      <div class="lp-grid-4">
        <div class="lp-card">
          <h3>Stay on Schedule</h3>
          <p>Clear daily timelines and supported local reminders help keep every routine consistent.</p>
        </div>
        <div class="lp-card">
          <h3>Care for Loved Ones</h3>
          <p>Maintain separate medication lists, schedules, and inventory for parents or family members.</p>
        </div>
        <div class="lp-card">
          <h3>Track Every Activity</h3>
          <p>Record Taken, Given, Skipped, and Missed doses with timestamps and auditable corrections.</p>
        </div>
        <div class="lp-card">
          <h3>Stay in Control</h3>
          <p>Monitor remaining stock, spot low-inventory alerts early, and export reports whenever needed.</p>
        </div>
      </div>
    </div>
  </section>

  <!-- E. How It Works (3 Steps) -->
  <section id="how-it-works" class="lp-section lp-section-alt">
    <div class="lp-container">
      <div class="lp-head">
        <div class="lp-head-tag">HOW IT WORKS</div>
        <h2>Up and running in three simple steps</h2>
      </div>
      <div class="lp-grid-3">
        <div class="lp-card">
          <div class="lp-step-num">01 — Create Your Profile</div>
          <h3>Choose personal or family care</h3>
          <p>Register in seconds and set up your own profile or add profiles for loved ones you care for.</p>
        </div>
        <div class="lp-card">
          <div class="lp-step-num">02 — Organize Medications</div>
          <h3>Add prescriptions &amp; schedules</h3>
          <p>Enter medication details, repeat patterns, reminder times, and starting stock quantities.</p>
        </div>
        <div class="lp-card">
          <div class="lp-step-num">03 — Track and Stay Updated</div>
          <h3>Log doses &amp; review progress</h3>
          <p>Record daily activities online or offline while MediKin updates your calendar, history, and supply count.</p>
        </div>
      </div>
    </div>
  </section>

  <!-- F. Care Modes (2 Cards) -->
  <section id="care-modes" class="lp-section">
    <div class="lp-container">
      <div class="lp-head">
        <div class="lp-head-tag">CARE MODES</div>
        <h2>Tailored to how you manage care</h2>
        <p>Start in the mode that fits today—and switch anytime in Settings.</p>
      </div>
      <div class="lp-grid-2">
        <div class="lp-card">
          <span class="lp-pill lp-pill-teal" style="margin-bottom:12px;">Individual</span>
          <h3 style="font-size:21px;">Personal Care</h3>
          <p>A distraction-free workspace focused solely on your own medication routine.</p>
          <ul class="lp-list">
            <li>Personal profiles</li>
            <li>Custom schedules</li>
            <li>Local reminders</li>
            <li>Daily progress</li>
            <li>Medication history</li>
          </ul>
          <div style="margin-top:20px;">
            <a href="<?= Helpers::e($baseUrl) ?>/register?mode=myself" class="lp-btn lp-btn-secondary">Start Personal Care</a>
          </div>
        </div>

        <div class="lp-card" style="border-color:var(--lp-primary);">
          <span class="lp-pill lp-pill-teal" style="margin-bottom:12px;">Shared Caregiving</span>
          <h3 style="font-size:21px;">Family and Caregiver Support</h3>
          <p>Coordinate daily medication routines across multiple loved ones with full clarity.</p>
          <ul class="lp-list">
            <li>Multiple profiles</li>
            <li>Assigned caregiver access</li>
            <li>Shared care responsibilities</li>
            <li>Activity tracking (Taken, Given, Skipped, Missed)</li>
            <li>Permission-based access</li>
          </ul>
          <div style="margin-top:20px;">
            <a href="<?= Helpers::e($baseUrl) ?>/register?mode=both" class="lp-btn lp-btn-primary">Start Family Care</a>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- G. Offline-First & H. Privacy Sections -->
  <section class="lp-section lp-section-alt">
    <div class="lp-container lp-grid-2">
      <div class="lp-card">
        <div class="lp-head-tag">OFFLINE-FIRST ARCHITECTURE</div>
        <h2 style="font-size:24px;margin-bottom:10px;">Your routine doesn't stop when the internet does.</h2>
        <p style="color:var(--lp-muted);margin:0 0 14px;">
          MediKin stores your daily schedule locally using IndexedDB on the web and SQLite in the native Android APK.
          Record doses offline and let MediKin synchronize safely with duplicate protection once connectivity returns.
        </p>
        <p style="font-size:13px;color:var(--lp-muted);margin:0;padding:12px;border-radius:10px;background:var(--lp-bg);">
          <strong>Reminder transparency:</strong> Web notifications work when permission is granted and the browser is active; they are not guaranteed when a browser is completely closed. For native local alarms, use the MediKin Android APK.
        </p>
      </div>

      <div class="lp-card">
        <div class="lp-head-tag">PRIVACY BY DESIGN</div>
        <h2 style="font-size:24px;margin-bottom:10px;">Your health information belongs to you.</h2>
        <p style="color:var(--lp-muted);margin:0 0 14px;">
          MediKin is built with strict privacy boundaries between personal care data and platform administration.
        </p>
        <ul class="lp-list">
          <li>Secure authentication with password hashing &amp; CSRF protection</li>
          <li>Private user profiles scoped strictly to account ownership</li>
          <li>Permission-based caregiver access for assigned profiles only</li>
          <li>Protected records &amp; portable JSON backups</li>
          <li>Privacy-focused administration (admins never browse private medications)</li>
        </ul>
      </div>
    </div>
  </section>

  <!-- I. Application Preview (5 Tabbed Views) -->
  <section id="features" class="lp-section">
    <div class="lp-container">
      <div class="lp-head">
        <div class="lp-head-tag">APPLICATION PREVIEW</div>
        <h2>Explore every module of MediKin</h2>
        <p>Consistent across desktop web, mobile web, and native Android.</p>
      </div>

      <div class="lp-tabs" role="tablist">
        <button type="button" class="lp-tab-btn active" data-lp-tab="dash">Dashboard</button>
        <button type="button" class="lp-tab-btn" data-lp-tab="meds">Medication Management</button>
        <button type="button" class="lp-tab-btn" data-lp-tab="cal">Calendar</button>
        <button type="button" class="lp-tab-btn" data-lp-tab="hist">Medication History</button>
        <button type="button" class="lp-tab-btn" data-lp-tab="care">Caregiver Management</button>
      </div>

      <div class="lp-card">
        <div class="lp-preview-panel active" data-lp-panel="dash">
          <div>
            <h3>Personalized Today Dashboard</h3>
            <p style="color:var(--lp-muted);margin:8px 0 14px;">See today's adherence rate, pending doses, upcoming reminders, and low-stock alerts at a glance.</p>
            <ul class="lp-list"><li>Instant Taken, Given, and Skipped recording</li><li>Live stock alerts &amp; sync status indicator</li></ul>
          </div>
          <div class="lp-mock-card" style="box-shadow:none;">
            <div style="display:flex;justify-content:space-between;margin-bottom:10px;"><strong>Today's Summary</strong><span class="lp-pill lp-pill-green">On Track</span></div>
            <div class="lp-mock-dose"><span>Scheduled Today</span><strong>4 doses</strong></div>
            <div class="lp-mock-dose"><span>Taken / Given</span><strong>3 doses</strong></div>
            <div class="lp-mock-dose" style="margin-bottom:0;"><span>Pending</span><strong>1 dose</strong></div>
          </div>
        </div>

        <div class="lp-preview-panel" data-lp-panel="meds">
          <div>
            <h3>Structured Medication Management</h3>
            <p style="color:var(--lp-muted);margin:8px 0 14px;">Keep brand/generic names, strengths, forms, routes, prescribing doctors, and refill counts organized per profile.</p>
            <ul class="lp-list"><li>Active, Paused, Completed &amp; Archived statuses</li><li>Search and filter across profiles</li></ul>
          </div>
          <div class="lp-mock-card" style="box-shadow:none;">
            <div class="lp-mock-dose"><span><strong>Prescription A</strong> · Oral Tablet</span><span class="lp-pill lp-pill-green">Active</span></div>
            <div class="lp-mock-dose"><span><strong>Daily Supplement</strong> · Softgel</span><span class="lp-pill lp-pill-green">Active</span></div>
            <div class="lp-mock-dose" style="margin-bottom:0;"><span><strong>Seasonal Relief</strong> · PRN</span><span class="lp-pill lp-pill-teal">As Needed</span></div>
          </div>
        </div>

        <div class="lp-preview-panel" data-lp-panel="cal">
          <div>
            <h3>Daily, Weekly &amp; Monthly Calendar</h3>
            <p style="color:var(--lp-muted);margin:8px 0 14px;">Spot completed days, in-progress schedules, and missed windows instantly with color-coded day markers.</p>
            <ul class="lp-list"><li>Switch between Month, Week, and Day views</li><li>Tap any day to inspect scheduled occurrences</li></ul>
          </div>
          <div class="lp-mock-card" style="box-shadow:none;">
            <strong style="display:block;margin-bottom:8px;">Monthly Adherence Indicators</strong>
            <div class="lp-mini-cal" style="border-top:none;padding-top:0;">
              <div class="lp-mini-day done">1</div><div class="lp-mini-day done">2</div><div class="lp-mini-day done">3</div>
              <div class="lp-mini-day today">4</div><div class="lp-mini-day">5</div><div class="lp-mini-day">6</div><div class="lp-mini-day">7</div>
            </div>
          </div>
        </div>

        <div class="lp-preview-panel" data-lp-panel="hist">
          <div>
            <h3>Centralized Medication History</h3>
            <p style="color:var(--lp-muted);margin:8px 0 14px;">Filter historical records by patient, status, or date range—and record audit-tracked corrections without losing past entries.</p>
            <ul class="lp-list"><li>Records who logged each dose</li><li>Export adherence reports to CSV or PDF</li></ul>
          </div>
          <div class="lp-mock-card" style="box-shadow:none;">
            <div class="lp-mock-dose"><span>08:04 AM · Recorded by Self</span><span class="lp-pill lp-pill-green">Taken</span></div>
            <div class="lp-mock-dose" style="margin-bottom:0;"><span>07:32 AM · Recorded by Caregiver</span><span class="lp-pill lp-pill-teal">Given</span></div>
          </div>
        </div>

        <div class="lp-preview-panel" data-lp-panel="care">
          <div>
            <h3>Caregiver Coordination</h3>
            <p style="color:var(--lp-muted);margin:8px 0 14px;">Assign trusted family caregivers to specific profiles so everyone knows who administered each dose.</p>
            <ul class="lp-list"><li>Assign caregivers to selected patients</li><li>Track Given doses with caregiver attribution</li></ul>
          </div>
          <div class="lp-mock-card" style="box-shadow:none;">
            <div class="lp-mock-dose"><span><strong>Primary Caregiver</strong> · Family</span><span class="lp-pill lp-pill-green">Active</span></div>
            <div class="lp-mock-dose" style="margin-bottom:0;"><span><strong>Weekend Caregiver</strong> · Family</span><span class="lp-pill lp-pill-green">Active</span></div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- J. FAQ Accordion (All 8 Questions) -->
  <section id="faq" class="lp-section lp-section-alt">
    <div class="lp-container">
      <div class="lp-head">
        <div class="lp-head-tag">FAQ</div>
        <h2>Frequently asked questions</h2>
      </div>
      <div class="lp-faq-wrap">
        <?php
        $faqs = [
            ['What is MediKin?', 'MediKin is an offline-first medication management and caregiving platform that helps individuals and families organize schedules, track Taken, Given, Skipped, and Missed doses, monitor refills, and review adherence history.'],
            ['Does MediKin work offline?', 'Yes. Daily medication viewing, profile/medication management, and activity logging work offline using IndexedDB on the web and SQLite in the native Android app, syncing safely when connectivity returns.'],
            ['Can I manage medications for my family?', 'Yes. Choose Family & Caregiver mode (or Both) to create separate profiles for family members—each with independent medications, schedules, history, and inventory.'],
            ['Can caregivers access assigned profiles?', 'Yes. You can register caregivers and assign them to specific patient profiles so administered doses are logged as Given with clear attribution.'],
            ['Does MediKin support local reminders?', 'Yes. MediKin supports native local notifications on Android and browser notifications on the web when permission is granted (note that browser notifications cannot be guaranteed if the browser is completely closed).'],
            ['Is my medication information private?', 'Yes. Records are strictly scoped to your authenticated account. Platform administrators only see aggregate counts and non-sensitive system logs—never your medication names, dosages, or private health notes.'],
            ['Is MediKin available on Android?', 'Yes. MediKin includes a genuine native Android APK built with Kotlin, SQLite, and native local notifications that integrates with the same PHP REST API.'],
            ['Does MediKin require an internet connection?', 'No. An internet connection is only needed when signing in to sync between devices or backing up to the server; ordinary daily medication tracking works offline.'],
        ];
        foreach ($faqs as $idx => [$q, $a]): ?>
          <div class="lp-faq-item <?= $idx === 0 ? 'open' : '' ?>">
            <button type="button" class="lp-faq-q" aria-expanded="<?= $idx === 0 ? 'true' : 'false' ?>">
              <span><?= Helpers::e($q) ?></span>
              <span class="lp-faq-icon" aria-hidden="true">+</span>
            </button>
            <div class="lp-faq-a"><?= Helpers::e($a) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <!-- K. Final Call to Action -->
  <section class="lp-section">
    <div class="lp-container">
      <div class="lp-cta-banner">
        <h2>Take control of your medication routine.</h2>
        <p>Organize your medications, coordinate family caregiving, and stay on track online or offline.</p>
        <div style="display:flex;justify-content:center;gap:12px;flex-wrap:wrap;">
          <a href="<?= Helpers::e($baseUrl) ?>/register" class="lp-btn lp-btn-white lp-btn-lg">Get Started</a>
          <a href="<?= Helpers::e($baseUrl) ?>/login" class="lp-btn lp-btn-outline-white lp-btn-lg">Sign In</a>
        </div>
      </div>
    </div>
  </section>
</main>

<!-- L. Footer -->
<footer class="lp-footer">
  <div class="lp-container">
    <div class="lp-footer-grid">
      <div>
        <a href="<?= Helpers::e($baseUrl) ?>/" class="lp-brand" style="margin-bottom:10px;">
          <img src="<?= Helpers::e($baseUrl) ?>/assets/img/medikin-logo.svg" alt="MediKin">
          <span>MediKin</span>
        </a>
        <p style="font-size:13.5px;color:var(--lp-muted);max-width:300px;margin:0;">
          Your medications, organized. Your loved ones, cared for. MediKin is an organization tool and does not provide medical advice.
        </p>
      </div>
      <div>
        <h4>Navigation</h4>
        <ul>
          <li><a href="#why-medikin">Why MediKin</a></li>
          <li><a href="#how-it-works">How It Works</a></li>
          <li><a href="#care-modes">Care Modes</a></li>
        </ul>
      </div>
      <div>
        <h4>Features</h4>
        <ul>
          <li><a href="#features">Application Preview</a></li>
          <li><a href="#faq">FAQ</a></li>
          <li><a href="<?= Helpers::e($baseUrl) ?>/register">Get Started</a></li>
        </ul>
      </div>
      <div>
        <h4>Account &amp; Privacy</h4>
        <ul>
          <li><a href="<?= Helpers::e($baseUrl) ?>/login">Sign In</a></li>
          <li><a href="#faq">Privacy Information</a></li>
        </ul>
      </div>
    </div>
    <div class="lp-footer-bottom">
      <span>&copy; <?= date('Y') ?> MediKin. All rights reserved.</span>
      <span>Not medical advice — always follow your doctor or pharmacist.</span>
    </div>
  </div>
</footer>

<script>
(function () {
  // Theme toggle + persistence
  const themeBtn = document.getElementById('lp-theme-toggle');
  const themeLbl = document.getElementById('lp-theme-label');
  function applyTheme(t) {
    document.documentElement.setAttribute('data-theme', t);
    try { localStorage.setItem('medikin_theme', t); } catch {}
    document.cookie = 'medikin_theme=' + encodeURIComponent(t) + '; path=/; max-age=' + (90 * 86400) + '; SameSite=Lax';
    if (themeLbl) themeLbl.textContent = t === 'dark' ? 'Light' : 'Dark';
  }
  const saved = (function () { try { return localStorage.getItem('medikin_theme'); } catch { return null; } })();
  if (saved === 'dark' || saved === 'light') applyTheme(saved);
  if (themeBtn) {
    themeBtn.addEventListener('click', () => {
      const cur = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
      applyTheme(cur === 'dark' ? 'light' : 'dark');
    });
  }

  // Mobile menu toggle
  const burger = document.getElementById('lp-hamburger');
  const drawer = document.getElementById('lp-mobile-drawer');
  if (burger && drawer) {
    burger.addEventListener('click', () => {
      const isOpen = drawer.classList.toggle('open');
      burger.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    });
    drawer.querySelectorAll('a').forEach((a) => a.addEventListener('click', () => drawer.classList.remove('open')));
  }

  // Application Preview Tabs
  document.querySelectorAll('[data-lp-tab]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const key = btn.dataset.lpTab;
      document.querySelectorAll('[data-lp-tab]').forEach((b) => b.classList.toggle('active', b === btn));
      document.querySelectorAll('[data-lp-panel]').forEach((p) => p.classList.toggle('active', p.dataset.lpPanel === key));
    });
  });

  // FAQ Accordion
  document.querySelectorAll('.lp-faq-q').forEach((btn) => {
    btn.addEventListener('click', () => {
      const item = btn.closest('.lp-faq-item');
      const willOpen = !item.classList.contains('open');
      item.classList.toggle('open', willOpen);
      btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
    });
  });
})();
</script>
