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
  <meta name="theme-color" content="#087F75">
  <title>MediKin — <?= Helpers::e($pageTitle) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Manrope:wght@700;800&display=swap" rel="stylesheet">
  <link rel="manifest" href="<?= Helpers::e($baseUrl) ?>/manifest.json">
  <link rel="icon" type="image/svg+xml" href="<?= Helpers::e($baseUrl) ?>/assets/img/medikin-logo.svg">
  <link rel="stylesheet" href="<?= Helpers::e($baseUrl) ?>/assets/css/landing.css?v=<?= $assetVer('assets/css/landing.css') ?>">
</head>
<body data-page="landing">
  <?= $content ?>
</body>
</html>
