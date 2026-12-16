<?php
use App\Core\Helpers;
$theme = $cookiePrefs['theme'] ?? 'light';
$assetVer = static function (string $relPath): string {
    $full = MEDIKIN_ROOT . '/public/' . ltrim($relPath, '/');
    return (string) (@filemtime($full) ?: '2');
};
?>
<!DOCTYPE html>
<html lang="<?= Helpers::e($cookiePrefs['language'] ?? 'en') ?>" data-theme="<?= Helpers::e($theme) ?>">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="theme-color" content="#0F766E">
  <title><?= Helpers::e($pageTitle) ?> — MediKin</title>
  <link rel="icon" type="image/svg+xml" href="<?= Helpers::e($baseUrl) ?>/assets/img/medikin-logo.svg">
  <link rel="stylesheet" href="<?= Helpers::e($baseUrl) ?>/assets/css/medikin.css?v=<?= $assetVer('assets/css/medikin.css') ?>">
</head>
<body data-page="<?= Helpers::e($activeNav) ?>">
  <div style="position:fixed;top:14px;left:18px;right:18px;display:flex;justify-content:space-between;align-items:center;z-index:20;">
    <a href="<?= Helpers::e($baseUrl) ?>/" class="btn btn-secondary btn-sm">&lsaquo; Home</a>
    <button type="button" id="btn-theme-toggle" class="btn btn-secondary btn-sm theme-toggle-btn">
      <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
      <span id="theme-toggle-label"><?= $theme === 'dark' ? 'Light' : 'Dark' ?></span>
    </button>
  </div>
  <div class="auth-page">
    <?= $content ?>
  </div>
  <div id="toast-container" class="toast-container" aria-live="polite"></div>
  <script>
    window.MEDIKIN = {
      baseUrl: <?= json_encode($baseUrl) ?>,
      apiBase: <?= json_encode($baseUrl . '/api/v1') ?>,
      csrfToken: <?= json_encode($csrfToken) ?>
    };
    try { sessionStorage.clear(); } catch (e) {}
    (function () {
      const btn = document.getElementById('btn-theme-toggle');
      function applyTheme(t) {
        document.documentElement.setAttribute('data-theme', t);
        try { localStorage.setItem('medikin_theme', t); } catch {}
        document.cookie = 'medikin_theme=' + encodeURIComponent(t) + '; path=/; max-age=' + (90 * 86400) + '; SameSite=Lax';
        const lbl = document.getElementById('theme-toggle-label');
        if (lbl) lbl.textContent = t === 'dark' ? 'Light' : 'Dark';
      }
      const saved = (function () { try { return localStorage.getItem('medikin_theme'); } catch { return null; } })();
      if (saved === 'dark' || saved === 'light') applyTheme(saved);
      if (btn) btn.addEventListener('click', () => {
        const cur = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
        applyTheme(cur === 'dark' ? 'light' : 'dark');
      });
    })();
  </script>
  <script src="<?= Helpers::e($baseUrl) ?>/assets/js/api.js?v=<?= $assetVer('assets/js/api.js') ?>"></script>
</body>
</html>
