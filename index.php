<?php
/**
 * Music Collection Manager
 * Main application page with authentication
 */

// Include authentication (this will handle session management)
require_once __DIR__ . '/config/auth_config.php';
require_once __DIR__ . '/config/webauthn_helper.php';

// Include reusable components
require_once __DIR__ . '/components/components.php';

// Ensure session is started with proper configuration
ensureSessionStarted();

// Load theme and display mode from unified settings to prevent flash
$settingsFile = __DIR__ . '/data/settings.json';
$defaultSettings = [
    'theme' => [
        'primary_color' => '#667eea',
        'gradient_color_1' => '#667eea',
        'gradient_color_2' => '#764ba2'
    ],
    'display_mode' => [
        'theme' => 'dark'
    ],
    'app' => [
        'title' => 'Music Collection',
        'show_header_equalizer' => true,
        'header_equalizer_animation' => 'loop',
    ]
];

$settings = $defaultSettings;
if (file_exists($settingsFile)) {
    clearstatcache(true, $settingsFile);
    $content = file_get_contents($settingsFile);
    $decoded = json_decode($content, true);
    if (is_array($decoded)) {
        // Merge shallowly for the sections we need
        if (isset($decoded['theme']) && is_array($decoded['theme'])) {
            $settings['theme'] = array_merge($settings['theme'], $decoded['theme']);
        }
        if (isset($decoded['display_mode']) && is_array($decoded['display_mode'])) {
            $settings['display_mode'] = array_merge($settings['display_mode'], $decoded['display_mode']);
        }
        if (isset($decoded['app']) && is_array($decoded['app'])) {
            $settings['app'] = array_merge($settings['app'], $decoded['app']);
        }
    }
}

$themeColors = $settings['theme'];
if (empty($themeColors['primary_color'])) {
    $themeColors['primary_color'] = isset($themeColors['gradient_color_1'])
        ? $themeColors['gradient_color_1']
        : '#667eea';
}
$displayMode = $settings['display_mode']['theme'];
$appTitle = $settings['app']['title'];
$showHeaderEqualizer = !isset($settings['app']['show_header_equalizer']) || $settings['app']['show_header_equalizer'];
$headerEqualizerAnimation = isset($settings['app']['header_equalizer_animation'])
    ? (string) $settings['app']['header_equalizer_animation']
    : 'loop';
$allowedEqualizerAnimations = array('loop', 'hover', 'once');
if (!in_array($headerEqualizerAnimation, $allowedEqualizerAnimations, true)) {
    $headerEqualizerAnimation = 'loop';
}
$appDescription = isset($settings['app']['description']) ? (string)$settings['app']['description'] : '';
$appMetaDescription = isset($settings['app']['meta_description']) && $settings['app']['meta_description'] !== ''
    ? (string)$settings['app']['meta_description']
    : 'Track your vinyl music collection with album covers, tracklists, and Discogs integration. Organize your music library by artist, album, release year, and ownership status.';

// Handle error messages from redirects
$errorMessage = '';
if (isset($_GET['error'])) {
    switch ($_GET['error']) {
        case 'setup_requires_auth':
            $errorMessage = 'You must be logged in to access the setup page.';
            break;
        default:
            $errorMessage = 'An error occurred.';
            break;
    }
}

// Load Discogs format list for Add Album modal dropdown (single source of truth)
$formatsFile = __DIR__ . '/data/discogs_formats.json';
$discogsFormats = [];
if (file_exists($formatsFile)) {
    $content = file_get_contents($formatsFile);
    $decoded = json_decode($content, true);
    if (is_array($decoded)) {
        $discogsFormats = $decoded;
    }
}
if (empty($discogsFormats)) {
    $discogsFormats = ['Vinyl', 'CD', 'Cassette', 'File', 'LP', 'EP', '7"', '10"', '12"'];
}

// Override session cache headers to allow back/forward cache
// This is safe because we're not caching sensitive data, just the page structure
header('Cache-Control: public, max-age=3600'); // Cache for 1 hour
header('Expires: ' . gmdate('D, d M Y H:i:s \G\M\T', time() + 3600));
header('Last-Modified: ' . gmdate('D, d M Y H:i:s \G\M\T', time()));
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?= $displayMode ?>"<?php if ($displayMode === 'dark'): ?> style="background: #000000; color: #ffffff;"<?php endif; ?>>
<head>
  <!-- Apply theme immediately to prevent flash -->
  <script>
    // Apply theme immediately to prevent flash of light mode
    (function() {
      const savedMode = '<?= $displayMode ?>';
      if (savedMode === 'dark') {
        document.documentElement.setAttribute('data-theme', 'dark');
        // Also apply inline styles immediately
        document.documentElement.style.setProperty('--bg-primary', '#1a1a1a');
        document.documentElement.style.setProperty('--bg-secondary', '#2d2d2d');
        document.documentElement.style.setProperty('--text-primary', '#e0e0e0');
        document.documentElement.style.setProperty('--text-light', '#ffffff');
        // Only apply body styles if body exists
        if (document.body) {
          document.body.style.backgroundColor = '#000000';
          document.body.style.color = '#ffffff';
        }
      } else {
        document.documentElement.setAttribute('data-theme', 'light');
        var bootGradient1 = <?= json_encode($themeColors['gradient_color_1']) ?>;
        var bootGradient2 = <?= json_encode($themeColors['gradient_color_2']) ?>;
        var applyLightGradientBoot = function() {
          if (!document.body) {
            return;
          }
          document.body.style.background =
            'linear-gradient(135deg, ' + bootGradient1 + ' 0%, ' + bootGradient2 + ' 100%)';
        };
        if (document.body) {
          applyLightGradientBoot();
        } else {
          document.addEventListener('DOMContentLoaded', applyLightGradientBoot);
        }
      }
    })();
  </script>
  
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">

  <?php
  $mainCssVer = @filemtime(__DIR__ . '/assets/css/main.css') ?: time();
  $criticalCssVer = @filemtime(__DIR__ . '/assets/css/critical.css') ?: time();
  $criticalDarkCssVer = @filemtime(__DIR__ . '/assets/css/critical-dark.css') ?: time();
  $themePaletteJsVer = @filemtime(__DIR__ . '/assets/js/theme-palette.js') ?: time();
  $appJsVer = @filemtime(__DIR__ . '/assets/js/app.js') ?: time();
  $appMinJsVer = @filemtime(__DIR__ . '/assets/js/app.min.js') ?: time();
  $faviconVer = @filemtime(__DIR__ . '/favicon.svg') ?: time();
  $installIconVer = @filemtime(__DIR__ . '/apple-touch-icon.png') ?: time();
  $httpHost = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '';
  // Lando: unminified theme-palette.js + app.js. Production: single app.min.js (palette is bundled).
  $loadUnminifiedAppJs = (strpos($httpHost, '.lndo.site') !== false);
  ?>
  
  <!-- Critical CSS first, then full stylesheet (blocking — avoids FOUC from async main.css). -->
  <link rel="stylesheet" href="assets/css/critical.css?v=<?= (int) $criticalCssVer ?>">
  <link rel="stylesheet" href="assets/css/critical-dark.css?v=<?= (int) $criticalDarkCssVer ?>">
  <link rel="stylesheet" href="assets/css/main.css?v=<?= (int) $mainCssVer ?>">
  <meta name="description" content="<?= htmlspecialchars($appMetaDescription) ?>">
  <meta name="browsermode" content="application">
  <meta name="keywords" content="music collection, vinyl records, album database, Discogs, music library, album covers, tracklists">
  <meta name="author" content="Music Collection App">
  <meta name="robots" content="index, follow">
  <meta property="og:title" content="<?= htmlspecialchars($appTitle) ?>">
  <meta property="og:description" content="<?= htmlspecialchars($appMetaDescription) ?>">
  <meta property="og:type" content="website">
  <meta property="og:url" content="">
  <meta property="og:image" content="">
  <meta name="twitter:card" content="summary">
  <meta name="twitter:title" content="<?= htmlspecialchars($appTitle) ?>">
  <meta name="twitter:description" content="<?= htmlspecialchars($appMetaDescription) ?>">
  <title><?= htmlspecialchars($appTitle) ?></title>
  
  <!-- Favicon and App Icons -->
  <link rel="icon" type="image/svg+xml" href="favicon.svg?v=<?= (int) $faviconVer ?>">
  <link rel="icon" type="image/x-icon" href="favicon.ico?v=<?= (int) $faviconVer ?>">
  <link rel="icon" type="image/png" sizes="16x16" href="favicon-16x16.png?v=<?= (int) $faviconVer ?>">
  <link rel="icon" type="image/png" sizes="32x32" href="favicon-32x32.png?v=<?= (int) $faviconVer ?>">
  <link rel="apple-touch-icon" sizes="180x180" href="apple-touch-icon.png?v=<?= (int) $installIconVer ?>">
  <link rel="manifest" href="site.webmanifest.php?v=<?= (int) $installIconVer ?>">
  
  <!-- Preload the app script. Fonts are the system stack in CSS, so nothing is fetched from Google. -->
  <?php if ($loadUnminifiedAppJs): ?>
  <link rel="preload" href="assets/js/theme-palette.js?v=<?= (int) $themePaletteJsVer ?>" as="script">
  <link rel="preload" href="assets/js/app.js?v=<?= (int) $appJsVer ?>" as="script">
  <?php else: ?>
  <link rel="preload" href="assets/js/app.min.js?v=<?= (int) $appMinJsVer ?>" as="script">
  <?php endif; ?>
  
</head>
<body>
  <!-- Global toast (fixed to viewport; must stay outside transformed panels). -->
  <div id="message" class="message<?php echo !empty($errorMessage) ? ' show error' : ''; ?>" role="status" aria-live="polite">
      <?php if (!empty($errorMessage)): ?>
          <strong>Error:</strong> <?php echo htmlspecialchars($errorMessage); ?>
      <?php endif; ?>
  </div>

  <div class="container">
    <!-- Header -->
    <div class="header">
      <div class="header-title">
        <?php if ($showHeaderEqualizer): ?>
          <?= renderHeaderEqualizerIcon($headerEqualizerAnimation) ?>
        <?php endif; ?>
        <h1><?= htmlspecialchars($appTitle) ?></h1>
      </div>
      <div id="headerSearch" class="header-search">
        <div class="search-box">
          <label for="searchInput" class="sr-only">
            <span>Search albums, artists, or styles</span>
          </label>
          <div class="search-input-wrapper">
            <input type="text" id="searchInput" placeholder="Search albums, artists, or styles (e.g., style: rock)...">
            <button type="button" id="clearSearch" class="clear-search-btn" title="Clear search" aria-label="Clear search">
              <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" aria-hidden="true">
                <path d="M4.646 4.646a.5.5 0 0 1 .708 0L8 7.293l2.646-2.647a.5.5 0 0 1 .708.708L8.707 8l2.647 2.646a.5.5 0 0 1-.708.708L8 8.707l-2.646 2.647a.5.5 0 0 1-.708-.708L7.293 8 4.646 5.354a.5.5 0 0 1 0-.708z"/>
              </svg>
            </button>
          </div>
        </div>
      </div>
      <div class="auth-controls">
        <button type="button" id="searchToggleBtn" class="btn-settings" title="Search" aria-label="Search" aria-expanded="false" aria-controls="headerSearch">
          <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16">
            <path d="M11.742 10.344a6.5 6.5 0 1 0-1.397 1.398h-.001c.03.04.062.078.098.115l3.85 3.85a1 1 0 0 0 1.415-1.414l-3.85-3.85a1.007 1.007 0 0 0-.115-.1zM12 6.5a5.5 5.5 0 1 1-11 0 5.5 5.5 0 0 1 11 0z"/>
          </svg>
        </button>
        <svg xmlns="http://www.w3.org/2000/svg" class="face-id-sprite" aria-hidden="true">
          <symbol id="faceIdIcon" viewBox="0 0 80 80">
            <g fill="currentColor" fill-rule="nonzero">
              <path d="M4.11428571,21.9428571 L4.11428571,13.0285714 C4.11428571,7.99327149 7.99327149,4.11428571 13.0285714,4.11428571 L21.9428571,4.11428571 C23.0789858,4.11428571 24,3.19327149 24,2.05714286 C24,0.921014229 23.0789858,0 21.9428571,0 L13.0285714,0 C5.72101423,0 0,5.72101423 0,13.0285714 L0,21.9428571 C0,23.0789858 0.921014229,24 2.05714286,24 C3.19327149,24 4.11428571,23.0789858 4.11428571,21.9428571 Z"/>
              <path transform="translate(68.070175, 11.929825) scale(-1, 1) translate(-68.070175, -11.929825) translate(56.140351, 0)" d="M4.11428571,21.9428571 L4.11428571,13.0285714 C4.11428571,7.99327149 7.99327149,4.11428571 13.0285714,4.11428571 L21.9428571,4.11428571 C23.0789858,4.11428571 24,3.19327149 24,2.05714286 C24,0.921014229 23.0789858,0 21.9428571,0 L13.0285714,0 C5.72101423,0 0,5.72101423 0,13.0285714 L0,21.9428571 C0,23.0789858 0.921014229,24 2.05714286,24 C3.19327149,24 4.11428571,23.0789858 4.11428571,21.9428571 Z"/>
              <path transform="translate(11.929825, 68.070175) scale(1, -1) translate(-11.929825, -68.070175) translate(0, 56.140351)" d="M4.11428571,21.9428571 L4.11428571,13.0285714 C4.11428571,7.99327149 7.99327149,4.11428571 13.0285714,4.11428571 L21.9428571,4.11428571 C23.0789858,4.11428571 24,3.19327149 24,2.05714286 C24,0.921014229 23.0789858,0 21.9428571,0 L13.0285714,0 C5.72101423,0 0,5.72101423 0,13.0285714 L0,21.9428571 C0,23.0789858 0.921014229,24 2.05714286,24 C3.19327149,24 4.11428571,23.0789858 4.11428571,21.9428571 Z"/>
              <path transform="translate(68.070175, 68.070175) scale(-1, -1) translate(-68.070175, -68.070175) translate(56.140351, 56.140351)" d="M4.11428571,21.9428571 L4.11428571,13.0285714 C4.11428571,7.99327149 7.99327149,4.11428571 13.0285714,4.11428571 L21.9428571,4.11428571 C23.0789858,4.11428571 24,3.19327149 24,2.05714286 C24,0.921014229 23.0789858,0 21.9428571,0 L13.0285714,0 C5.72101423,0 0,5.72101423 0,13.0285714 L0,21.9428571 C0,23.0789858 0.921014229,24 2.05714286,24 C3.19327149,24 4.11428571,23.0789858 4.11428571,21.9428571 Z"/>
              <path transform="translate(21.754386, 28.070175)" d="M0,2.14285714 L0,7.86037654 C0,9.04384386 0.8954305,10.0032337 2,10.0032337 C3.1045695,10.0032337 4,9.04384386 4,7.86037654 L4,2.14285714 C4,0.959389822 3.1045695,0 2,0 C0.8954305,0 0,0.959389822 0,2.14285714 Z"/>
              <path transform="translate(54.736842, 28.070175)" d="M0,2.14285714 L0,7.86037654 C0,9.04384386 0.8954305,10.0032337 2,10.0032337 C3.1045695,10.0032337 4,9.04384386 4,7.86037654 L4,2.14285714 C4,0.959389822 3.1045695,0 2,0 C0.8954305,0 0,0.959389822 0,2.14285714 Z"/>
              <path d="M25.9319616,59.0829234 C29.8331111,62.7239962 34.5578726,64.5614035 40,64.5614035 C45.4421274,64.5614035 50.1668889,62.7239962 54.0680384,59.0829234 C54.9180398,58.2895887 54.9639773,56.9574016 54.1706427,56.1074002 C53.377308,55.2573988 52.0451209,55.2114613 51.1951195,56.0047959 C48.0787251,58.9134307 44.382434,60.3508772 40,60.3508772 C35.617566,60.3508772 31.9212749,58.9134307 28.8048805,56.0047959 C27.9548791,55.2114613 26.622692,55.2573988 25.8293573,56.1074002 C25.0360227,56.9574016 25.0819602,58.2895887 25.9319616,59.0829234 Z"/>
              <path d="M40,30.1754386 L40,44.9122807 C40,45.85537 39.539042,46.3157895 38.5912711,46.3157895 L37.1929825,46.3157895 C36.0302777,46.3157895 35.0877193,47.2583479 35.0877193,48.4210526 C35.0877193,49.5837574 36.0302777,50.5263158 37.1929825,50.5263158 L38.5912711,50.5263158 C41.8633505,50.5263158 44.2105263,48.1818819 44.2105263,44.9122807 L44.2105263,30.1754386 C44.2105263,29.0127339 43.2679679,28.0701754 42.1052632,28.0701754 C40.9425584,28.0701754 40,29.0127339 40,30.1754386 Z"/>
            </g>
          </symbol>
        </svg>
        <button type="button" id="settingsToggleBtn" class="btn-settings" title="Settings" aria-label="Settings" aria-expanded="false" aria-controls="settingsModal">
          <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16">
            <path d="M8 4.754a3.246 3.246 0 1 0 0 6.492 3.246 3.246 0 0 0 0-6.492zM5.754 8a2.246 2.246 0 1 1 4.492 0 2.246 2.246 0 0 1-4.492 0z"/>
            <path d="M9.796 1.343c-.527-1.79-3.065-1.79-3.592 0l-.094.319a.873.873 0 0 1-1.255.52l-.292-.16c-1.64-.892-3.433.902-2.54 2.541l.159.292a.873.873 0 0 1-.52 1.255l-.319.094c-1.79.527-1.79 3.065 0 3.592l.319.094a.873.873 0 0 1 .52 1.255l-.16.292c-.892 1.64.901 3.434 2.541 2.54l.292-.159a.873.873 0 0 1 1.255.52l.094.319c.527 1.79 3.065 1.79 3.592 0l.094-.319a.873.873 0 0 1 1.255-.52l.292.16c1.64.893 3.434-.902 2.54-2.541l-.159-.292a.873.873 0 0 1 .52-1.255l.319-.094c1.79-.527 1.79-3.065 0-3.592l-.319-.094a.873.873 0 0 1-.52-1.255l.16-.292c.893-1.64-.902-3.433-2.541-2.54l-.292.159a.873.873 0 0 1-1.255-.52l-.094-.319zm-2.633.283c.246-.835 1.428-.835 1.674 0l.094.319a1.873 1.873 0 0 0 2.693 1.115l.291-.16c.764-.415 1.6.42 1.184 1.185l-.159.292a1.873 1.873 0 0 0 1.116 2.692l.318.094c.835.246.835 1.428 0 1.674l-.319.094a1.873 1.873 0 0 0-1.115 2.693l.16.291c.415.764-.42 1.6-1.185 1.184l-.291-.159a1.873 1.873 0 0 0-2.693 1.116l-.094.318c-.246.835-1.428.835-1.674 0l-.094-.319a1.873 1.873 0 0 0-2.692-1.115l-.292.16c-.764.415-1.6-.42-1.184-1.185l.159-.291A1.873 1.873 0 0 0 1.945 8.93l-.319-.094c-.835-.246-.835-1.428 0-1.674l.319-.094A1.873 1.873 0 0 0 3.06 4.377l-.16-.292c-.415-.764.42-1.6 1.185-1.184l.292.159a1.873 1.873 0 0 0 2.692-1.115l.094-.319z"/>
          </svg>
        </button>
        <button id="sidebarToggleBtn" class="btn-settings" title="Click to Open Collection Statistics" aria-label="Click to Open Collection Statistics">
          <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 16 16" style="display: block; pointer-events: none;">
            <!-- Horizontal bar chart - using explicit fill colors for Safari compatibility -->
            <rect x="2" y="2" width="12" height="2" rx="0.5" fill="currentColor"/>
            <rect x="2" y="5.5" width="9" height="2" rx="0.5" fill="currentColor" fill-opacity="0.8"/>
            <rect x="2" y="9" width="14" height="2" rx="0.5" fill="currentColor" fill-opacity="0.6"/>
            <rect x="2" y="12.5" width="7" height="2" rx="0.5" fill="currentColor" fill-opacity="0.4"/>
          </svg>
        </button>
        <button id="sidebarCloseBtn" class="btn-settings panel-close-btn panel-close-btn--rotate" title="Close Statistics" aria-label="Close Statistics" style="display: none;">
          <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16">
            <path d="M2.146 2.854a.5.5 0 1 1 .708-.708L8 7.293l5.146-5.147a.5.5 0 0 1 .708.708L8.707 8l5.147 5.146a.5.5 0 0 1-.708.708L8 8.707l-5.146 5.147a.5.5 0 0 1-.708-.708L7.293 8 2.146 2.854Z"/>
          </svg>
        </button>
      </div>
    </div>

    <!-- Optional Description -->
    <div class="description">
      <?php if ($appDescription !== ''): ?>
        <p><?= nl2br(htmlspecialchars($appDescription)) ?></p>
      <?php endif; ?>
    </div>

    <!-- Main Content Area with Sidebar -->
    <main class="content-with-sidebar">
      <!-- Main Content -->
      <div class="main-content">
        <!-- Loading Spinner -->
        <div id="loading" class="loading">
          <div class="spinner"></div>
        </div>

        <!-- Albums Table -->
        <div class="table-container">
          <table id="albumsTable" class="music-table">
            <thead>
              <tr>
                <th colspan="2" class="sortable-header" data-sort="album">Album <span class="sort-indicator"></span></th>
                <th class="sortable-header" data-sort="year">Year <span class="sort-indicator"></span></th>
                <th class="column-own">Own</th>
                <th class="column-want">Want</th>
                <th class="column-actions">Actions</th>
              </tr>
            </thead>
            <tbody>
              <!-- Albums will be loaded here -->
            </tbody>
          </table>
          <div id="albumsLoadMoreStatus" class="albums-load-more-status" hidden></div>
          <div id="albumsScrollSentinel" class="albums-scroll-sentinel" aria-hidden="true"></div>
        </div>
      </div>
    </main>
  </div>

  <!-- Right Sidebar for Desktop Stats -->
  <div class="sidebar collapsed" style="position:fixed;top:0;right:0;transform:translateX(100%);pointer-events:none;z-index:1000;overflow:hidden;">
    <div class="sidebar-stats-title">
      <h2>Collection Statistics</h2>
      <button id="sidebarCloseBtn" class="btn-settings panel-close-btn panel-close-btn--rotate" title="Close Statistics" aria-label="Close Statistics">
        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16">
          <path d="M2.146 2.854a.5.5 0 1 1 .708-.708L8 7.293l5.146-5.147a.5.5 0 0 1 .708.708L8.707 8l5.147 5.146a.5.5 0 0 1-.708.708L8 8.707l-5.146 5.147a.5.5 0 0 1-.708-.708L7.293 8 2.146 2.854Z"/>
        </svg>
      </button>
    </div>
    <div class="sidebar-stats" id="sidebarStats">
      <div class="sidebar-filters">
        <div class="filter-buttons">
          <button class="filter-btn active" data-filter="owned">Own</button>
          <button class="filter-btn" data-filter="wanted">Want</button>
          <button class="filter-btn" data-filter="all">Total</button>
        </div>
      </div>
      <!-- Top 10 Years Bar Chart -->
      <div class="sidebar-stat-section">
        <h3>Top 10 Years</h3>
        <div class="bar-chart" id="sidebarYearChart">
          <!-- Bar chart will be populated here -->
        </div>
      </div>
      
      <!-- Top 10 Styles Pie Chart -->
      <div class="sidebar-stat-section">
        <h3>Top 10 Styles</h3>
        <div class="pie-chart" id="sidebarStyleChart">
          <!-- Pie chart will be populated here -->
        </div>
      </div>
      
      <!-- Top 10 Formats Pie Chart -->
      <div class="sidebar-stat-section">
        <h3>Top 10 Formats</h3>
        <div class="pie-chart" id="sidebarFormatChart">
          <!-- Pie chart will be populated here -->
        </div>
      </div>
      
      <!-- Top 10 Labels Pie Chart -->
      <div class="sidebar-stat-section">
        <h3>Top 10 Labels</h3>
        <div class="pie-chart" id="sidebarLabelChart">
          <!-- Pie chart will be populated here -->
        </div>
      </div>
    </div>
  </div>

  <!-- Add/Edit Album Modal -->
  <div id="albumModal" class="modal">
    <div class="modal-content">
      <div class="modal-panel-title">
        <h2>Add New Album</h2>
        <?php echo renderPanelCloseButton('Close'); ?>
      </div>
      <form id="albumForm" autocomplete="off">
        <div class="album-form-columns">
          <div class="album-form-col album-form-col-details">
            <div class="form-group barcode-lookup-group">
              <label for="barcodeInput">Look up by Barcode</label>
              <p class="barcode-hint">Enter barcode (<abbr title="Universal Product Code">UPC</abbr>/<abbr title="European Article Number">EAN</abbr>), or scan with your phone.</p>
              <div class="barcode-input-row">
                <input type="text" id="barcodeInput" name="barcode" placeholder="e.g. 0724349625621" inputmode="numeric" pattern="[0-9]*" autocomplete="one-time-code">
                <div class="barcode-action-row">
                  <button type="button" id="barcodeLookupBtn" class="btn-barcode-lookup" title="Look up album from Discogs">Look up</button>
                  <button type="button" id="barcodeScanBtn" class="btn-barcode-scan" title="Scan barcode with camera" aria-expanded="false" aria-controls="barcodeScannerContainer">Scan</button>
                </div>
              </div>
              <div id="barcodeLookupMessage" class="barcode-lookup-message" style="display: none;"></div>
              <div id="barcodeScannerContainer" class="barcode-scanner-container" hidden>
                <p id="barcodeScannerStatus" class="barcode-scanner-status sr-only" role="status" aria-live="polite" aria-atomic="true"></p>
                <canvas id="barcodeScannerPreview" class="barcode-scanner-preview" width="320" height="240" aria-hidden="true"></canvas>
                <p id="barcodeScannerHint" class="barcode-scanner-hint">Point your camera at a barcode</p>
                <button type="button" id="barcodeScanCloseBtn" class="btn-cancel">Cancel scanning</button>
              </div>
            </div>
            <div class="form-group">
              <label for="artistName" class="sr-only">Artist Name <span class="required" title="Required field">*</span></label>
              <div id="artistAutocomplete" class="autocomplete-container">
                <input type="text" id="artistName" name="artistName" placeholder="Artist name (required)" required autocomplete="off">
                <div class="autocomplete-list"></div>
              </div>
            </div>

            <div class="form-group">
              <label for="formatFilter" class="sr-only">Format Filter <span class="required" title="Required field">*</span></label>
              <select id="formatFilter" name="formatFilter">
                <option value="">All Formats</option>
                <?php foreach ($discogsFormats as $format): ?>
                <option value="<?= htmlspecialchars($format, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($format, ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="form-group">
              <label for="albumName" class="sr-only">Album Name <span class="required" title="Required field">*</span></label>
              <div id="albumAutocomplete" class="autocomplete-container">
                <input type="text" id="albumName" name="albumName" placeholder="Album name (required)" required autocomplete="off">
                <div class="autocomplete-list"></div>
              </div>
            </div>

            <input type="hidden" id="releaseYear" name="releaseYear">
            <input type="hidden" id="albumFormat" name="albumFormat">
            <input type="hidden" id="label" name="label">
            <input type="hidden" id="producer" name="producer">

            <fieldset class="form-group album-status-fieldset">
              <legend>
                Album Status <span class="required" title="Required field">*</span>
              </legend>
              <div class="radio-group">
                <label for="isOwned">
                  <input type="radio" id="isOwned" name="albumStatus" value="owned" required>
                  Own this album
                </label>
                <label for="wantToOwn">
                  <input type="radio" id="wantToOwn" name="albumStatus" value="wanted">
                  Want this album
                </label>
              </div>
            </fieldset>
          </div>

          <div class="album-form-col album-form-col-condition">
            <div class="form-group condition-notes-group">
              <strong>Condition &amp; Notes</strong>
              <p class="condition-notes-hint">Synced on Discogs import (non-empty Discogs values) and export (local values, including clears). Wantlist syncs notes only.</p>
              <label for="mediaCondition" class="sr-only">Media condition</label>
              <select id="mediaCondition" name="mediaCondition">
                <option value="">Media condition</option>
                <option value="Mint (M)">Mint (M) — Perfect; rarely used</option>
                <option value="Near Mint (NM or M-)">Near Mint (NM or M-) — Looks/plays as new</option>
                <option value="Very Good Plus (VG+)">Very Good Plus (VG+) — Light cosmetic wear; plays clean</option>
                <option value="Very Good (VG)">Very Good (VG) — Audible wear; still listenable</option>
                <option value="Good Plus (G+)">Good Plus (G+) — More noise/wear; plays through</option>
                <option value="Good (G)">Good (G) — Significant wear and noise</option>
                <option value="Fair (F)">Fair (F) — Damaged; may skip</option>
                <option value="Poor (P)">Poor (P) — Barely playable</option>
              </select>
              <label for="sleeveCondition" class="sr-only">Sleeve condition</label>
              <select id="sleeveCondition" name="sleeveCondition">
                <option value="">Sleeve condition</option>
                <option value="Mint (M)">Mint (M) — Perfect cover</option>
                <option value="Near Mint (NM or M-)">Near Mint (NM or M-) — No creases, splits, or cut-outs</option>
                <option value="Very Good Plus (VG+)">Very Good Plus (VG+) — Minor wear or small seam split</option>
                <option value="Very Good (VG)">Very Good (VG) — Noticeable wear, writing, or tape</option>
                <option value="Good Plus (G+)">Good Plus (G+) — Heavier cover wear</option>
                <option value="Good (G)">Good (G) — Significant cover damage</option>
                <option value="Fair (F)">Fair (F) — Badly damaged cover</option>
                <option value="Poor (P)">Poor (P) — Barely holds the record</option>
              </select>
              <label for="albumNotes" class="sr-only">Notes</label>
              <textarea id="albumNotes" name="albumNotes" rows="3" maxlength="2000" placeholder="Notes (optional)"></textarea>
            </div>
          </div>
        </div>
        
        <!-- Modal Error Message -->
        <div id="modalMessage" class="modal-message"></div>
        
        <div class="form-buttons">
          <button type="button" id="viewRecordBtn" class="btn-view-record" style="display: none;">View Record</button>
          <button type="button" id="cancelBtn" class="btn-cancel">Cancel</button>
          <button type="submit" class="btn-save">Save Album</button>
        </div>
      </form>
    </div>
  </div>

      <!-- Cover Art Modal -->
    <div id="coverModal" class="modal">
      <div class="modal-content cover-modal-content">
        <div class="modal-panel-title cover-modal-panel-title">
          <h2 id="coverModalTitle">Album cover</h2>
          <?php echo renderPanelCloseButton('Close'); ?>
        </div>
        <p id="coverModalSubtitle" class="cover-modal-subtitle cover-modal-artist"></p>
        <div class="cover-modal-body">
          <div class="cover-modal-stage">
            <button type="button" id="coverModalPrev" class="cover-modal-nav cover-modal-prev" aria-label="Previous image" hidden>&lsaquo;</button>
            <img id="coverModalImage" src="" alt="Cover art preview" class="cover-modal-image">
            <button type="button" id="coverModalNext" class="cover-modal-nav cover-modal-next" aria-label="Next image" hidden>&rsaquo;</button>
          </div>
          <div id="coverModalCounter" class="cover-modal-counter" hidden aria-live="polite"></div>
        </div>
      </div>
    </div>

    <!-- Tracklist Modal -->
    <div id="tracklistModal" class="modal">
      <div class="modal-content tracklist-modal-content">
        <div class="modal-panel-title tracklist-modal-panel-title">
          <h2 id="tracklistModalTitle">Track list</h2>
          <?php echo renderPanelCloseButton('Close'); ?>
        </div>
        <div class="tracklist-modal-scroll">
        <div class="tracklist-modal-header">
          <div class="tracklist-modal-header-content">
            <div class="tracklist-modal-cover">
              <div id="tracklistModalCoverStage" class="tracklist-cover-stage">
                <button type="button" id="tracklistModalCoverPrev" class="tracklist-cover-nav tracklist-cover-prev" aria-label="Previous album image" hidden>&lsaquo;</button>
                <img id="tracklistModalCover" src="" alt="Track list cover" class="tracklist-cover-image" width="120" height="120">
                <button type="button" id="tracklistModalCoverNext" class="tracklist-cover-nav tracklist-cover-next" aria-label="Next album image" hidden>&rsaquo;</button>
                <div id="tracklistModalNoCover" class="tracklist-no-cover">Loading Cover...</div>
              </div>
              <div id="tracklistModalCoverCounter" class="tracklist-cover-counter" hidden aria-live="polite"></div>
              <div id="tracklistModalAdminActions" class="tracklist-modal-admin-actions" style="display: none;">
                <button id="tracklistEditBtn" class="btn btn-edit" type="button" style="display: none;">
                  <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" role="img" aria-label="Edit">
                    <title>edit</title>
                    <path d="M12 20h9" />
                    <path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z" />
                  </svg>
                  Edit
                </button>
                <button type="button" id="tracklistRefreshBtn" class="btn btn-edit" style="display: none;" title="Refresh tracklist from Discogs">
                  <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" role="img" aria-label="Refresh">
                    <title>refresh</title>
                    <path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8" />
                    <path d="M21 3v5h-5" />
                    <path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16" />
                    <path d="M8 16H3v5" />
                  </svg>
                  Refresh
                </button>
              </div>
            </div>
            <div class="tracklist-modal-info-container">
              <div id="tracklistModalInfo"></div>
            </div>
          </div>
        </div>
        <div class="tracklist-modal-body">
          <div id="tracklistModalTracks"></div>
          <div class="tracklist-modal-actions">
            <div class="tracklist-modal-actions-left">
            <a id="tracklistModalShopLink" href="" target="_blank" rel="noopener noreferrer" class="btn btn-primary" style="display:none;">
              <svg xmlns="http://www.w3.org/2000/svg"
                width="16"
                height="16"
                viewBox="0 0 24 24"
                role="img"
                aria-label="Shopping cart">
                <title>Shopping cart</title>
                <g fill="none" stroke="#fff" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                  <path d="M3 3h2l2.6 11.59A2 2 0 0 0 9.52 17h7.96a2 2 0 0 0 1.94-1.41L21 7H6"/>
                  <path d="M16 21a1.25 1.25 0 1 0 0-2.5 1.25 1.25 0 0 0 0 2.5z"/>
                  <path d="M8 21a1.25 1.25 0 1 0 0-2.5 1.25 1.25 0 0 0 0 2.5z"/>
                </g>
              </svg>
              <span id="tracklistModalShopText">Shop on Discogs</span>
            </a>
            <a id="tracklistModalEbayLink" href="" target="_blank" rel="noopener noreferrer" class="btn btn-primary">
              <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" role="img" aria-label="Search eBay">
                <title>Search eBay</title>
                <g fill="none" stroke="#fff" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                  <circle cx="11" cy="11" r="7"></circle>
                  <path d="M20 20l-3.5-3.5"></path>
                </g>
              </svg>
              <span>Search on eBay</span>
            </a>
            </div>
            <a id="tracklistModalDiscogsLink" href="" target="_blank" rel="noopener noreferrer" class="btn btn-primary">
              View Album on Discogs 
              <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true" style="margin-left:.35rem;">
                <path d="M14 3h7v7h-2V6.41l-9.29 9.3-1.42-1.42 9.3-9.29H14V3z"/>
                <path d="M5 5h5V3H3v7h2V5z"/>
                <path d="M5 19h14V10h2v11H3V10h2v9z"/>
              </svg>
            </a>
          </div>
        </div>
        </div>
      </div>
    </div>

    <!-- Settings panel (authenticated users) -->
    <div id="settingsModal" class="modal" aria-hidden="true">
      <div class="modal-content">
        <div class="modal-panel-title">
          <h2>Settings</h2>
          <?php echo renderPanelCloseButton('Close'); ?>
        </div>
        <nav class="settings-panel-menu" aria-label="Settings">
          <button id="loginBtn" class="dropdown-item login-item" type="button" onclick="app.showLoginModal()" style="display: none;">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
              <path fill-rule="evenodd" d="M6 12.5a.5.5 0 0 0 .5.5h8a.5.5 0 0 0 .5-.5v-9a.5.5 0 0 0-.5-.5h-8a.5.5 0 0 0-.5.5v2a.5.5 0 0 1-1 0v-2A1.5 1.5 0 0 1 6.5 2h8A1.5 1.5 0 0 1 16 3.5v9a1.5 1.5 0 0 1-1.5 1.5h-8A1.5 1.5 0 0 1 5 12.5v-2a.5.5 0 0 1 1 0v2z"/>
              <path fill-rule="evenodd" d="M.146 8.354a.5.5 0 0 1 0-.708l3-3a.5.5 0 1 1 .708.708L1.707 7.5H10.5a.5.5 0 0 1 0 1H1.707l2.147 2.146a.5.5 0 0 1-.708.708l-3-3z"/>
            </svg>
            Log In
          </button>
          <button id="logoutBtn" class="dropdown-item logout-item" type="button" onclick="app.handleLogout()" style="display: none;">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
              <path fill-rule="evenodd" d="M10 12.5a.5.5 0 0 1-.5.5h-8a.5.5 0 0 1-.5-.5v-9a.5.5 0 0 1 .5-.5h8a.5.5 0 0 1 .5.5v2a.5.5 0 0 0 1 0v-2A1.5 1.5 0 0 0 9.5 2h-8A1.5 1.5 0 0 0 0 3.5v9A1.5 1.5 0 0 0 1.5 14h8a1.5 1.5 0 0 0 1.5-1.5v-2a.5.5 0 0 0-1 0v2z"/>
              <path fill-rule="evenodd" d="M15.854 8.354a.5.5 0 0 0 0-.708l-3-3a.5.5 0 0 0-.708.708L14.293 7.5H5.5a.5.5 0 0 0 0 1h8.793l-2.147 2.146a.5.5 0 0 0 .708.708l3-3z"/>
            </svg>
            Log Out
          </button>
          <button id="copyCollectionViewLinkBtn" class="dropdown-item copy-view-link-item" type="button">
            <svg class="icon-link-view" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
              <path fill-rule="evenodd" d="M12.586 4.586a2 2 0 112.828 2.828l-3 3a2 2 0 01-2.828 0 1 1 0 00-1.414 1.414 4 4 0 005.656 0l3-3a4 4 0 00-5.656-5.656l-1.5 1.5a1 1 0 101.414 1.414l1.5-1.5zm-5 5a2 2 0 012.828 0 1 1 0 101.414-1.414 4 4 0 00-5.656 0l-3 3a4 4 0 105.656 5.656l1.5-1.5a1 1 0 10-1.414-1.414l-1.5 1.5a2 2 0 11-2.828-2.828l3-3z" clip-rule="evenodd"/>
            </svg>
            Copy link to this view
          </button>
          <button id="addAlbumBtn" class="dropdown-item add-album-item" type="button" style="display: none;">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 512 512" aria-hidden="true">
              <circle cx="256" cy="256" r="235" fill="none" stroke="currentColor" stroke-width="40"/>
              <path fill="currentColor" d="M137 236h238v40H137zm99-99h40v238h-40z"/>
            </svg>
            Add Album
          </button>
          <button id="resetPasswordBtn" class="dropdown-item reset-password-item" type="button" onclick="app.showResetPasswordModal()">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="92 31 615 737" aria-hidden="true">
              <defs>
                <mask id="resetPasswordCut">
                  <rect x="0" y="0" width="800" height="800" fill="white"/>
                  <path d="M329.6 650.7 A108 108 0 1 0 305.5 514" fill="none" stroke="black" stroke-width="62" stroke-linecap="butt"/>
                  <path fill="black" d="M250 505 L360 450 L355 565 Z"/>
                </mask>
              </defs>
              <g fill="currentColor" mask="url(#resetPasswordCut)">
                <path d="M154 291 L154 277 A246 246 0 0 1 646 277 L646 291 L555 291 L555 277 A155 155 0 0 0 245 277 L245 291 Z"/>
                <rect x="92" y="354" width="615" height="414" rx="60"/>
              </g>
            </svg>
            Reset Password
          </button>
          <button id="enablePasskeyBtn" class="dropdown-item passkey-item" type="button" onclick="app.registerPasskey()" style="display: none;">
            <svg class="face-id-icon" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 80 80" aria-hidden="true">
              <use href="#faceIdIcon"/>
            </svg>
            Enable passkey
          </button>
          <button id="removePasskeysBtn" class="dropdown-item passkey-item" type="button" onclick="app.removePasskeys()" style="display: none;">
            <span class="face-id-remove" aria-hidden="true">
              <svg class="face-id-icon" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 80 80">
                <use href="#faceIdIcon"/>
              </svg>
              <svg class="face-id-x" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 80 80">
                <g fill="none" stroke-linecap="round">
                  <g class="face-id-x-cut" stroke-width="16">
                    <line x1="22" y1="22" x2="58" y2="58"/>
                    <line x1="58" y1="22" x2="22" y2="58"/>
                  </g>
                  <g stroke="currentColor" stroke-width="8">
                    <line x1="22" y1="22" x2="58" y2="58"/>
                    <line x1="58" y1="22" x2="22" y2="58"/>
                  </g>
                </g>
              </svg>
            </span>
            Remove passkeys
          </button>
          <?php if (isset($_ENV['DEMO_MODE']) && $_ENV['DEMO_MODE'] === 'true'): ?>
          <button id="resetDemoBtn" class="dropdown-item demo-reset-item" type="button" onclick="app.handleDemoReset()">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
              <path fill-rule="evenodd" d="M8 3a5 5 0 1 0 4.546 2.914.5.5 0 0 1 .908-.417A6 6 0 1 1 8 2v1z"/>
              <path d="M8 4.466V.534a.25.25 0 0 1 .41-.192l2.36 1.966c.12.1.12.284 0 .384L8.41 4.658A.25.25 0 0 1 8 4.466z"/>
            </svg>
            Reset Demo
          </button>
          <?php endif; ?>
          <button id="clearCacheBtn" class="dropdown-item" type="button">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
              <path d="M5.5 5.5A.5.5 0 0 1 6 6v6a.5.5 0 0 1-1 0V6a.5.5 0 0 1 .5-.5zm2.5 0a.5.5 0 0 1 .5.5v6a.5.5 0 0 1-1 0V6a.5.5 0 0 1 .5-.5zm3 .5a.5.5 0 0 0-1 0v6a.5.5 0 0 0 1 0V6z"/>
              <path fill-rule="evenodd" d="M14.5 3a1 1 0 0 1-1 1H13v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V4h-.5a1 1 0 0 1-1-1V2a1 1 0 0 1 1-1H6a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1h3.5a1 1 0 0 1 1 1v1zM4.118 4 4 4.059V13a1 1 0 0 0 1 1h6a1 1 0 0 0 1-1V4.059L11.882 4H4.118zM2.5 3V2h11v1h-11z"/>
            </svg>
            Clear Caches
          </button>
          <button id="setupConfigBtn" class="dropdown-item setup-config-item" type="button" onclick="app.showSetupModal()" style="display: none;">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
              <path d="M8 4.754a3.246 3.246 0 1 0 0 6.492 3.246 3.246 0 0 0 0-6.492zM5.754 8a2.246 2.246 0 1 1 4.492 0 2.246 2.246 0 0 1-4.492 0z"/>
              <path d="M9.796 1.343c-.527-1.79-3.065-1.79-3.592 0l-.094.319a.873.873 0 0 1-1.255.52l-.292-.16c-1.64-.892-3.433.902-2.54 2.541l.159.292a.873.873 0 0 1-.52 1.255l-.319.094c-1.79.527-1.79 3.065 0 3.592l.319.094a.873.873 0 0 1 .52 1.255l-.16.292c-.892 1.64.901 3.434 2.541 2.54l.292-.159a.873.873 0 0 1 1.255.52l.094.319c.527 1.79 3.065 1.79 3.592 0l.094-.319a.873.873 0 0 1 1.255-.52l.292.16c1.64.893 3.434-.902 2.54-2.541l-.159-.292a.873.873 0 0 1 .52-1.255l.319-.094c1.79-.527 1.79-3.065 0-3.592l-.319-.094a.873.873 0 0 1-.52-1.255l.16-.292c.893-1.64-.902-3.433-2.541-2.54l-.292.159a.873.873 0 0 1-1.255-.52l-.094-.319zm-2.633.283c.246-.835 1.428-.835 1.674 0l.094.319a1.873 1.873 0 0 0 2.693 1.115l.291-.16c.764-.415 1.6.42 1.184 1.185l-.159.292a1.873 1.873 0 0 0 1.116 2.692l.318.094c.835.246.835 1.428 0 1.674l-.319.094a1.873 1.873 0 0 0-1.115 2.693l.16.291c.415.764-.42 1.6-1.185 1.184l-.291-.159a1.873 1.873 0 0 0-2.693 1.116l-.094.318c-.246.835-1.428.835-1.674 0l-.094-.319a1.873 1.873 0 0 0-2.692-1.115l-.292.16c-.764.415-1.6-.42-1.184-1.185l.159-.291A1.873 1.873 0 0 0 1.945 8.93l-.319-.094c-.835-.246-.835-1.428 0-1.674l.319-.094A1.873 1.873 0 0 0 3.06 4.377l-.16-.292c-.415-.764.42-1.6 1.185-1.184l.292.159a1.873 1.873 0 0 0 2.692-1.115l.094-.319z"/>
            </svg>
            Setup &amp; Configuration
          </button>
        </nav>
      </div>
    </div>

    <!-- Login Modal -->
    <div id="loginModal" class="modal">
      <div class="modal-content">
        <div class="modal-panel-title">
          <h2>Authentication Required</h2>
          <?php echo renderPanelCloseButton('Close'); ?>
        </div>
        <p id="loginModalDescription">Please enter the password to add or edit albums.</p>

        <div id="passkeyLoginSection" class="passkey-login-section" style="display: none;">
          <button type="button" id="passkeyLoginBtn" class="btn-passkey" onclick="app.loginWithPasskey()">
            Sign in with passkey
          </button>
          <button type="button" id="loginUsePasswordLink" class="login-use-password-link" hidden>
            Use password instead
          </button>
        </div>

        <form id="loginForm">
          <div id="loginPasswordFields" class="form-group login-password-fields">
            <label for="password">Password:</label>
            <div class="password-input-wrapper">
              <input type="password" id="password" name="password" autocomplete="current-password" required>
              <button type="button" id="togglePassword" class="toggle-password-btn" title="Show/hide password">
                <?php echo $eye_icon; ?>
                <?php echo $eye_slash_icon; ?>
              </button>
            </div>
          </div>

          <div id="loginMessage" class="modal-message" style="display: none;"></div>

          <div class="form-buttons">
            <button type="submit" class="btn-save">Login</button>
            <button type="button" class="btn-cancel">Cancel</button>
          </div>
        </form>
      </div>
    </div>

    <!-- View Record Modal -->
    <div id="viewRecordModal" class="modal">
      <div class="modal-content view-record-modal-content">
        <div class="modal-panel-title">
          <h2>Album Record Data</h2>
          <?php echo renderPanelCloseButton('Close'); ?>
        </div>
        <div class="view-record-body">
          <div class="record-controls">
            <button type="button" id="editRecordBtn" class="btn-edit-record">Edit JSON</button>
          </div>
          <div id="editWarning" class="edit-warning" style="display: none;">
            <p>You are editing raw JSON data. Make sure to maintain valid JSON format and required fields (artist_name, album_name). Invalid JSON will not save.</p>
            <h3>Note:</h3>
            <div>If artist is not sorting the way you'd expect, such as by last name, change the "artist_type" to "Person" rather than "Group".</div>
          </div>
          <div id="editError" class="edit-error" style="display: none;"></div>
          <pre id="recordData" class="record-data" contenteditable="false"></pre>
        </div>
        <div class="form-buttons">
          <button type="button" id="cancelEditBtn" class="btn-cancel" style="display: none;">Cancel Edit</button>
          <button type="button" id="viewRecordCloseBtn" class="btn-cancel">Close</button>
          <button type="button" id="saveRecordBtn" class="btn-save" style="display: none;">Save Changes</button>
        </div>
      </div>
    </div>

    <!-- Statistics Modal -->
    <div id="statsModal" class="modal">
      <div class="modal-content stats-modal-content">
        <div class="modal-panel-title">
          <h2>Collection Statistics</h2>
          <?php echo renderPanelCloseButton('Close'); ?>
        </div>
        
        <div class="stats-grid">
          <div class="style-stats-container">
            <h3>Top Music Styles</h3>
            <div id="styleStatsList" class="style-stats-list">
              <!-- Style statistics will be populated here -->
            </div>
          </div>
          
          <div class="year-stats-container">
            <h3>Top Years</h3>
            <div id="yearStatsList" class="year-stats-list">
              <!-- Year statistics will be populated here -->
            </div>
          </div>
          
          <div class="format-stats-container">
            <h3>Top Formats</h3>
            <div id="formatStatsList" class="format-stats-list">
              <!-- Format statistics will be populated here -->
            </div>
          </div>
          
          <div class="label-stats-container">
            <h3>Top Labels</h3>
            <div id="labelStatsList" class="label-stats-list">
              <!-- Label statistics will be populated here -->
            </div>
          </div>
        </div>
        <div class="form-buttons">
          <button type="button" class="btn-cancel">Close</button>
        </div>
      </div>
    </div>

    <?php echo renderResetPasswordModal(); ?>
    <?php echo renderSetupModal($themeColors, $displayMode); ?>

  <script>
    window.__PAGE_BOOT__ = <?= json_encode([
      'csrf_token' => AuthHelper::getCsrfToken(),
      'webauthn' => WebAuthnHelper::getStatus(),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  </script>
  <?php if ($loadUnminifiedAppJs): ?>
  <script src="assets/js/theme-palette.js?v=<?= (int) $themePaletteJsVer ?>" defer></script>
  <script src="assets/js/app.js?v=<?= (int) $appJsVer ?>" defer></script>
  <?php else: ?>
  <script src="assets/js/app.min.js?v=<?= (int) $appMinJsVer ?>" defer></script>
  <?php endif; ?>
  
  <?php 
  // Load demo.js only on demo sites
  $isDemoSite = strpos($_SERVER['HTTP_HOST'], 'railway.app') !== false || 
                strpos($_SERVER['HTTP_HOST'], 'herokuapp.com') !== false ||
                strpos($_SERVER['HTTP_HOST'], 'netlify.app') !== false ||
                strpos($_SERVER['HTTP_HOST'], 'vercel.app') !== false;
  
  if ($isDemoSite): ?>
  <script src="assets/js/demo.min.js"></script>
  <?php endif; ?>
  
  <?php if (!empty($errorMessage) && $_GET['error'] === 'setup_requires_auth'): ?>
  <script>
    // Auto-open login modal when authentication is required for setup
    document.addEventListener('DOMContentLoaded', function() {
      // Wait a moment for the app to initialize, then open the login modal
      setTimeout(function() {
        const loginModal = document.getElementById('loginModal');
        if (loginModal) {
          loginModal.style.display = 'block';
          document.body.classList.add('modal-open');
        }
      }, 500);
    });
  </script>
  <?php endif; ?>
  
  <footer class="site-footer">
    <div class="footer-content">
      <p>&copy; <?php echo date('Y'); ?> Design & Development by <a href="mailto:bkummerow@gmail.com">Bill Kummerow</a>.</p>
    </div>
  </footer>
  
  <!-- Back to Top Button -->
  <button id="backToTopBtn" class="back-to-top-btn" title="Back to Top" aria-label="Back to Top">
    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16">
      <path fill-rule="evenodd" d="M8 12a.5.5 0 0 0 .5-.5V5.707l2.146 2.147a.5.5 0 0 0 .708-.708l-3-3a.5.5 0 0 0-.708 0l-3 3a.5.5 0 0 0 .708.708L7.5 5.707V11.5a.5.5 0 0 0 .5.5z"/>
    </svg>
  </button>
</body>
</html>