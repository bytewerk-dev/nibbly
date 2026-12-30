<?php
define('NIBBLY_DASHBOARD', true);
define('NIBBLY_DASHBOARD_DIR', __DIR__);
/**
 * Admin Dashboard - Content Editor
 */

require_once 'config.php';
require_once __DIR__ . '/../includes/session-helper.php';
nibblySessionStart();
require_once __DIR__ . '/../includes/version.php';
require_once __DIR__ . '/lang/i18n.php';
require_once __DIR__ . '/users.php';
require_once __DIR__ . '/../includes/asset-helpers.php';
require_once __DIR__ . '/../includes/content-loader.php';
require_once __DIR__ . '/../includes/theme-defaults.php';
require_once __DIR__ . '/../includes/ai/ai-helper.php';
ensureUsersFile();

// Validate account changes and session timeout on every request.
if (!nibblySessionValidate()) {
    header('Location: index.php?timeout=' . time());
    exit;
}

// Logout
if (isset($_GET['logout'])) {
    $logoutToken = $_GET['csrf_token'] ?? $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if (!is_string($logoutToken) || !is_string($sessionToken) || $sessionToken === '' || !hash_equals($sessionToken, $logoutToken)) {
        header('Location: dashboard.php');
        exit;
    }
    session_destroy();
    header('Location: index.php');
    exit;
}

$csrfToken = $_SESSION['csrf_token'];
$userRole = $_SESSION['admin_role'] ?? 'editor';
$isAdminUser = ($userRole === 'admin');

// Load settings for theme
$_defaultFavicon = defined('NIBBLY_DEFAULT_FAVICON') ? NIBBLY_DEFAULT_FAVICON : '/assets/images/favicon.svg';
$siteSettings = ['favicon' => $_defaultFavicon, 'favicon_png' => '', 'branding' => ['logo' => '', 'logoDark' => '', 'adminLogo' => '', 'name' => '', 'showBranding' => true, 'logoDisplay' => 'both', 'logoSize' => 'medium'], 'theme' => nibblyThemeDefaults(), 'modules' => ['ai' => true, 'news' => true, 'events' => true, 'people' => true, 'messages' => true, 'comments' => true, 'menus' => true, 'iconManager' => true, 'handbook' => true, 'newsletter' => false], 'dashboard' => ['itemsPerPage' => 50, 'iconManagerItemsPerPage' => 50, 'mediaItemsPerPage' => 25]];
if (defined('SETTINGS_PATH') && file_exists(SETTINGS_PATH)) {
    $loadedSettings = json_decode(file_get_contents(SETTINGS_PATH), true);
    if (is_array($loadedSettings)) {
        foreach ($siteSettings as $key => $defaults) {
            if (isset($loadedSettings[$key]) && is_array($loadedSettings[$key])) {
                $siteSettings[$key] = array_replace($defaults, $loadedSettings[$key]);
            }
        }
        // A theme saved without a preset keeps Soft (see includes/theme-defaults.php)
        $siteSettings['theme'] = nibblyThemeSettings($loadedSettings['theme'] ?? []);
        // Preserve top-level keys (favicon, favicon_png)
        if (!empty($loadedSettings['favicon'])) $siteSettings['favicon'] = $loadedSettings['favicon'];
        if (!empty($loadedSettings['favicon_png'])) $siteSettings['favicon_png'] = $loadedSettings['favicon_png'];
    }
}
$adminTheme = $siteSettings['theme']['adminTheme'] ?? 'light';
$dashboardModules = array_replace(['news' => true, 'events' => true, 'people' => true, 'messages' => true, 'comments' => true, 'menus' => true, 'iconManager' => true, 'ai' => true, 'handbook' => true, 'newsletter' => false], is_array($siteSettings['modules'] ?? null) ? $siteSettings['modules'] : []);
$aiFeaturesEnabled = !empty($dashboardModules['ai']);
$aiDashboardVisible = $aiFeaturesEnabled;
$_aiDashboardPublicSettings = $aiFeaturesEnabled && function_exists('nibblyAiLoadSettings') ? nibblyAiLoadSettings(true) : [];
$_aiDashboardCopilotAvailable = $aiFeaturesEnabled
    && !empty($_aiDashboardPublicSettings['enabled'])
    && !empty($_aiDashboardPublicSettings['providerConfigured'])
    && !empty($_aiDashboardPublicSettings['features']['backendAssistant'])
    && (!isset($_aiDashboardPublicSettings['assistantSurfaces']['dashboard']) || !empty($_aiDashboardPublicSettings['assistantSurfaces']['dashboard']));
$validDashboardTabs = ['home', 'content', 'settings'];
if (!empty($dashboardModules['news'])) $validDashboardTabs[] = 'news';
if (!empty($dashboardModules['events'])) $validDashboardTabs[] = 'events';
if (!empty($dashboardModules['people'])) $validDashboardTabs[] = 'people';
if (!empty($dashboardModules['messages'])) $validDashboardTabs[] = 'mails';
if (!empty($dashboardModules['comments'])) $validDashboardTabs[] = 'comments';
if (!empty($dashboardModules['newsletter'])) $validDashboardTabs[] = 'newsletter';
if ($isAdminUser && !empty($dashboardModules['menus'])) $validDashboardTabs[] = 'menus';
if ($isAdminUser) $validDashboardTabs[] = 'media';
if ($isAdminUser && !empty($dashboardModules['iconManager'])) $validDashboardTabs[] = 'icons';
if ($isAdminUser) $validDashboardTabs[] = 'backup';
if ($isAdminUser) $validDashboardTabs[] = 'system';

// Dashboard controls always use core artwork, including when a site customizes its icon set.
function nbDashboardIconPaths(): array {
    static $paths = null;
    if ($paths !== null) return $paths;

    $paths = [
        'hamburger' => '<path d="M3 6h18"/><path d="M3 12h18"/><path d="M3 18h18"/>',
        'chevron-up' => '<path d="M18 15l-6-6-6 6"/>',
        'chevron-down' => '<path d="M6 9l6 6 6-6"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
        'trash' => '<g fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M8.451,5.968V3.484 c0-1.371,1.113-2.484,2.484-2.484h2.129c1.371,0,2.484,1.113,2.484,2.484v2.484 M2.065,5.968h19.871 M4.194,5.968l1.732,14.733 c0.156,1.334,1.277,2.299,2.626,2.299h6.898c1.348,0,2.47-0.965,2.626-2.299l1.732-14.733 M8.341,9.804l0.753,9.616 M12,9.804 v9.616 M15.66,9.804l-0.753,9.616"/></g>',
        'undo' => '<g data-nb-motion="left"><path d="M3 7v6h6"/><path d="M21 17a9 9 0 00-9-9 9 9 0 00-6.69 3L3 13"/></g>',
        'redo' => '<g data-nb-motion="right"><path d="M21 7v6h-6"/><path d="M3 17a9 9 0 019-9 9 9 0 016.69 3L21 13"/></g>',
        'backup' => '<ellipse cx="9.08" cy="4.67" rx="6.78" ry="2.67"/><path d="M2.3 4.67v10.46c0 1.48 3.03 2.67 6.78 2.67c.37 0 .73-.01 1.09-.03M11.89 12.14c-.85.15-1.8.24-2.81.24C5.34 12.38 2.3 11.18 2.3 9.71M15.86 10.14V4.67M21.21 18.6c.31-.71.49-1.48.49-2.3c0-3.15-2.56-5.7-5.71-5.7s-5.71 2.55-5.71 5.7s2.56 5.7 5.71 5.7c.78 0 1.52-.16 2.19-.44M15.99 14.78v3.45M14.22 16.14l1.77-1.77 1.77 1.77"/>',
        'alert' => '<path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
        'menu-dropdown' => '<rect x="3" y="3" width="18" height="7" rx="2"/><path d="M15 6l2 2 2-2M6 14h12M6 19h8"/>',
        'brand' => '<path d="M12 21a9 9 0 1 1 9-9c0 1.66-1.34 2.5-3 2.5h-1.8a2 2 0 0 0-1.4 3.4A1.8 1.8 0 0 1 12 21z"/><circle cx="7.5" cy="10.5" r="1"/><circle cx="12" cy="7.5" r="1"/><circle cx="16.5" cy="10.5" r="1"/>',
        'sliders' => '<path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6"/>',
        'modules' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
        'language' => '<circle cx="13" cy="10" r="6"/><path d="M6.64 3.64a9 9 0 0 0 12.72 12.72"/><path d="M13 19v2M9.5 21h7"/>',
        'lock' => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'shield' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        'form' => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 8h6M9 12h6M9 16h4"/>',
        'login' => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M15 12H3"/>',
        'ai' => '<path d="M12 2l1.6 5.2L19 9l-5.4 1.8L12 16l-1.6-5.2L5 9l5.4-1.8L12 2z"/><path d="M19 14l.8 2.7L22 17.5l-2.2.8L19 21l-.8-2.7-2.2-.8 2.2-.8L19 14z"/><path d="M5 13l.7 2.1L8 16l-2.3.9L5 19l-.7-2.1L2 16l2.3-.9L5 13z"/>',
        'check' => '<path data-nb-motion="check" d="m4 12 5 5L20 6"/>',
        'folder' => '<path d="M22 19a2 2 0 01-2 2H4a2 2 0 01-2-2V5a2 2 0 012-2h5l2 3h9a2 2 0 012 2z"/>',
        'eye-off' => '<path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19m-6.72-1.07a3 3 0 11-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/>',
        'restore' => '<path d="M3 12a9 9 0 1 0 2.64-6.36"/><path d="M3 4v5h5"/><path d="M12 8v4l3 2"/>',
    ];
    $core = getDefaultIconSet();
    $bundled = [
        'home' => 'home', 'edit' => 'edit-3', 'eye' => 'external-link',
        'settings' => 'settings', 'calendar' => 'calendar', 'mail' => 'mail',
        'handbook' => 'book-open', 'image' => 'image', 'comment' => 'message-square',
        'bookmark' => 'bookmark', 'logout' => 'log-out', 'user' => 'user',
        'users' => 'users', 'clock' => 'clock', 'archive' => 'archive',
        'file' => 'file-text', 'news' => 'file-text', 'newsletter' => 'send', 'collapse' => 'sidebar',
        'icons' => 'grid', 'back' => 'arrow-left',
        'download' => 'download', 'upload' => 'upload', 'refresh' => 'refresh',
    ];
    foreach ($bundled as $name => $slug) {
        $definition = $core['useanimations-' . $slug] ?? null;
        $paths[$name] = $definition
            ? '<g transform="scale(.75)" stroke-width="2">' . $definition['svg'] . '</g>'
            : getEmergencyDefaultIconSet()['default']['svg'];
    }
    $paths['duplicate'] = $core['lucide-animated-copy']['svg'] ?? '<rect x="8" y="8" width="13" height="13" rx="2"/><path d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3"/>';
    $paths['check'] = $core['line-md-confirm-circle']['svg'] ?? $paths['check'];
    return $paths;
}

function nbIcon(string $name, int $size = 16, string $strokeWidth = '1.5', array $playback = []): string {
    $p = nbDashboardIconPaths()[$name] ?? '';
    $playbackAttrs = nibblyIconPlaybackAttrs($playback);
    return "<svg aria-hidden=\"true\" focusable=\"false\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"{$strokeWidth}\" stroke-linecap=\"round\" stroke-linejoin=\"round\" width=\"{$size}\" height=\"{$size}\"{$playbackAttrs}>{$p}</svg>";
}
?>
<!DOCTYPE html>
<?php
$_themePreset = nibblyThemePreset($siteSettings['theme']['preset'] ?? '');
$_themeDensity = in_array($siteSettings['theme']['density'] ?? '', ['auto', 'compact', 'comfortable'], true) ? $siteSettings['theme']['density'] : 'auto';
$_themeFontRaw = $siteSettings['theme']['font'] ?? '';
if ($_themeFontRaw === 'geist') $_themeFontRaw = 'plex'; // Geist Sans was retired in 2.4.2; Plex is its closest successor
$_themeFont = in_array($_themeFontRaw, ['system', 'inter', 'plex', 'atkinson', 'public', 'geist-mono'], true) ? $_themeFontRaw : 'system';
$_themeFontSize = in_array($siteSettings['theme']['fontSize'] ?? '', ['small', 'default', 'large'], true) ? $siteSettings['theme']['fontSize'] : 'default';
?>
<html lang="<?php echo htmlspecialchars(_nbAdminLang()); ?>" data-site-theme="<?php echo htmlspecialchars($adminTheme === 'system' ? 'light' : $adminTheme); ?>" data-theme-preset="<?php echo $_themePreset; ?>" data-density="<?php echo $_themeDensity; ?>" data-font="<?php echo $_themeFont; ?>" data-font-size="<?php echo $_themeFontSize; ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Dashboard - <?php echo defined('SITE_NAME') ? SITE_NAME : 'Admin'; ?></title>
    <?php
    $_dashFavicon = !empty($siteSettings['favicon']) ? $siteSettings['favicon'] : $_defaultFavicon;
    $_dashFaviconType = pathinfo($_dashFavicon, PATHINFO_EXTENSION) === 'svg' ? 'image/svg+xml' : 'image/png';
    ?>
    <link rel="icon" href="<?php echo htmlspecialchars(nibblyAssetUrl($_dashFavicon)); ?>" type="<?php echo $_dashFaviconType; ?>">
    <meta name="csrf-token" content="<?php echo htmlspecialchars($csrfToken); ?>">
    <link rel="stylesheet" href="fonts.css?v=<?php echo @filemtime(__DIR__ . '/fonts.css') ?: time(); ?>">
    <link rel="stylesheet" href="style.css?v=<?php echo @filemtime(__DIR__ . '/style.css') ?: time(); ?>">
    <link rel="stylesheet" href="../css/rich-editor.css?v=<?php echo @filemtime(__DIR__ . '/../css/rich-editor.css') ?: time(); ?>">
    <link rel="stylesheet" href="../css/element-transfer.css?v=<?php echo @filemtime(__DIR__ . '/../css/element-transfer.css') ?: time(); ?>">
    <link rel="stylesheet" href="../css/image-manager.css?v=<?php echo @filemtime(__DIR__ . '/../css/image-manager.css') ?: time(); ?>">
    <link rel="stylesheet" href="../css/nb-select.css?v=<?php echo @filemtime(__DIR__ . '/../css/nb-select.css') ?: time(); ?>">
    <?php if ($_aiDashboardCopilotAvailable && is_file(__DIR__ . '/../css/ai-copilot.css')): ?>
    <link rel="stylesheet" href="../css/ai-copilot.css?v=<?php echo @filemtime(__DIR__ . '/../css/ai-copilot.css') ?: time(); ?>">
    <?php endif; ?>
    <?php if ($adminTheme === 'system'): ?>
    <script>
    (function() {
        if (window.matchMedia('(prefers-color-scheme: dark)').matches) {
            document.documentElement.setAttribute('data-site-theme', 'dark');
        }
    })();
    </script>
    <?php endif; ?>
    <script>
    /* Sidebar collapse state before first paint, so nothing jumps (a settings link opens collapsed) */
    (function() {
        var settings = /^#settings(\/|$)/.test(window.location.hash);
        if (settings) document.documentElement.setAttribute('data-settings-open', '');
        try {
            if (settings || window.localStorage.getItem('nibblySidebarCollapsed') === '1') {
                document.documentElement.setAttribute('data-sidebar', 'collapsed');
            }
        } catch (e) {}
    })();
    </script>
    <?php
    // The saved base colour and the optional overrides reach the stylesheet as
    // custom properties (includes/theme-defaults.php → nibblyThemeServerStyle()).
    echo nibblyThemeServerStyle($siteSettings['theme']);
    ?>
</head>
<body>
    <a class="skip-link" href="#adminMain"><?php echo t('nav.skip_content'); ?></a>
    <header class="admin-topbar">
        <button type="button" class="sidebar-toggle" id="sidebarToggle" aria-controls="adminSidebar" aria-expanded="false" aria-label="Toggle sidebar">
            <?php echo nbIcon('hamburger', 24, '2'); ?>
        </button>
        <div class="topbar-brand">
            <?php if ($siteSettings['branding']['showBranding']):
                $_topbarFavicon = $siteSettings['branding']['adminLogo'] ?? '';
                if (!$_topbarFavicon) $_topbarFavicon = $siteSettings['favicon'] ?? $_defaultFavicon;
                $_brandName = $siteSettings['branding']['name'] ?? '';
                echo nibblyIconOrImg($_topbarFavicon, $_brandName, ['width' => 24, 'height' => 24, 'class' => 'topbar-logo']);
            endif; ?>
            <?php $_siteLabel = trim((string)($siteSettings['branding']['name'] ?? '')) ?: (defined('SITE_NAME') ? (string)SITE_NAME : ''); ?>
            <span class="topbar-dashboard"><?php echo htmlspecialchars($_siteLabel !== '' ? $_siteLabel : t('dashboard')); ?></span>
        </div>
        <?php if (!empty($dashboardModules['handbook'])): ?>
        <a href="handbook" class="topbar-handbook" target="_blank" rel="noopener" title="<?php echo htmlspecialchars(t('handbook.link_title')); ?>">
            <?php echo nbIcon('handbook', 14, '1.75'); ?>
            <span><?php echo htmlspecialchars(t('handbook.link')); ?></span>
        </a>
        <?php endif; ?>
        <h1 class="topbar-title" id="topbarTitle"><?php echo t('pages.title'); ?></h1>
        <!-- Language and page of the page editor: kept as state only; the editor's language switch replaces them -->
        <div class="topbar-selectors" id="topbarSelectors" hidden>
            <select id="langSelect" class="topbar-select">
                <?php
                $siteLanguages = isset($SITE_LANGUAGES) ? $SITE_LANGUAGES : ['de' => 'Deutsch', 'en' => 'English'];
                foreach ($siteLanguages as $code => $name): ?>
                <option value="<?php echo htmlspecialchars($code); ?>"><?php echo htmlspecialchars($name); ?></option>
                <?php endforeach; ?>
            </select>
            <select id="pageSelect" class="topbar-select">
                <!-- Populated via JS -->
            </select>
            <button class="btn btn-primary btn-sm" onclick="loadContent()"><?php echo t('btn.load'); ?></button>
        </div>
        <span data-nb-notifications></span>
        <div class="topbar-actions">
            <a id="topbarContentView" class="topbar-viewsite topbar-viewcontent" rel="noopener" hidden>
                <?php echo nbIcon('eye'); ?>
                <span></span>
            </a>
            <a href=".." class="topbar-viewsite" id="topbarWebsiteView">
                <?php echo nbIcon('eye'); ?>
                <span><?php echo t('nav.view_site'); ?></span>
            </a>
        </div>
    </header>

    <div class="admin-body">
    <aside class="admin-sidebar" id="adminSidebar" aria-label="Admin navigation">
        <div class="sidebar-top">
            <nav class="sidebar-nav">
                <button class="sidebar-nav-item active" onclick="switchTab('home')" data-tab="home">
                    <?php echo nbIcon('home'); ?>
                    <span><?php echo t('dashboard_home.title'); ?></span>
                </button>
                <button class="sidebar-nav-item" onclick="switchTab('content')" data-tab="content">
                    <?php echo nbIcon('edit'); ?>
                    <span><?php echo t('nav.pages'); ?></span>
                </button>
                <?php if (!empty($dashboardModules['news'])): ?>
                <button class="sidebar-nav-item" onclick="switchTab('news')" data-tab="news">
                    <?php echo nbIcon('news'); ?>
                    <span><?php echo t('nav.news'); ?></span>
                </button>
                <?php endif; ?>
                <?php if (!empty($dashboardModules['events'])): ?>
                <button class="sidebar-nav-item" onclick="switchTab('events')" data-tab="events">
                    <?php echo nbIcon('calendar'); ?>
                    <span><?php echo t('nav.events'); ?></span>
                </button>
                <?php endif; ?>
                <?php if (!empty($dashboardModules['people'])): ?>
                <button class="sidebar-nav-item" onclick="switchTab('people')" data-tab="people" type="button">
                    <?php echo nbIcon('users'); ?><span><?php echo t('people.title'); ?></span>
                </button>
                <?php endif; ?>
                <?php if ($isAdminUser && !empty($dashboardModules['menus'])): ?>
                <button class="sidebar-nav-item" onclick="switchTab('menus')" data-tab="menus" type="button">
                    <?php echo nbIcon('menu-dropdown'); ?>
                    <span><?php echo t('nav.menus_footer'); ?></span>
                </button>
                <?php endif; ?>
                <?php if (!empty($dashboardModules['messages'])): ?>
                <button class="sidebar-nav-item" onclick="switchTab('mails')" data-tab="mails">
                    <?php echo nbIcon('mail'); ?>
                    <span><?php echo t('nav.messages'); ?></span>
                    <span class="mail-badge mail-badge--hidden" id="mailBadge">0</span>
                </button>
                <?php endif; ?>
                <?php if (!empty($dashboardModules['comments'])): ?>
                <button class="sidebar-nav-item" onclick="switchTab('comments')" data-tab="comments">
                    <?php echo nbIcon('comment'); ?>
                    <span><?php echo t('nav.comments'); ?></span>
                    <span class="mail-badge mail-badge--hidden" id="commentsBadge">0</span>
                </button>
                <?php endif; ?>
                <?php if (!empty($dashboardModules['newsletter'])): ?>
                <button class="sidebar-nav-item" onclick="switchTab('newsletter')" data-tab="newsletter" type="button">
                    <?php echo nbIcon('newsletter'); ?>
                    <span><?php echo t('nav.newsletter'); ?></span>
                </button>
                <?php endif; ?>
                <?php if ($isAdminUser): ?>
                <button class="sidebar-nav-item" onclick="switchTab('media')" data-tab="media" type="button">
                    <?php echo nbIcon('image'); ?>
                    <span><?php echo t('nav.media_library'); ?></span>
                </button>
                <?php if (!empty($dashboardModules['iconManager'])): ?>
                <button class="sidebar-nav-item" onclick="switchTab('icons')" data-tab="icons">
                    <?php echo nbIcon('icons'); ?>
                    <span><?php echo t('nav.icon_manager'); ?></span>
                </button>
                <?php endif; ?>
                <?php endif; ?>
            </nav>
        </div>
        <div class="sidebar-bottom">
            <button class="sidebar-nav-item" onclick="toggleSettingsTab()" data-tab="settings">
                <?php echo nbIcon('settings'); ?>
                <span><?php echo t('nav.settings'); ?></span>
            </button>
            <?php if ($isAdminUser): ?>
            <button class="sidebar-nav-item" onclick="switchTab('backup')" data-tab="backup">
                <?php echo nbIcon('backup'); ?>
                <span><?php echo t('settings.backup'); ?></span>
            </button>
                <button class="sidebar-nav-item" data-tab="system" onclick="switchTab('system')"><?php echo nbIcon('alert'); ?><span><?php echo t('system.title'); ?></span><span class="mail-badge mail-badge--hidden system-badge" id="systemBadge"></span></button>
            <?php endif; ?>
            <a href="dashboard.php?logout=1&amp;csrf_token=<?php echo htmlspecialchars(urlencode($csrfToken), ENT_QUOTES, 'UTF-8'); ?>" class="sidebar-nav-item sidebar-nav-link sidebar-logout">
                <?php echo nbIcon('logout'); ?>
                <span><?php echo t('nav.logout'); ?></span>
            </a>
            <button type="button" class="sidebar-nav-item sidebar-collapse" id="sidebarCollapseBtn" aria-pressed="false" title="<?php echo htmlspecialchars(t('nav.collapse_sidebar'), ENT_QUOTES, 'UTF-8'); ?>">
                <?php echo nbIcon('collapse'); ?>
                <span><?php echo t('nav.collapse_sidebar'); ?></span>
            </button>
            <a class="sidebar-version" href="https://nibbly.dev" target="_blank" rel="noopener noreferrer">nibbly <?php echo htmlspecialchars(nibblyVersion(), ENT_QUOTES, 'UTF-8'); ?></a>
        </div>
    </aside>
    <!-- Settings sub-navigation: a second sidebar next to the (then collapsed) main one; on narrow
         screens a slim icon bar that slides out as a side menu, on phones a side menu opened from
         the section row above the settings (scripts/settings.php) -->
    <div class="settings-subnav-backdrop" id="settingsSubnavBackdrop" hidden></div>
    <nav class="settings-tabs settings-subnav" id="settingsSubnav" aria-label="<?php echo htmlspecialchars(t('settings.title'), ENT_QUOTES, 'UTF-8'); ?>">
        <button class="sidebar-nav-item settings-subnav__toggle" type="button" id="settingsSubnavToggle" aria-expanded="false" aria-controls="settingsSubnav"><?php echo nbIcon('settings'); ?><span><?php echo t('settings.title'); ?></span></button>
        <label class="settings-subnav__filter"><?php echo nbIcon('search'); ?><input type="search" id="settingsSubnavFilter" placeholder="<?php echo htmlspecialchars(t('settings.filter_placeholder'), ENT_QUOTES, 'UTF-8'); ?>" aria-label="<?php echo htmlspecialchars(t('settings.filter_label'), ENT_QUOTES, 'UTF-8'); ?>" autocomplete="off" spellcheck="false"></label>
        <p class="settings-subnav__empty" id="settingsSubnavEmpty" hidden><?php echo t('settings.filter_empty'); ?></p>
        <div class="sidebar-nav settings-subnav__list">
        <?php if ($isAdminUser): ?>
        <section class="settings-nav-group">
            <h3><?php echo t('settings.group_site'); ?></h3>
            <button class="sidebar-nav-item settings-tab-btn active" type="button" data-settings-tab="branding"><?php echo nbIcon('brand'); ?><span><?php echo t('settings.branding'); ?></span></button>
            <button class="sidebar-nav-item settings-tab-btn" type="button" data-settings-tab="theme"><?php echo nbIcon('sliders'); ?><span><?php echo t('settings.dashboard_design'); ?></span></button>
            <button class="sidebar-nav-item settings-tab-btn" type="button" data-settings-tab="modules"><?php echo nbIcon('modules'); ?><span><?php echo t('settings.modules_nav'); ?></span></button>
            <button class="sidebar-nav-item settings-tab-btn" type="button" data-settings-tab="language"><?php echo nbIcon('language'); ?><span><?php echo t('settings.language'); ?></span></button>
        </section>
        <section class="settings-nav-group">
            <h3><?php echo t('settings.group_features'); ?></h3>
            <button class="sidebar-nav-item settings-tab-btn" type="button" data-settings-tab="access"><?php echo nbIcon('lock'); ?><span><?php echo t('settings.access'); ?></span></button>
            <button class="sidebar-nav-item settings-tab-btn" type="button" data-settings-tab="email"><?php echo nbIcon('mail'); ?><span><?php echo t('settings.email'); ?></span></button>
            <?php if (!empty($dashboardModules['newsletter'])): ?>
            <button class="sidebar-nav-item settings-tab-btn" type="button" data-settings-tab="newsletter"><?php echo nbIcon('newsletter'); ?><span><?php echo t('nav.newsletter'); ?></span></button>
            <?php endif; ?>
            <button class="sidebar-nav-item settings-tab-btn" type="button" data-settings-tab="privacy"><?php echo nbIcon('shield'); ?><span><?php echo t('settings.privacy'); ?></span></button>
            <button class="sidebar-nav-item settings-tab-btn" type="button" data-settings-tab="forms"><?php echo nbIcon('form'); ?><span><?php echo t('forms.title'); ?></span></button>
            <?php if (!empty($dashboardModules['news'])): ?>
            <button class="sidebar-nav-item settings-tab-btn" type="button" data-settings-tab="news"><?php echo nbIcon('news'); ?><span><?php echo t('settings.news'); ?></span></button>
            <?php endif; ?>
            <?php if ($aiFeaturesEnabled): ?>
            <button class="sidebar-nav-item settings-tab-btn" type="button" data-settings-tab="ai"><?php echo nbIcon('ai'); ?><span><?php echo t('ai.settings'); ?></span></button>
            <?php endif; ?>
        </section>
        <section class="settings-nav-group">
            <h3><?php echo t('settings.group_users'); ?></h3>
            <button class="sidebar-nav-item settings-tab-btn" type="button" data-settings-tab="users"><?php echo nbIcon('users'); ?><span><?php echo t('settings.users'); ?></span></button>
            <button class="sidebar-nav-item settings-tab-btn" type="button" data-settings-tab="my-account"><?php echo nbIcon('user'); ?><span><?php echo t('settings.my_account'); ?></span></button>
            <button class="sidebar-nav-item settings-tab-btn" type="button" data-settings-tab="login"><?php echo nbIcon('login'); ?><span><?php echo t('settings.login'); ?></span></button>
        </section>
        <?php else: ?>
        <section class="settings-nav-group">
            <h3><?php echo t('settings.group_users'); ?></h3>
            <button class="sidebar-nav-item settings-tab-btn active" type="button" data-settings-tab="my-account"><?php echo nbIcon('user'); ?><span><?php echo t('settings.my_account'); ?></span></button>
        </section>
        <?php endif; ?>
        </div>
    </nav>

    <div class="admin-main<?php echo !empty($_SESSION['password_warning']) ? ' has-security-warning' : ''; ?>" id="adminMain">
    <?php
    // Check if current user has no email address (only relevant when email is active)
    $currentUserId = $_SESSION['admin_user_id'] ?? '';
    $currentUserData = $currentUserId ? findUserById($currentUserId) : null;
    $siteSettings = file_exists(SETTINGS_PATH) ? json_decode(file_get_contents(SETTINGS_PATH), true) : [];
    $emailMethod = $siteSettings['email']['method'] ?? 'inactive';
    $emailMissing = $emailMethod !== 'inactive' && $currentUserData && empty($currentUserData['email']);
    ?>
    <?php if ($emailMissing): ?>
    <div class="info-banner info-banner--warning mail-config-banner security-warning-banner" id="emailWarning">
        <div class="info-banner__inner">
            <span class="info-banner__icon"><?php echo nbIcon('alert'); ?></span>
            <span class="info-banner__content">
                <strong class="info-banner__title"><?php echo t('settings.email_missing_title'); ?></strong>
                <span class="info-banner__body"><?php echo t('settings.email_missing_text'); ?></span>
            </span>
            <a href="#" class="info-banner__cta" onclick="switchTab('settings'); document.querySelector('[data-settings-tab=&quot;users&quot;]').click(); return false;"><?php echo t('settings.email_missing_link'); ?> &rarr;</a>
        </div>
    </div>
    <?php endif; ?>
    <?php if (!empty($_SESSION['password_warning'])): ?>
    <div class="info-banner info-banner--warning mail-config-banner security-warning-banner" id="passwordWarning">
        <div class="info-banner__inner">
            <span class="info-banner__icon"><?php echo nbIcon('alert'); ?></span>
            <span class="info-banner__content">
                <strong class="info-banner__title"><?php echo t('security.warning'); ?></strong>
                <span class="info-banner__body">
                    <?php echo t('security.weak_password'); ?>
                    <strong><?php echo t('security.change_now'); ?>.</strong>
                </span>
            </span>
            <button type="button" class="info-banner__cta info-banner__cta-button" onclick="switchTab('settings'); document.querySelector('[data-settings-tab=&quot;my-account&quot;]').click(); return false;"><?php echo t('security.change_link'); ?> &rarr;</button>
        </div>
    </div>
    <?php endif; ?>
    <?php if ($isAdminUser): ?>
    <!-- Filled by the background security check (dashboard/scripts/system.php). -->
    <div class="info-banner info-banner--warning mail-config-banner security-warning-banner security-exposure-banner" id="securityExposureWarning" role="alert" hidden>
        <div class="info-banner__inner">
            <span class="info-banner__icon"><?php echo nbIcon('alert'); ?></span>
            <span class="info-banner__content">
                <strong class="info-banner__title"><?php echo t('security_check.banner_title'); ?></strong>
                <span class="info-banner__body" id="securityExposureText"></span>
            </span>
            <button type="button" class="info-banner__cta info-banner__cta-button" onclick="switchTab('system');"><?php echo t('security_check.banner_cta'); ?> &rarr;</button>
        </div>
    </div>
    <?php
    // Without a configured site address, password reset mails are not sent and canonical links follow
    // each request's host (includes/site-url.php). Only meaningful under a public address.
    require_once __DIR__ . '/../includes/site-url.php';
    require_once __DIR__ . '/../includes/security-check.php';
    $siteUrlMissing = nibblyConfiguredSiteOrigin() === '' && !nibblySecurityIsLocalHost((string)($_SERVER['HTTP_HOST'] ?? ''));
    ?>
    <?php if ($siteUrlMissing): ?>
    <!-- Buttons wired in dashboard/scripts/settings.php; "Later" hides it for this browser session only. -->
    <div class="info-banner info-banner--warning mail-config-banner security-warning-banner site-url-banner" id="siteUrlWarning" role="status">
        <div class="info-banner__inner">
            <span class="info-banner__icon"><?php echo nbIcon('alert'); ?></span>
            <span class="info-banner__content">
                <strong class="info-banner__title"><?php echo t('site_url_banner.title'); ?></strong>
                <span class="info-banner__body"><?php echo t('site_url_banner.text'); ?></span>
            </span>
            <span class="info-banner__actions">
                <button type="button" class="info-banner__cta info-banner__cta-button" id="siteUrlAdopt" hidden></button>
                <button type="button" class="info-banner__cta info-banner__cta-button" id="siteUrlEdit"><?php echo t('site_url_banner.edit'); ?> &rarr;</button>
                <button type="button" class="info-banner__cta info-banner__cta-button" id="siteUrlLater"><?php echo t('site_url_banner.later'); ?></button>
            </span>
        </div>
    </div>
    <?php endif; ?>
    <!-- Filled by the background search engine check (dashboard/scripts/system.php). Always shown while the live site blocks search engines. -->
    <div class="info-banner info-banner--warning mail-config-banner security-warning-banner" id="seoBlockedWarning" role="status" hidden>
        <div class="info-banner__inner">
            <span class="info-banner__icon"><?php echo nbIcon('alert'); ?></span>
            <span class="info-banner__content">
                <strong class="info-banner__title"><?php echo t('seo_check.banner_title'); ?></strong>
                <span class="info-banner__body" id="seoBlockedText"></span>
            </span>
            <span class="info-banner__actions">
                <button type="button" class="info-banner__cta info-banner__cta-button" id="seoBlockedAllow" onclick="allowSeoIndexing(this);" hidden><?php echo t('seo_check.allow'); ?></button>
                <button type="button" class="info-banner__cta info-banner__cta-button" onclick="switchTab('system');"><?php echo t('security_check.banner_cta'); ?> &rarr;</button>
            </span>
        </div>
    </div>
    <?php endif; ?>
    <?php
    // One-shot frontend-edit hint: the user reached the dashboard from a public
    // page (via the footer dblclick). Offer a link back to that page so they
    // can keep editing in place. Consumed once — gone on the next dashboard load.
    $loginSourceUrl = $_SESSION['login_source_url'] ?? '';
    unset($_SESSION['login_source_url']);
    ?>
    <?php if ($loginSourceUrl !== ''): ?>
    <div class="info-banner" id="frontendEditBanner">
        <div class="info-banner__inner">
            <strong class="info-banner__title"><?php echo nbIcon('eye'); ?> <?php echo t('banner.frontend_edit_title'); ?></strong>
            <span class="info-banner__body">
                <?php echo t('banner.frontend_edit_text'); ?>
                <a href="<?php echo htmlspecialchars($loginSourceUrl); ?>" class="info-banner__cta"><?php echo t('banner.frontend_edit_cta'); ?> &rarr;</a>
            </span>
            <button type="button" class="info-banner__close" aria-label="<?php echo t('close'); ?>" onclick="document.getElementById('frontendEditBanner').remove();">&times;</button>
        </div>
    </div>
    <?php endif; ?>

    <!-- Content Tab -->
    <div class="admin-container admin-container--mixed" id="contentTab" style="display: none;">
        <!-- Mobile Page Selector (hidden on desktop) -->
        <div class="mobile-selectors" id="mobileSelectors" hidden>
            <select id="langSelectMobile" class="topbar-select" onchange="syncSelect('langSelect', this.value)">
                <?php foreach ($siteLanguages as $code => $name): ?>
                <option value="<?php echo htmlspecialchars($code); ?>"><?php echo htmlspecialchars($name); ?></option>
                <?php endforeach; ?>
            </select>
            <select id="pageSelectMobile" class="topbar-select">
                <!-- Synced via JS -->
            </select>
            <button class="btn btn-primary btn-sm" onclick="loadContent()"><?php echo t('btn.load'); ?></button>
        </div>

        <!-- Page List -->
        <div class="page-list-container" id="pageListContainer">
            <div class="page-list-header">
                <div class="page-list-header-left">
                    <h2><?php echo t('pages.title'); ?></h2>
                </div>
                <div class="page-list-header-actions">
                    <button class="btn btn-primary btn-sm" onclick="showNewPageModal()"><?php echo t('pages.new_page'); ?></button>
                </div>
            </div>
            <!-- Status and language as filter links; the view language is kept in #pageListLang -->
            <div class="nb-filter-bar">
                <div class="nb-filter-bar__links" id="pageFilterLinks"></div>
                <div class="nb-filter-bar__actions">
                    <input type="hidden" id="pageListLang" value="<?php echo htmlspecialchars(SITE_LANG_DEFAULT); ?>">
                    <label class="page-list-search" for="pageListSearch">
                        <span class="sr-only"><?php echo t('pages.search_title'); ?></span>
                        <input type="search" id="pageListSearch" class="page-list-search-input" placeholder="<?php echo htmlspecialchars(t('pages.search')); ?>…" autocomplete="off" oninput="handlePageListSearch(this.value)">
                    </label>
                    <!-- Scope of the search: titles only, or the whole content (list-page-matches) -->
                    <div class="segmented segmented--sm" role="radiogroup" aria-label="<?php echo htmlspecialchars(t('search.scope')); ?>">
                        <label title="<?php echo htmlspecialchars(t('search.scope_title_hint')); ?>"><input type="radio" name="pageListSearchScope" value="title" checked onchange="setPageListSearchScope(this.value)"><span><?php echo t('search.scope_title'); ?></span></label>
                        <label title="<?php echo htmlspecialchars(t('search.scope_content_hint')); ?>"><input type="radio" name="pageListSearchScope" value="content" onchange="setPageListSearchScope(this.value)"><span><?php echo t('search.scope_content'); ?></span></label>
                    </div>
                </div>
            </div>
            <div class="admin-list-footer admin-list-footer--top" id="pageListFooterTop"></div>
            <div class="page-list-table-wrap">
                <table class="page-list-table" id="pageListTable">
                    <thead>
                        <tr>
                            <th class="page-list-col-title"><?php echo t('pages.col_title'); ?></th>
                            <th class="page-list-col-date"><?php echo t('pages.col_date'); ?></th>
                            <!-- Language columns inserted via JS -->
                        </tr>
                    </thead>
                    <tbody id="pageListBody">
                        <!-- Rows inserted via JS -->
                    </tbody>
                </table>
            </div>
            <div class="admin-list-footer" id="pageListFooter"></div>
        </div>

        <!-- Trash -->
        <div class="page-list-container" id="trashContainer" style="display: none;">
            <div class="page-list-header">
                <div class="page-list-header-left">
                    <h2><?php echo t('pages.title'); ?></h2>
                </div>
                <div class="page-list-header-actions">
                    <button class="btn btn-primary btn-sm" onclick="showNewPageModal()"><?php echo t('pages.new_page'); ?></button>
                </div>
            </div>
            <div class="nb-filter-bar">
                <div class="nb-filter-bar__links" id="trashFilterLinks"></div>
                <div class="nb-filter-bar__actions">
                    <button class="btn btn-danger btn-sm" onclick="emptyTrash()" id="emptyTrashBtn" style="display:none;"><?php echo t('trash.empty_trash'); ?></button>
                </div>
            </div>
            <div class="admin-list-footer admin-list-footer--top" id="trashListFooterTop"></div>
            <div class="page-list-table-wrap">
                <table class="page-list-table" id="trashTable">
                    <thead>
                        <tr>
                            <th class="page-list-col-title"><?php echo t('pages.col_title'); ?></th>
                            <th><?php echo t('trash.col_page'); ?></th>
                            <th class="page-list-col-date"><?php echo t('trash.col_deleted'); ?></th>
                            <th class="page-list-col-actions"><?php echo t('trash.col_actions'); ?></th>
                        </tr>
                    </thead>
                    <tbody id="trashBody">
                    </tbody>
                </table>
            </div>
            <div class="admin-list-footer" id="trashListFooter"></div>
            <p class="trash-empty-msg" id="trashEmptyMsg" style="display:none;"><?php echo t('trash.empty'); ?></p>
        </div>

        <!-- Editor -->
        <div class="editor-container" id="editorContainer" style="display: none;">
            <div class="editor-back">
                <a href="#" class="editor-back-link" onclick="showPageList(); return false;">
                    <?php echo nbIcon('back'); ?>
                    <?php echo t('pages.all_pages'); ?>
                </a>
            </div>
            <div class="editor-header">
                <div class="editor-header-left">
                    <h2 id="editorTitle"><?php echo t('editor.title'); ?></h2>
                    <span id="editorSeoHealth" class="editor-seo-health"></span>
                    <button class="btn btn-secondary btn-sm" id="toggleAllBtn" onclick="toggleAllGroups()" style="display:none;"><?php echo t('editor.expand_all'); ?></button>
                </div>
                <div class="editor-header-right">
                    <span class="last-modified" id="lastModified"></span>
                    <div class="editor-undo-redo">
                        <button class="btn btn-secondary btn-sm" id="undoBtn" onclick="editorUndo()" title="<?php echo t('editor.undo'); ?>" disabled><?php echo nbIcon('undo', 14); ?></button>
                        <button class="btn btn-secondary btn-sm" id="redoBtn" onclick="editorRedo()" title="<?php echo t('editor.redo'); ?>" disabled><?php echo nbIcon('redo', 14); ?></button>
                    </div>
                    <button class="btn btn-primary btn-sm" onclick="saveContent()"><?php echo t('btn.save'); ?></button>
                    <a class="btn btn-secondary btn-sm" id="editorViewBtn" href="#" rel="noopener"><?php echo t('nav.view_page'); ?></a>
                    <button class="btn btn-secondary btn-sm editor-trash-btn" id="editorTrashBtn" onclick="trashCurrentPage()"><?php echo nbIcon('trash', 14); ?> <span><?php echo t('editor.move_to_trash'); ?></span></button>
                </div>
            </div>

            <div id="sectionsContainer">
                <!-- Sections inserted via JS -->
            </div>

            <div class="editor-save-footer">
                <button class="btn btn-primary" onclick="saveContent()"><?php echo t('btn.save'); ?></button>
            </div>
        </div>

        <!-- Backups: moved to the bottom of the page editor's sidebar by scripts/page-writing.php -->
        <section class="nb-page-panel nb-backups-panel" id="backupContainer" aria-labelledby="backupsTitle" hidden>
            <h3 id="backupsTitle"><?php echo t('backups.title'); ?></h3>
            <div class="backup-list" id="backupList">
                <!-- Backups inserted via JS -->
            </div>
        </section>
    </div>

    <!-- Events Tab — list view -->
    <div class="admin-container admin-container--mixed" id="eventsTab" style="display: none;">
        <div class="page-list-container" id="eventsListView">
            <div class="page-list-header">
                <div class="page-list-header-left">
                    <h2><?php echo t('events.title'); ?></h2>
                    <span class="last-modified" id="eventsLastModified"></span>
                </div>
                <div class="page-list-header-actions">
                    <button class="btn btn-primary btn-sm" onclick="addNewEvent()"><?php echo t('events.new_event'); ?></button>
                </div>
            </div>
            <div class="nb-filter-bar"><div class="nb-filter-bar__links" id="eventsFilterLinks"></div></div>
            <div class="admin-list-footer admin-list-footer--top" id="eventsListFooterTop"></div>
            <div class="page-list-table-wrap">
                <table class="page-list-table" id="eventsListTable">
                    <thead>
                        <tr>
                            <th class="page-list-col-title"><?php echo t('pages.col_title'); ?></th>
                            <th class="page-list-col-date"><?php echo t('events.col_date'); ?></th>
                            <th><?php echo t('events.col_location'); ?></th>
                            <th class="page-list-col-date"><?php echo t('events.col_status'); ?></th>
                        </tr>
                    </thead>
                    <tbody id="eventsListBody">
                        <!-- Rows inserted via JS -->
                    </tbody>
                </table>
            </div>
            <div class="admin-list-footer" id="eventsListFooter"></div>
        </div>

        <!-- Events Tab — trash view -->
        <div class="page-list-container" id="eventsTrashView" style="display: none;">
            <div class="page-list-header">
                <div class="page-list-header-left">
                    <h2><?php echo t('events.title'); ?></h2>
                </div>
                <div class="page-list-header-actions">
                    <button class="btn btn-primary btn-sm" onclick="addNewEvent()"><?php echo t('events.new_event'); ?></button>
                </div>
            </div>
            <div class="nb-filter-bar">
                <div class="nb-filter-bar__links" id="eventsTrashFilterLinks"></div>
                <div class="nb-filter-bar__actions">
                    <button class="btn btn-danger btn-sm" onclick="emptyEventsTrash()" id="emptyEventsTrashBtn" style="display:none;"><?php echo t('trash.empty_trash'); ?></button>
                </div>
            </div>
            <div class="admin-list-footer admin-list-footer--top" id="eventsTrashFooterTop"></div>
            <div class="page-list-table-wrap">
                <table class="page-list-table" id="eventsTrashTable">
                    <thead>
                        <tr>
                            <th class="page-list-col-title"><?php echo t('pages.col_title'); ?></th>
                            <th class="page-list-col-date"><?php echo t('events.col_date'); ?></th>
                            <th class="page-list-col-date"><?php echo t('trash.col_deleted'); ?></th>
                            <th class="page-list-col-actions"><?php echo t('trash.col_actions'); ?></th>
                        </tr>
                    </thead>
                    <tbody id="eventsTrashBody">
                    </tbody>
                </table>
            </div>
            <div class="admin-list-footer" id="eventsTrashFooter"></div>
            <p class="trash-empty-msg" id="eventsTrashEmptyMsg" style="display:none;"><?php echo t('trash.empty'); ?></p>
        </div>

        <!-- Events Tab — single-event editor view -->
        <div class="editor-container" id="eventsEditorView" style="display: none;">
            <div class="editor-back">
                <a href="#" class="editor-back-link" onclick="closeEventEditor(); return false;">
                    <?php echo nbIcon('back'); ?>
                    <?php echo t('events.all_events'); ?>
                </a>
            </div>
            <div class="editor-header">
                <div class="editor-header-left">
                    <h2 id="eventEditorTitle"></h2>
                </div>
                <div class="editor-header-right">
                    <button class="btn btn-secondary btn-sm editor-trash-btn" id="eventEditorDeleteBtn" onclick="deleteCurrentEvent()">
                        <?php echo nbIcon('trash', 14); ?> <span><?php echo t('editor.move_to_trash'); ?></span>
                    </button>
                    <button class="btn btn-secondary btn-sm" onclick="closeEventEditor()"><?php echo t('btn.cancel'); ?></button>
                    <button class="btn btn-primary btn-sm" onclick="saveCurrentEvent()"><?php echo t('btn.save'); ?></button>
                    <a class="btn btn-secondary btn-sm" id="eventViewBtn" href="#" rel="noopener" style="display:none"><?php echo t('nav.view_event'); ?></a>
                </div>
            </div>
            <div id="eventEditorBody">
                <!-- Editor fields inserted via JS -->
            </div>
        </div>
    </div>

    <!-- News Tab -->
    <div class="admin-container admin-container--mixed" id="newsTab" style="display: none;">
        <!-- News List -->
        <div class="page-list-container" id="newsListContainer">
            <div class="page-list-header">
                <div class="page-list-header-left">
                    <h2><?php echo t('news.title'); ?></h2>
                </div>
                <div class="page-list-header-actions">
                    <button class="btn btn-primary btn-sm" onclick="addNewPost()"><?php echo t('news.new_post'); ?></button>
                </div>
            </div>
            <div class="nb-filter-bar nb-news-filters">
                <div class="nb-filter-bar__links" id="newsFilterLinks"></div>
                <div class="nb-filter-bar__links" id="newsCategoryLinks"></div>
                <div class="nb-filter-bar__actions">
                    <label class="page-list-search" for="newsListSearch">
                        <span class="sr-only"><?php echo t('news.search'); ?></span>
                        <input type="search" id="newsListSearch" class="page-list-search-input" placeholder="<?php echo htmlspecialchars(t('news.search')); ?>…" autocomplete="off" oninput="handleNewsSearch(this.value)">
                    </label>
                    <!-- Scope of the search: titles only, or the whole post (list-news-matches) -->
                    <div class="segmented segmented--sm" role="radiogroup" aria-label="<?php echo htmlspecialchars(t('search.scope')); ?>">
                        <label title="<?php echo htmlspecialchars(t('search.scope_title_hint')); ?>"><input type="radio" name="newsSearchScope" value="title" checked onchange="setNewsSearchScope(this.value)"><span><?php echo t('search.scope_title'); ?></span></label>
                        <label title="<?php echo htmlspecialchars(t('search.scope_content_hint')); ?>"><input type="radio" name="newsSearchScope" value="content" onchange="setNewsSearchScope(this.value)"><span><?php echo t('search.scope_content'); ?></span></label>
                    </div>
                </div>
            </div>
            <div class="admin-list-footer admin-list-footer--top" id="newsListFooterTop"></div>
            <div class="page-list-table-wrap">
                <table class="page-list-table" id="newsListTable">
                    <thead>
                        <tr>
                            <th class="page-list-col-title"><?php echo t('pages.col_title'); ?></th>
                            <th class="page-list-col-date"><?php echo t('news.post_date'); ?></th>
                            <?php
                            $langCodes = array_keys($siteLanguages);
                            $otherNewsLangs = array_filter($langCodes, function($c) { return $c !== SITE_LANG_DEFAULT; });
                            foreach ($otherNewsLangs as $code): ?>
                            <th class="page-list-col-lang"><?php echo htmlspecialchars($siteLanguages[$code]); ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody id="newsListLoading" hidden>
                        <tr>
                            <td id="newsListLoadingCell" colspan="<?php echo 2 + count($otherNewsLangs); ?>">
                                <div class="page-list-loading" role="status">
                                    <span class="nb-spinner" aria-hidden="true"></span>
                                    <span><?php echo t('news.loading_list'); ?></span>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                    <tbody id="newsListBody">
                        <!-- Rows inserted via JS -->
                    </tbody>
                </table>
            </div>
            <div class="admin-list-footer" id="newsListFooter"></div>
        </div>

        <!-- News Tab — trash view -->
        <div class="page-list-container" id="newsTrashView" style="display: none;">
            <div class="page-list-header">
                <div class="page-list-header-left">
                    <h2><?php echo t('news.title'); ?></h2>
                </div>
                <div class="page-list-header-actions">
                    <button class="btn btn-primary btn-sm" onclick="addNewPost()"><?php echo t('news.new_post'); ?></button>
                </div>
            </div>
            <div class="nb-filter-bar">
                <div class="nb-filter-bar__links" id="newsTrashFilterLinks"></div>
                <div class="nb-filter-bar__actions">
                    <button class="btn btn-danger btn-sm" onclick="emptyNewsTrash()" id="emptyNewsTrashBtn" style="display:none;"><?php echo t('trash.empty_trash'); ?></button>
                </div>
            </div>
            <div class="page-list-table-wrap">
                <table class="page-list-table" id="newsTrashTable">
                    <thead>
                        <tr>
                            <th class="page-list-col-title"><?php echo t('pages.col_title'); ?></th>
                            <th class="page-list-col-date"><?php echo t('news.post_date'); ?></th>
                            <th class="page-list-col-date"><?php echo t('trash.col_deleted'); ?></th>
                            <th class="page-list-col-actions"><?php echo t('trash.col_actions'); ?></th>
                        </tr>
                    </thead>
                    <tbody id="newsTrashBody"></tbody>
                </table>
            </div>
            <p class="trash-empty-msg" id="newsTrashEmptyMsg" style="display:none;"><?php echo t('trash.empty'); ?></p>
        </div>

        <!-- News Post Editor -->
        <div class="editor-container" id="newsEditorContainer" style="display: none;">
            <div class="editor-back">
                <a href="#" class="editor-back-link" onclick="cancelPostEditor(); return false;">
                    <?php echo nbIcon('back'); ?>
                    <?php echo t('news.all_posts'); ?>
                </a>
            </div>
            <div class="editor-header">
                <div class="editor-header-left">
                    <h2 id="newsEditorTitle"><?php echo t('news.new_post'); ?></h2>
                </div>
                <div class="editor-header-right">
                    <span class="last-modified" id="newsLastModified"></span>
                    <button class="btn btn-primary btn-sm" id="newsSaveBtn" onclick="savePost(true)"><?php echo t('btn.save'); ?></button>
                    <small class="form-hint" id="newsScheduleHint" aria-live="polite" hidden></small>
                    <button class="btn btn-secondary btn-sm" id="newsSaveDraftBtn" onclick="savePost()" hidden><?php echo t('news.save_draft'); ?></button>
                    <a class="btn btn-secondary btn-sm" id="newsViewBtn" href="#" rel="noopener" style="display:none;"><?php echo t('nav.view_post'); ?></a>
                    <button class="btn btn-secondary btn-sm editor-trash-btn" id="newsTrashBtn" onclick="trashCurrentPost()" style="display:none;"><?php echo nbIcon('trash', 14); ?> <span><?php echo t('editor.move_to_trash'); ?></span></button>
                </div>
            </div>
            <div id="newsEditorForm">
                <!-- Editor form inserted via JS -->
            </div>
        </div>
    </div>

    <!-- Mails Tab -->
    <div class="admin-container admin-container--overview" id="mailsTab" style="display: none;">
        <!-- List view -->
        <div class="page-list-container" id="mailsListView">
            <div class="info-banner info-banner--warning mail-config-banner" id="mailConfigBanner" hidden>
                <div class="info-banner__inner">
                    <span class="info-banner__icon"><?php echo nbIcon('alert'); ?></span>
                    <span class="info-banner__content">
                        <strong class="info-banner__title"><span id="mailConfigBannerTitle"></span></strong>
                        <span class="info-banner__body" id="mailConfigBannerText"></span>
                    </span>
                    <button type="button" class="info-banner__cta info-banner__cta-button" onclick="openEmailSettings()"><?php echo t('mails.open_email_settings'); ?> &rarr;</button>
                </div>
            </div>
            <div class="info-banner info-banner--warning mail-config-banner" id="mailStorageBanner" hidden>
                <div class="info-banner__inner">
                    <span class="info-banner__icon"><?php echo nbIcon('alert'); ?></span>
                    <span class="info-banner__content">
                        <strong class="info-banner__title"><span id="mailStorageBannerTitle"></span></strong>
                        <span class="info-banner__body" id="mailStorageBannerText"></span>
                    </span>
                    <button type="button" class="info-banner__cta info-banner__cta-button" onclick="openFormsSettings()"><?php echo t('mails.open_forms_settings'); ?> &rarr;</button>
                </div>
            </div>
            <div class="page-list-header page-list-header--mails">
                <div class="page-list-header-left">
                    <div class="page-list-title-stack">
                        <h2><?php echo t('mails.title'); ?></h2>
                        <p><?php echo t('mails.source_hint'); ?></p>
                    </div>
                </div>
                <div class="page-list-header-actions">
                    <select id="mailFormFilter" class="topbar-select mail-form-filter" onchange="setMailFormFilter(this.value)" aria-label="<?php echo htmlspecialchars(t('mails.filter_form'), ENT_QUOTES, 'UTF-8'); ?>">
                        <option value=""><?php echo t('mails.all_forms'); ?></option>
                    </select>
                    <button class="btn btn-secondary btn-sm" onclick="loadMails()"><?php echo t('btn.refresh'); ?></button>
                    <button class="btn btn-secondary btn-sm" onclick="markAllMailsRead()"><?php echo t('mails.mark_all_read'); ?></button>
                    <button class="btn btn-secondary btn-sm" id="deleteReadMailsBtn" onclick="deleteReadMails()" disabled><?php echo t('mails.delete_read'); ?></button>
                </div>
            </div>
            <div class="admin-list-footer admin-list-footer--top" id="mailsListFooterTop"></div>
            <div class="page-list-table-wrap">
                <table class="page-list-table" id="mailsListTable">
                    <thead>
                        <tr>
                            <th class="mail-col-flag page-list-sortable" data-mail-sort="read" onclick="sortMails('read')" title="<?php echo t('mails.sort_read'); ?>">
                                <button type="button" class="mail-header-sort" tabindex="-1" aria-label="<?php echo t('mails.sort_read'); ?>"><span class="page-list-sort-icon"></span></button>
                            </th>
                            <th class="mail-col-flag page-list-sortable" data-mail-sort="starred" onclick="sortMails('starred')" title="<?php echo t('mails.sort_starred'); ?>">
                                <button type="button" class="mail-header-sort" tabindex="-1" aria-label="<?php echo t('mails.sort_starred'); ?>">☆<span class="page-list-sort-icon"></span></button>
                            </th>
                            <th class="page-list-sortable" data-mail-sort="form" onclick="sortMails('form')"><?php echo t('mails.col_form'); ?> <span class="page-list-sort-icon"></span></th>
                            <th class="page-list-col-title page-list-sortable" data-mail-sort="from" onclick="sortMails('from')"><?php echo t('mails.col_from'); ?> <span class="page-list-sort-icon"></span></th>
                            <th class="page-list-sortable" data-mail-sort="subject" onclick="sortMails('subject')"><?php echo t('mails.col_subject'); ?> <span class="page-list-sort-icon"></span></th>
                            <th class="page-list-col-date page-list-sortable" data-mail-sort="received" onclick="sortMails('received')"><?php echo t('mails.col_received'); ?> <span class="page-list-sort-icon"></span></th>
                        </tr>
                    </thead>
                    <tbody id="mailsList">
                        <!-- Mails inserted via JS -->
                    </tbody>
                </table>
            </div>
            <div class="admin-list-footer" id="mailsListFooter"></div>
        </div>

        <!-- Detail view -->
        <div class="editor-container" id="mailDetailView" style="display: none;">
            <div class="editor-header">
                <div class="editor-header-left">
                    <button class="btn btn-secondary btn-sm" onclick="closeMailDetail()" title="<?php echo t('btn.back'); ?>">
                        <?php echo nbIcon('back', 16); ?>
                        <span><?php echo t('btn.back'); ?></span>
                    </button>
                    <h2 id="mailDetailTitle"></h2>
                </div>
                <div class="editor-header-right">
                    <button class="btn btn-danger btn-sm" id="mailDeleteBtn">
                        <?php echo nbIcon('trash', 14); ?>
                        <span><?php echo t('btn.delete'); ?></span>
                    </button>
                </div>
            </div>
            <div class="mail-detail-content" id="mailDetailContent">
                <!-- Detail fields inserted via JS -->
            </div>
        </div>
    </div>

    <?php if (!empty($dashboardModules['comments'])): ?>
    <!-- Comments Tab -->
    <div class="admin-container admin-container--overview" id="commentsTab" style="display: none;">
        <div class="page-list-container" id="commentsListView">
            <div class="page-list-header page-list-header--mails">
                <div class="page-list-header-left">
                    <div class="page-list-title-stack">
                        <h2><?php echo t('comments.title'); ?></h2>
                        <p><?php echo t('comments.source_hint'); ?></p>
                    </div>
                </div>
                <div class="page-list-header-actions">
                    <select id="commentsStatusFilter" class="topbar-select" onchange="setCommentsFilter(this.value)" aria-label="<?php echo htmlspecialchars(t('comments.filter'), ENT_QUOTES, 'UTF-8'); ?>">
                        <option value="pending"><?php echo t('comments.status_pending'); ?></option>
                        <option value="approved"><?php echo t('comments.status_approved'); ?></option>
                        <option value="spam"><?php echo t('comments.status_spam'); ?></option>
                        <option value=""><?php echo t('comments.all'); ?></option>
                    </select>
                    <button class="btn btn-secondary btn-sm" onclick="loadComments()"><?php echo t('btn.refresh'); ?></button>
                </div>
            </div>
            <div class="admin-list-footer admin-list-footer--top" id="commentsListFooterTop"></div>
            <div class="nb-comment-groups" id="commentsGroups"></div>
            <div class="admin-list-footer" id="commentsListFooter"></div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($isAdminUser): ?>
    <!-- Media Library Tab -->
    <div class="admin-container admin-container--overview" id="mediaTab" style="display: none;">
        <div class="page-list-container media-library-page">
            <div class="page-list-header">
                <div class="page-list-header-left">
                    <h2><?php echo t('nav.media_library'); ?></h2>
                </div>
            </div>
            <div id="mediaLibraryMount" class="media-library-mount"></div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Dashboard Home Tab -->
    <div class="admin-container admin-container--overview" id="homeTab">
        <div class="dashboard-home">
            <div class="page-list-header">
                <div class="page-list-header-left">
                    <h2><?php echo t('dashboard_home.title'); ?></h2>
                </div>
            </div>

            <div class="dashboard-status-strip" id="dashboardStatusStrip" aria-label="<?php echo htmlspecialchars(t('dashboard_home.site_status'), ENT_QUOTES, 'UTF-8'); ?>"></div>

            <?php if ($aiDashboardVisible): ?>
            <section class="dashboard-section dashboard-section--ai" id="dashboardAiSection" data-ai-module-enabled="<?php echo $aiFeaturesEnabled ? 'true' : 'false'; ?>">
                <div class="dashboard-section-header">
                    <div>
                        <h3><?php echo t('dashboard_home.ai_tools'); ?></h3>
                        <p id="dashboardAiStatus" class="dashboard-status-text"></p>
                    </div>
                    <div class="dashboard-section-actions">
                        <span class="ai-usage-summary" id="aiUsageSummary" hidden></span>
                        <?php if ($isAdminUser): ?>
                        <?php if ($aiFeaturesEnabled): ?>
                        <button type="button" class="btn btn-secondary btn-sm" onclick="switchTab('settings', {settingsTab: 'ai'});"><?php echo t('ai.open_settings'); ?></button>
                        <?php else: ?>
                        <button type="button" class="btn btn-secondary btn-sm" onclick="switchTab('settings', {settingsTab: 'modules'});"><?php echo t('settings.modules_nav'); ?></button>
                        <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="info-banner info-banner--warning info-banner--contained ai-limit-banner" id="aiLimitBanner" data-ai-limit-banner="dashboard" hidden></div>

                <div class="info-banner info-banner--warning info-banner--contained" id="aiUnavailableBanner" hidden>
                    <div class="info-banner__inner">
                        <strong class="info-banner__title"><?php echo nbIcon('alert'); ?> <span id="aiUnavailableTitle"><?php echo t('ai.not_configured_title'); ?></span></strong>
                        <span class="info-banner__body">
                            <span id="aiUnavailableText"><?php echo t('ai.not_configured_text'); ?></span>
                            <?php if ($isAdminUser): ?>
                            <?php if ($aiFeaturesEnabled): ?>
                            <button type="button" class="info-banner__cta info-banner__cta-button" onclick="switchTab('settings', {settingsTab: 'ai'});"><?php echo t('ai.open_settings'); ?> &rarr;</button>
                            <?php else: ?>
                            <button type="button" class="info-banner__cta info-banner__cta-button" onclick="switchTab('settings', {settingsTab: 'modules'});"><?php echo t('settings.modules_nav'); ?> &rarr;</button>
                            <?php endif; ?>
                            <?php endif; ?>
                        </span>
                        <button type="button" class="info-banner__close" id="aiUnavailableDismiss" aria-label="<?php echo htmlspecialchars(t('ai.dismiss_notice'), ENT_QUOTES, 'UTF-8'); ?>">&times;</button>
                    </div>
                </div>

                <?php if ($aiFeaturesEnabled): ?>
                <section class="ai-image-jobs-panel" id="aiImageJobsPanel" hidden>
                    <div class="ai-image-jobs-panel__copy">
                        <h4><?php echo t('ai.image_jobs_title'); ?></h4>
                        <p><span class="nb-spinner" id="aiImageJobsSpinner" aria-hidden="true" hidden></span><span id="aiImageJobsStatus"><?php echo t('ai.image_jobs_idle'); ?></span></p>
                    </div>
                    <div class="ai-image-jobs-panel__actions">
                        <span class="ai-image-jobs-panel__meta" id="aiImageJobsMeta" hidden></span>
                        <button type="button" class="btn btn-secondary btn-sm" id="aiImageJobsCheck">
                            <?php echo nbIcon('refresh', 14); ?>
                            <span><?php echo t('ai.image_jobs_check'); ?></span>
                        </button>
                    </div>
                </section>
                <div class="ai-grid" id="dashboardAiTools" hidden>
                    <section class="ai-card ai-card--assistant" id="aiAssistantCard" data-ai-feature="backendAssistant" hidden>
                        <h3><?php echo t('ai.assistant'); ?> <span class="ai-card__badge" id="aiAssistantBadge" hidden><?php echo t('agent.mode_classic'); ?></span></h3>
                        <?php /* The assistant chat (Agent | Classic) sits here on the home tab; without it the classic chat below is shown. */ ?>
                        <div class="ai-assistant-embed" id="aiAssistantEmbed" hidden></div>
                        <div class="ai-chat-log" id="aiChatLog" aria-live="polite"></div>
                        <form id="aiChatForm" class="ai-form">
                            <textarea id="aiChatPrompt" rows="4" placeholder="<?php echo htmlspecialchars(t('ai.assistant_placeholder'), ENT_QUOTES, 'UTF-8'); ?>" disabled></textarea>
                            <div class="ai-chat-actions">
                                <span class="ai-chat-shortcut-hint" data-mac-text="<?php echo htmlspecialchars(t('ai.chat_shortcuts_mac'), ENT_QUOTES, 'UTF-8'); ?>" data-other-text="<?php echo htmlspecialchars(t('ai.chat_shortcuts_ctrl'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo t('ai.chat_shortcuts'); ?></span>
                                <span class="ai-running-indicator" id="aiChatIndicator" hidden><?php echo t('ai.answering'); ?></span>
                                <button type="submit" class="btn btn-primary" onclick="if(document.getElementById('aiChatPrompt')?.value.trim())document.getElementById('aiChatIndicator').hidden=false;" disabled><?php echo t('ai.send'); ?></button>
                            </div>
                        </form>
                    </section>

                    <section class="ai-card ai-card--tools" id="aiToolsCard" hidden>
                        <div class="ai-tool-tabs" role="tablist" aria-label="<?php echo htmlspecialchars(t('dashboard_home.ai_tools'), ENT_QUOTES, 'UTF-8'); ?>">
                            <button type="button" class="ai-tool-tab" data-ai-tool-tab="image" data-ai-feature="imageGeneration" onclick="switchAiToolTab('image')" role="tab" aria-selected="false" hidden><?php echo t('ai.image_generator'); ?></button>
                            <button type="button" class="ai-tool-tab" data-ai-tool-tab="text" data-ai-feature="seoTextGeneration" onclick="switchAiToolTab('text')" role="tab" aria-selected="false" hidden><?php echo t('ai.text_generator'); ?></button>
                            <?php if ($isAdminUser): ?>
                            <button type="button" class="ai-tool-tab" data-ai-tool-tab="audit" data-ai-feature="seoTextGeneration" onclick="switchAiToolTab('audit')" role="tab" aria-selected="false" hidden><?php echo t('ai.audit_tab'); ?></button>
                            <?php endif; ?>
                        </div>

                        <div class="ai-tool-panel" id="aiTextToolPanel" data-ai-tool-panel="text" data-ai-feature="seoTextGeneration" role="tabpanel" hidden>
                            <form id="aiTextForm" class="ai-form">
                                <textarea id="aiTextPrompt" rows="6" placeholder="<?php echo htmlspecialchars(t('ai.text_placeholder'), ENT_QUOTES, 'UTF-8'); ?>" disabled></textarea>
                                <div class="form-row-inline">
                                    <div class="form-group">
                                        <label for="aiTextMaxTokens"><?php echo t('ai.max_output_tokens'); ?></label>
                                        <input type="number" id="aiTextMaxTokens" min="64" max="32000" value="700" disabled>
                                    </div>
                                    <div class="form-group ai-form-action">
                                        <button type="submit" class="btn btn-primary" disabled><?php echo t('ai.generate_text'); ?></button>
                                    </div>
                                </div>
                            </form>
                            <textarea id="aiTextResult" class="ai-result" rows="8" readonly></textarea>
                        </div>

                        <?php if ($isAdminUser): ?>
                        <div class="ai-tool-panel" id="aiAuditToolPanel" data-ai-tool-panel="audit" data-ai-feature="seoTextGeneration" role="tabpanel" hidden>
                            <p class="form-hint"><?php echo t('ai.audit_hint'); ?></p>
                            <div class="ai-form">
                                <button type="button" class="btn btn-primary" id="aiAuditRun"><?php echo t('ai.audit_run'); ?></button>
                            </div>
                            <div id="aiAuditResults" class="ai-audit-results" aria-live="polite"></div>
                        </div>
                        <?php endif; ?>

                        <div class="ai-tool-panel" id="aiImageToolPanel" data-ai-tool-panel="image" data-ai-feature="imageGeneration" role="tabpanel" hidden>
                            <form id="aiImageForm" class="ai-form">
                                <div class="ai-image-column ai-image-column--main">
                                    <div class="form-group ai-image-prompt-group">
                                        <label for="aiImagePrompt"><?php echo t('ai.image_prompt'); ?></label>
                                        <textarea id="aiImagePrompt" rows="4" placeholder="<?php echo htmlspecialchars(t('ai.image_placeholder'), ENT_QUOTES, 'UTF-8'); ?>" disabled></textarea>
                                    </div>
                                    <div class="form-group" id="aiStylePicker" hidden>
                                        <label id="aiStyleLabel"><?php echo t('ai.style'); ?></label>
                                        <div id="aiStyleChoices" class="ai-style-choices" role="group" aria-labelledby="aiStyleLabel"></div>
                                        <small id="aiStyleOutput" class="form-hint" aria-live="polite" hidden></small>
                                    </div>
                                    <div class="ai-image-command-row">
                                        <div class="ai-reference-control">
                                            <input type="file" id="aiImageReference" accept="image/png,image/jpeg,image/webp" multiple hidden disabled>
                                            <button type="button" class="btn btn-secondary btn-sm" id="aiImageReferenceUpload" disabled><?php echo t('ai.image_reference_upload'); ?></button>
                                            <button type="button" class="btn btn-secondary btn-sm" id="aiImageReferenceLibrary" disabled><?php echo t('ai.image_reference_library'); ?></button>
                                            <span class="ai-reference-name" id="aiImageReferenceName"><?php echo t('ai.image_reference_none'); ?></span>
                                            <button type="button" class="btn btn-secondary btn-sm ai-reference-clear" id="aiImageReferenceClear" hidden><?php echo t('btn.clear'); ?></button>
                                        </div>
                                        <button type="button" class="btn btn-secondary btn-sm" id="aiImproveImagePrompt" disabled><?php echo t('ai.improve_prompt'); ?></button>
                                    </div>
                                    <div class="ai-reference-list" id="aiImageReferenceList" hidden></div>
                                    <div id="aiMaskPanel" class="ai-mask" hidden>
                                        <div class="segmented ai-mask-modes" role="radiogroup" aria-label="<?php echo t('ai.mask_scope'); ?>" aria-describedby="aiMaskHint">
                                            <label><input type="radio" name="aiMaskMode" value="auto" checked><?php echo t('ai.mask_auto'); ?></label>
                                            <label><input type="radio" name="aiMaskMode" value="flex"><?php echo t('ai.mask_flex'); ?></label>
                                            <label><input type="radio" name="aiMaskMode" value="exact"><?php echo t('ai.mask_exact'); ?></label>
                                        </div>
                                        <small id="aiMaskHint" class="form-hint" aria-live="polite"></small>
                                        <div class="ai-mask-stage">
                                            <img id="aiMaskPhoto" alt="" draggable="false">
                                            <canvas id="aiMaskMargin" aria-hidden="true"></canvas>
                                            <canvas id="aiMaskCanvas" tabindex="0" aria-describedby="aiMaskHint" aria-label="<?php echo t('ai.mask_brush'); ?>"></canvas>
                                            <span id="aiMaskCursor" hidden></span>
                                        </div>
                                        <div class="ai-mask-tools">
                                            <button type="button" class="btn btn-secondary btn-sm" id="aiMaskBrush" aria-keyshortcuts="B" title="<?php echo t('ai.mask_brush'); ?> (B)" aria-pressed="true"><?php echo t('ai.mask_brush'); ?></button>
                                            <button type="button" class="btn btn-secondary btn-sm" id="aiMaskErase" aria-keyshortcuts="E" title="<?php echo t('ai.mask_eraser'); ?> (E)" aria-pressed="false"><?php echo t('ai.mask_eraser'); ?></button>
                                            <button type="button" class="btn btn-secondary btn-sm" id="aiMaskUndo" title="<?php echo t('undo'); ?>" aria-label="<?php echo t('undo'); ?>" disabled><?php echo nbIcon('undo'); ?></button>
                                            <button type="button" class="btn btn-secondary btn-sm" id="aiMaskRedo" title="<?php echo t('redo'); ?>" aria-label="<?php echo t('redo'); ?>" disabled><?php echo nbIcon('redo'); ?></button>
                                            <button type="button" class="btn btn-secondary btn-sm" id="aiMaskReset" disabled><?php echo t('ai.mask_clear'); ?></button>
                                        </div>
                                        <div class="ai-mask-size">
                                            <label for="aiMaskDiameter"><?php echo t('ai.mask_diameter'); ?></label>
                                            <input id="aiMaskDiameter" type="range" min="6" max="160" step="2" value="48">
                                            <output for="aiMaskDiameter" id="aiMaskDiameterValue">48 px</output>
                                        </div>
                                        <div class="ai-mask-size" id="aiMaskPaddingGroup" hidden>
                                            <label for="aiMaskPadding"><?php echo t('ai.mask_padding'); ?></label>
                                            <input id="aiMaskPadding" type="range" min="1" max="15" step="1" value="6">
                                            <output for="aiMaskPadding" id="aiMaskPaddingValue">6 %</output>
                                        </div>
                                    </div>
                                    <div class="form-group" id="aiImageChangeGroup" hidden>
                                        <label for="aiImageChangeStrength"><?php echo t('ai.change_strength'); ?></label>
                                        <div class="fill-slider">
                                            <div class="fill-slider__fill" id="aiImageChangeStrengthFill"></div>
                                            <span class="fill-slider__value" id="aiImageChangeStrengthValue">60%</span>
                                            <input type="range" id="aiImageChangeStrength" min="10" max="100" step="5" value="60" class="fill-slider__input" aria-describedby="aiImageChangeHint" disabled>
                                        </div>
                                        <small class="form-hint" id="aiImageChangeHint"><?php echo t('ai.change_strength_hint'); ?></small>
                                    </div>
                                    <div class="ai-image-model-row ai-image-filename-group">
                                        <div class="form-group">
                                            <label for="aiImageFilenameHint"><?php echo t('ai.image_filename'); ?></label>
                                            <div class="ai-image-filename-row">
                                                <input type="text" id="aiImageFilenameHint" class="topbar-select" maxlength="90" placeholder="<?php echo htmlspecialchars(t('ai.image_filename_placeholder'), ENT_QUOTES, 'UTF-8'); ?>" disabled>
                                                <button type="button" class="btn btn-secondary btn-sm" id="aiSuggestImageFilename" hidden disabled><?php echo t('ai.image_filename_suggest'); ?></button>
                                            </div>
                                            <div id="aiFilenameChoices" class="ai-filename-choices" role="group" aria-labelledby="aiSuggestImageFilename"></div>
                                            <small class="form-hint"><?php echo t('ai.image_filename_hint'); ?></small>
                                        </div>
                                    </div>
                                    <div class="ai-image-options-grid ai-image-options-grid--output">
                                        <div class="form-group">
                                            <label for="aiImageFormat"><?php echo t('ai.image_format'); ?></label>
                                            <select id="aiImageFormat" class="topbar-select" disabled>
                                                <option value="png">PNG</option>
                                                <option value="jpeg">JPEG</option>
                                                <option value="webp" selected>WebP</option>
                                            </select>
                                        </div>
                                        <div class="form-group">
                                            <label for="aiImageCompression"><?php echo t('ai.image_compression'); ?></label>
                                            <div class="fill-slider" id="aiImageCompressionSlider">
                                                <div class="fill-slider__fill" id="aiImageCompressionFill"></div>
                                                <span class="fill-slider__value" id="aiImageCompressionValue">70%</span>
                                                <input type="range" id="aiImageCompression" min="0" max="100" value="70" class="fill-slider__input" aria-label="<?php echo htmlspecialchars(t('ai.image_compression'), ENT_QUOTES, 'UTF-8'); ?>" disabled>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="ai-image-column ai-image-column--settings">
                                    <div class="ai-image-model-row ai-image-model-picker-row">
                                        <div class="form-group" id="aiImageVendorGroup" hidden>
                                            <label for="aiImageVendor"><?php echo t('ai.provider'); ?></label>
                                            <select id="aiImageVendor" class="topbar-select"></select>
                                        </div>
                                        <div class="form-group">
                                            <label for="aiImageModelPicker"><?php echo t('ai.image_model'); ?></label>
                                            <select id="aiImageModelPicker" class="topbar-select" disabled></select>
                                            <small class="form-hint" id="aiDrawThingsHint" aria-live="polite" hidden></small>
                                        </div>
                                        <div id="aiImageCatalogTools" hidden>
                                            <?php if ($isAdminUser): ?><button type="button" class="btn btn-secondary btn-sm" id="aiRefreshImageCatalog"><?php echo t('ai.refresh_model_list'); ?></button><?php endif; ?>
                                            <small class="form-hint" id="aiImageCatalogHint" aria-live="polite"></small>
                                        </div>
                                    </div>
                                    <div class="ai-image-options-grid ai-image-options-grid--primary">
                                        <div class="form-group">
                                            <label for="aiImageSize"><?php echo t('ai.image_size'); ?></label>
                                            <div class="ai-ratio-select ai-size-picker" id="aiImageSizePicker">
                                                <input type="hidden" id="aiImageSize" value="auto" disabled>
                                                <input type="hidden" id="aiImageRatio" value="auto" disabled>
                                                <button type="button" class="ai-size-trigger" id="aiImageSizeTrigger" disabled aria-haspopup="listbox" aria-expanded="false">
                                                    <span class="ai-ratio-icon" id="aiImageRatioIcon" aria-hidden="true"></span>
                                                    <span class="ai-size-trigger-label" id="aiImageSizeLabel"><?php echo t('ai.image_size_auto'); ?></span>
                                                </button>
                                                <div class="ai-size-menu" id="aiImageSizeMenu" role="listbox" hidden></div>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label for="aiImageScale"><?php echo t('ai.image_scale'); ?></label>
                                            <select id="aiImageScale" class="topbar-select" disabled>
                                                <option value="1024">1K</option>
                                                <option value="2048" selected>2K</option>
                                                <option value="3072">3K</option>
                                                <option value="3840">4K</option>
                                            </select>
                                        </div>
                                    </div>
                                    <p class="ai-image-size-note" id="aiImageSizeNote"></p>
                                    <div class="ai-image-options-grid ai-image-options-grid--secondary">
                                        <div class="form-group">
                                            <label for="aiImageQuality"><?php echo t('ai.image_quality'); ?></label>
                                            <select id="aiImageQuality" class="topbar-select" disabled>
                                                <option value="auto"><?php echo t('ai.image_auto'); ?></option>
                                                <option value="low"><?php echo t('ai.image_quality_low'); ?></option>
                                                <option value="medium"><?php echo t('ai.image_quality_medium'); ?></option>
                                                <option value="high"><?php echo t('ai.image_quality_high'); ?></option>
                                            </select>
                                        </div>
                                        <div class="form-group">
                                            <label for="aiImageModeration"><?php echo t('ai.image_moderation'); ?></label>
                                            <select id="aiImageModeration" class="topbar-select" disabled>
                                                <option value="auto"><?php echo t('ai.image_moderation_standard'); ?></option>
                                                <option value="low"><?php echo t('ai.image_moderation_low'); ?></option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="ai-form-actions ai-image-generate-row">
                                        <div class="ai-image-count-control">
                                            <label for="aiImageCount"><?php echo t('ai.image_count'); ?></label>
                                            <div class="ai-count-stepper">
                                                <input type="number" id="aiImageCount" min="1" max="10" value="1" disabled>
                                                <div class="ai-count-stepper-buttons">
                                                    <button type="button" class="ai-count-step" id="aiImageCountUp" aria-label="<?php echo htmlspecialchars(t('ai.image_count_increase'), ENT_QUOTES, 'UTF-8'); ?>" disabled>+</button>
                                                    <button type="button" class="ai-count-step" id="aiImageCountDown" aria-label="<?php echo htmlspecialchars(t('ai.image_count_decrease'), ENT_QUOTES, 'UTF-8'); ?>" disabled>-</button>
                                                </div>
                                            </div>
                                        </div>
                                        <button type="submit" class="btn btn-primary" id="aiGenerateImageButton" disabled><?php echo t('ai.generate_image'); ?></button>
                                    </div>
                                    <p class="ai-image-model-note" id="aiImageModelNote" hidden><?php echo t('ai.image_model_missing_note'); ?></p>
                                </div>
                            </form>
                            <div class="ai-image-result" id="aiImageResult"></div>
                            <section class="ai-image-history" id="aiImageHistory" hidden>
                                <div class="ai-image-history__header">
                                    <div>
                                        <h4><?php echo t('ai.image_history_title'); ?></h4>
                                        <p><?php echo t('ai.image_history_hint'); ?></p>
                                    </div>
                                    <button type="button" class="btn btn-secondary btn-sm" id="aiImageHistoryClear"><?php echo t('ai.image_history_clear'); ?></button>
                                </div>
                                <div class="ai-image-history-list" id="aiImageHistoryList"></div>
                                <button type="button" class="btn btn-secondary btn-sm ai-image-history-more" id="aiImageHistoryLoadMore" hidden><?php echo t('ai.image_history_load_more'); ?></button>
                            </section>
                        </div>
                    </section>
                </div>
                <?php endif; ?>
            </section>
            <?php endif; ?>

            <section class="dashboard-section dashboard-section--analytics">
                <div class="dashboard-section-header">
                    <div>
                        <h3><?php echo t('dashboard_home.analytics'); ?></h3>
                        <p class="dashboard-status-text"><?php echo t('dashboard_home.analytics_hint'); ?></p>
                    </div>
                    <div class="dashboard-section-actions dashboard-section-actions--stacked">
                        <div class="dashboard-range-tabs" role="tablist" aria-label="<?php echo htmlspecialchars(t('dashboard_home.analytics_range'), ENT_QUOTES, 'UTF-8'); ?>">
                            <button type="button" class="dashboard-range-tab active" data-analytics-period="days" data-analytics-count="30" onclick="setDashboardAnalyticsRange('days', 30)"><?php echo t('dashboard_home.range_days'); ?></button>
                            <button type="button" class="dashboard-range-tab" data-analytics-period="months" data-analytics-count="12" onclick="setDashboardAnalyticsRange('months', 12)"><?php echo t('dashboard_home.range_months'); ?></button>
                            <button type="button" class="dashboard-range-tab" data-analytics-period="years" data-analytics-count="0" onclick="setDashboardAnalyticsRange('years', 0)"><?php echo t('dashboard_home.range_years'); ?></button>
                        </div>
                    </div>
                </div>

                <div class="dashboard-stat-grid dashboard-stat-grid--analytics">
                    <section class="dashboard-stat-card">
                        <span><?php echo t('dashboard_home.page_views_today'); ?></span>
                        <strong id="dashboardViewsToday">0</strong>
                    </section>
                    <section class="dashboard-stat-card">
                        <span id="dashboardViewsPeriodLabel"><?php echo t('dashboard_home.page_views_30d'); ?></span>
                        <strong id="dashboardViewsPeriod">0</strong>
                    </section>
                    <section class="dashboard-stat-card">
                        <span id="dashboardVisitorsPeriodLabel"><?php echo t('dashboard_home.visitors_30d'); ?></span>
                        <strong id="dashboardVisitorsPeriod">0</strong>
                    </section>
                    <section class="dashboard-stat-card">
                        <span id="dashboardVisitsPeriodLabel"><?php echo t('dashboard_home.visits_30d'); ?></span>
                        <strong id="dashboardVisitsPeriod">0</strong>
                    </section>
                    <section class="dashboard-stat-card">
                        <span><?php echo t('dashboard_home.bots_filtered'); ?></span>
                        <strong id="dashboardBotCount">0</strong>
                    </section>
                </div>

                <section class="dashboard-panel dashboard-chart-panel">
                    <div class="dashboard-panel-header">
                        <h3><?php echo t('dashboard_home.traffic_curve'); ?></h3>
                        <span id="dashboardChartRangeLabel"><?php echo t('dashboard_home.page_views_30d'); ?></span>
                    </div>
                    <div class="dashboard-chart" id="dashboardTrafficChart" aria-label="<?php echo htmlspecialchars(t('dashboard_home.traffic_curve'), ENT_QUOTES, 'UTF-8'); ?>"></div>
                </section>

                <section class="dashboard-panel dashboard-hour-panel">
                    <div class="dashboard-panel-header">
                        <h3><?php echo t('dashboard_home.hourly_distribution'); ?></h3>
                        <span><?php echo t('dashboard_home.today'); ?></span>
                    </div>
                    <div class="dashboard-hour-chart" id="dashboardHourlyChart" aria-label="<?php echo htmlspecialchars(t('dashboard_home.hourly_distribution'), ENT_QUOTES, 'UTF-8'); ?>"></div>
                </section>

                <div class="dashboard-home-grid dashboard-home-grid--analytics">
                    <section class="dashboard-panel">
                        <h3><?php echo t('dashboard_home.top_pages'); ?></h3>
                        <div class="dashboard-top-pages" id="dashboardTopPages"></div>
                    </section>
                    <section class="dashboard-panel">
                        <h3><?php echo t('dashboard_home.referrers'); ?></h3>
                        <div class="dashboard-top-pages" id="dashboardReferrers"></div>
                    </section>
                </div>

                <details class="dashboard-details">
                    <summary><?php echo t('dashboard_home.analytics_details'); ?></summary>
                    <div class="dashboard-home-grid dashboard-home-grid--details">
                        <section class="dashboard-panel">
                            <h3><?php echo t('dashboard_home.devices'); ?></h3>
                            <div class="dashboard-top-pages" id="dashboardDevices"></div>
                        </section>
                        <section class="dashboard-panel">
                            <h3><?php echo t('dashboard_home.browsers_os'); ?></h3>
                            <div class="dashboard-split-lists">
                                <div id="dashboardBrowsers"></div>
                                <div id="dashboardOs"></div>
                            </div>
                        </section>
                    </div>
                </details>
            </section>
        </div>
    </div>

    <?php if (!empty($dashboardModules['people'])): ?>
    <div class="admin-container admin-container--mixed" id="peopleTab" style="display:none"><div id="peopleMount"></div></div>
    <?php endif; ?>

    <?php if (!empty($dashboardModules['newsletter'])): ?>
    <!-- Newsletter: rendered by dashboard/scripts/newsletter.php -->
    <div class="admin-container admin-container--overview" id="newsletterTab" style="display:none">
        <div class="info-banner info-banner--warning mail-config-banner" id="newsletterDeliveryWarning" role="status" hidden>
            <div class="info-banner__inner">
                <span class="info-banner__icon"><?php echo nbIcon('alert'); ?></span>
                <span class="info-banner__content">
                    <strong class="info-banner__title"><?php echo t('newsletter.not_ready'); ?></strong>
                    <span class="info-banner__body" id="newsletterDeliveryReason"></span>
                </span>
                <?php if ($isAdminUser): ?>
                <a class="info-banner__cta" href="#settings/newsletter"><?php echo t('settings.title'); ?> &rarr; <?php echo t('nav.newsletter'); ?></a>
                <?php endif; ?>
            </div>
        </div>
        <div id="newsletterMount"></div>
    </div>
    <?php endif; ?>

    <?php if ($isAdminUser): ?>
    <!-- Icon Manager Tab -->
    <?php if ($isAdminUser && !empty($dashboardModules['menus'])): ?>
    <div class="admin-container admin-container--overview" id="menusTab" style="display: none;">
        <div class="page-list-header mf-header">
            <div class="page-list-header-left">
                <h2><?php echo t('menus.title'); ?></h2>
            </div>
            <div class="page-list-header-actions mf-header-actions">
                <?php if (count($siteLanguages) > 1): ?>
                <label class="mf-lang" for="mfLang"><span><?php echo t('menus.language'); ?></span>
                    <select id="mfLang">
                        <?php foreach ($siteLanguages as $code => $name): ?>
                        <option value="<?php echo htmlspecialchars($code); ?>"><?php echo htmlspecialchars($name); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <?php endif; ?>
                <button type="button" class="btn btn-secondary" id="mfRescan"><?php echo nbIcon('refresh'); ?> <span><?php echo t('menus.rescan'); ?></span></button>
            </div>
        </div>
        <p class="mf-intro"><?php echo t('menus.intro'); ?></p>
        <p class="mf-status" id="mfStatus" role="status" aria-live="polite"></p>
        <p class="sr-only" id="mfGripHelp"><?php echo t('menus.grip_help'); ?></p>
        <form id="mfForm" class="mf-form" novalidate>
            <div id="mfMenus"></div>
            <div id="mfFooter"></div>
            <div id="mfTemplates"></div>
            <div id="mfBackups"></div>
            <div class="mf-save-sentinel" aria-hidden="true"></div>
            <div class="mf-save-bar">
                <span class="mf-save-note" id="mfSaveNote"></span>
                <button type="button" class="btn btn-secondary" id="mfDiscard" disabled><?php echo t('menus.discard'); ?></button>
                <button type="submit" class="btn btn-primary" id="mfSave" disabled><?php echo t('menus.save'); ?></button>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <div class="admin-container admin-container--overview" id="iconsTab" style="display: none;">
        <div class="page-list-container">
            <div class="page-list-header">
                <div class="page-list-header-left">
                    <h2><?php echo t('icons.title'); ?></h2>
                </div>
                <div class="page-list-header-actions">
                    <button class="btn btn-secondary btn-sm" id="iconManagerRefreshBtn" onclick="loadIconManager()"><?php echo nbIcon('refresh'); ?> <?php echo t('btn.refresh'); ?></button>
                    <button class="btn btn-secondary btn-sm" onclick="openIconifyImportModal()"><?php echo t('icons.import_icon'); ?></button>
                    <button class="btn btn-primary btn-sm" onclick="openIconManagerModal()"><?php echo t('icons.add_icon'); ?></button>
                </div>
            </div>
            <div class="icon-manager-toolbar">
                <label class="modal-label"><?php echo t('icons.filter'); ?>
                    <input type="search" id="iconManagerSearch" class="modal-input" placeholder="<?php echo htmlspecialchars(t('icons.filter_placeholder'), ENT_QUOTES, 'UTF-8'); ?>">
                </label>
                <label class="modal-label"><?php echo t('icons.sort'); ?>
                    <select id="iconManagerSort" class="modal-input">
                        <option value="alpha"><?php echo t('icons.sort_alpha'); ?></option>
                        <option value="newest"><?php echo t('icons.sort_newest'); ?></option>
                        <option value="oldest"><?php echo t('icons.sort_oldest'); ?></option>
                    </select>
                </label>
                <label class="modal-label" title="<?php echo htmlspecialchars(t('icons.stroke_width_global_hint'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo t('icons.stroke_width_global'); ?>
                    <input type="number" id="iconManagerGlobalStrokeWidth" class="modal-input" min="0.25" max="6" step="0.25" placeholder="2" inputmode="decimal">
                </label>
            </div>
            <div class="nb-filter-bar" id="iconManagerFilterLinks">
                <ul class="nb-filter-links" data-icon-filter="category" aria-label="<?php echo htmlspecialchars(t('icons.category'), ENT_QUOTES, 'UTF-8'); ?>"></ul>
                <div class="nb-filter-bar__links">
                    <ul class="nb-filter-links" data-icon-filter="library" aria-label="<?php echo htmlspecialchars(t('icons.library'), ENT_QUOTES, 'UTF-8'); ?>"></ul>
                    <ul class="nb-filter-links" data-icon-filter="motion" aria-label="<?php echo htmlspecialchars(t('icons.motion'), ENT_QUOTES, 'UTF-8'); ?>"></ul>
                </div>
            </div>
            <div class="admin-list-footer admin-list-footer--top admin-list-footer--grid" id="iconManagerFooterTop"></div>
            <div class="icon-manager-grid" id="iconManagerGrid">
                <!-- Icons inserted via JS -->
            </div>
            <div class="admin-list-footer admin-list-footer--grid" id="iconManagerFooter"></div>
            <p class="trash-empty-msg" id="iconManagerEmpty" style="display:none;"><?php echo t('icons.empty'); ?></p>
        </div>
    </div>
    <?php endif; ?>

    <!-- Settings Tab -->
    <div class="admin-container" id="settingsTab" style="display: none;">
        <button type="button" class="settings-phone-nav" id="settingsPhoneNav" aria-controls="settingsSubnav" aria-expanded="false"><?php echo nbIcon('hamburger', 18); ?><span id="settingsPhoneNavLabel"></span><?php echo nbIcon('chevron-down', 16); ?></button>
        <div class="settings-layout">
        <div class="settings-panels">

            <?php if ($isAdminUser): ?>
            <!-- Branding Panel -->
            <div class="settings-panel active" id="settingsPanel-branding">
                <h2><?php echo t('settings.branding'); ?></h2>
                <p class="settings-description"><?php echo t('settings.branding_desc'); ?></p>
                <form id="brandingForm" class="settings-form">
                    <fieldset class="settings-section settings-section--branding-main">
                        <legend><?php echo t('settings.site_identity'); ?></legend>
                        <div class="branding-main-grid">
                            <div class="branding-main-column branding-main-column--identity">
                                <div class="branding-identity-grid">
                                    <div class="form-group">
                                        <label for="settingsName"><?php echo t('settings.site_name'); ?></label>
                                        <small class="form-hint branding-site-name-hint"><?php echo t('settings.site_name_hint'); ?></small>
                                        <input type="text" id="settingsName" value="" placeholder="<?php echo t('settings.site_name_placeholder'); ?>" maxlength="100">
                                    </div>
                                    <div class="form-group">
                                        <label for="settingsFavicon"><?php echo t('settings.favicon'); ?></label>
                                        <small class="form-hint branding-favicon-hint"><?php echo t('settings.favicon_hint'); ?></small>
                                        <div class="logo-preview-group">
                                            <div class="logo-preview" id="faviconPreview">
                                                <img src="<?php echo htmlspecialchars(nibblyAssetUrl($_dashFavicon)); ?>" alt="<?php echo t('settings.favicon'); ?>" id="faviconPreviewImg">
                                            </div>
                                            <div class="logo-controls">
                                                <div class="logo-path-input">
                                                    <span class="input-with-clear">
                                                        <input type="text" id="settingsFavicon" value="<?php echo htmlspecialchars($_dashFavicon); ?>" placeholder="<?php echo htmlspecialchars($_defaultFavicon); ?>">
                                                        <button type="button" class="input-clear-btn" data-clear-target="settingsFavicon" aria-label="<?php echo t('btn.clear'); ?>" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12"/></svg></button>
                                                    </span>
                                                    <button type="button" class="btn btn-secondary btn-sm" id="browseFaviconBtn"><?php echo t('btn.browse'); ?></button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="form-group">
                                        <label for="settingsFaviconPng"><?php echo t('settings.favicon_png'); ?></label>
                                        <small class="form-hint branding-favicon-hint"><?php echo t('settings.favicon_png_hint'); ?></small>
                                        <div class="logo-preview-group">
                                            <div class="logo-preview" id="faviconPngPreview">
                                                <img src="" alt="<?php echo t('settings.favicon_png'); ?>" id="faviconPngPreviewImg">
                                            </div>
                                            <div class="logo-controls">
                                                <div class="logo-path-input">
                                                    <span class="input-with-clear">
                                                        <input type="text" id="settingsFaviconPng" value="<?php echo htmlspecialchars($siteSettings['favicon_png'] ?? ''); ?>" placeholder="/assets/images/favicon.png">
                                                        <button type="button" class="input-clear-btn" data-clear-target="settingsFaviconPng" aria-label="<?php echo t('btn.clear'); ?>" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12"/></svg></button>
                                                    </span>
                                                    <button type="button" class="btn btn-secondary btn-sm" id="browseFaviconPngBtn"><?php echo t('btn.browse'); ?></button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="branding-main-column branding-main-column--public">
                                <div class="frontend-logos-block">
                                    <h4 class="frontend-logos-block__title"><?php echo t('settings.frontend_logos'); ?></h4>
                                    <small class="form-hint frontend-logos-block__hint"><?php echo t('settings.frontend_logos_hint'); ?></small>
                                    <div class="form-group-row">
                                        <div class="form-group">
                                            <label for="settingsLogo"><?php echo t('settings.logo_light'); ?></label>
                                            <div class="logo-preview-group">
                                                <div class="logo-preview" id="logoPreview">
                                                    <img src="" alt="<?php echo t('settings.logo_light'); ?>" id="logoPreviewImg">
                                                </div>
                                                <div class="logo-controls">
                                                    <div class="logo-path-input">
                                                        <span class="input-with-clear">
                                                            <input type="text" id="settingsLogo" value="" placeholder="/assets/images/logo.png">
                                                            <button type="button" class="input-clear-btn" data-clear-target="settingsLogo" aria-label="<?php echo t('btn.clear'); ?>" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12"/></svg></button>
                                                        </span>
                                                        <button type="button" class="btn btn-secondary btn-sm" id="browseLogoBtn"><?php echo t('btn.browse'); ?></button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="form-group">
                                            <label for="settingsLogoDark"><?php echo t('settings.logo_dark'); ?></label>
                                            <div class="logo-preview-group">
                                                <div class="logo-preview logo-preview--dark" id="logoDarkPreview">
                                                    <img src="" alt="<?php echo t('settings.logo_dark'); ?>" id="logoDarkPreviewImg">
                                                </div>
                                                <div class="logo-controls">
                                                    <div class="logo-path-input">
                                                        <span class="input-with-clear">
                                                            <input type="text" id="settingsLogoDark" value="" placeholder="/assets/images/logo-dark.png">
                                                            <button type="button" class="input-clear-btn" data-clear-target="settingsLogoDark" aria-label="<?php echo t('btn.clear'); ?>" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12"/></svg></button>
                                                        </span>
                                                        <button type="button" class="btn btn-secondary btn-sm" id="browseLogoDarkBtn"><?php echo t('btn.browse'); ?></button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="form-group" id="logoDisplayGroup">
                                    <label id="settingsLogoDisplayLabel"><?php echo t('settings.header_display'); ?></label>
                                    <small class="form-hint"><?php echo t('settings.header_display_hint'); ?></small>
                                    <div class="segmented" role="radiogroup" aria-labelledby="settingsLogoDisplayLabel">
                                        <label><input type="radio" name="settingsLogoDisplay" value="favicon"><span><?php echo t('settings.logo_display_favicon'); ?></span></label>
                                        <label><input type="radio" name="settingsLogoDisplay" value="text"><span><?php echo t('settings.logo_display_text'); ?></span></label>
                                        <label><input type="radio" name="settingsLogoDisplay" value="both" checked><span><?php echo t('settings.logo_display_both'); ?></span></label>
                                    </div>
                                </div>
                                <div class="form-group" id="logoSizeGroup">
                                    <label id="settingsLogoSizeLabel"><?php echo t('settings.logo_size'); ?></label>
                                    <small class="form-hint"><?php echo t('settings.logo_size_hint'); ?></small>
                                    <div class="segmented" role="radiogroup" aria-labelledby="settingsLogoSizeLabel">
                                        <label><input type="radio" name="settingsLogoSize" value="small"><span><?php echo t('settings.logo_size_small'); ?></span></label>
                                        <label><input type="radio" name="settingsLogoSize" value="medium" checked><span><?php echo t('settings.logo_size_medium'); ?></span></label>
                                        <label><input type="radio" name="settingsLogoSize" value="large"><span><?php echo t('settings.logo_size_large'); ?></span></label>
                                    </div>
                                </div>
                                <div class="form-group">
                                    <label for="settingsDefaultOgImage"><?php echo t('settings.default_og_image'); ?></label>
                                    <small class="form-hint"><?php echo t('settings.default_og_image_hint'); ?></small>
                                    <div class="logo-preview-group logo-preview-group--with-hint">
                                        <div class="logo-preview logo-preview--wide" id="defaultOgPreview">
                                            <img src="" alt="<?php echo t('settings.default_og_image'); ?>" id="defaultOgPreviewImg">
                                        </div>
                                        <div class="logo-controls">
                                            <div class="logo-path-input">
                                                <span class="input-with-clear">
                                                    <input type="text" id="settingsDefaultOgImage" value="" placeholder="/assets/images/og-image.jpg">
                                                    <button type="button" class="input-clear-btn" data-clear-target="settingsDefaultOgImage" aria-label="<?php echo t('btn.clear'); ?>" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12"/></svg></button>
                                                </span>
                                                <button type="button" class="btn btn-secondary btn-sm" id="browseDefaultOgBtn"><?php echo t('btn.browse'); ?></button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </fieldset>
                    <fieldset class="settings-section">
                        <legend><?php echo t('settings.search_engines'); ?></legend>
                        <div class="form-group">
                            <label class="toggle-label">
                                <span><?php echo t('settings.noindex_site'); ?></span>
                                <div class="toggle-switch">
                                    <input type="checkbox" id="settingsNoindexSite">
                                    <span class="toggle-slider"></span>
                                </div>
                            </label>
                            <small class="form-hint"><?php echo t('settings.noindex_site_hint'); ?></small>
                        </div>
                        <div class="form-group">
                            <label for="settingsSiteUrl"><?php echo t('settings.site_url'); ?></label>
                            <small class="form-hint"><?php echo t('settings.site_url_hint'); ?></small>
                            <input type="text" id="settingsSiteUrl" value="" placeholder="https://www.example.com">
                        </div>
                    </fieldset>
                    <fieldset class="settings-section">
                        <legend><?php echo t('settings.admin_interface'); ?></legend>
                        <div class="form-group">
                            <label for="settingsAdminLogo"><?php echo t('settings.admin_logo'); ?></label>
                            <small class="form-hint branding-favicon-hint"><?php echo t('settings.admin_logo_hint'); ?></small>
                            <div class="logo-preview-group">
                                <div class="logo-preview" id="adminLogoPreview">
                                    <img src="" alt="<?php echo t('settings.admin_logo'); ?>" id="adminLogoPreviewImg">
                                </div>
                                <div class="logo-controls">
                                    <div class="logo-path-input">
                                        <span class="input-with-clear">
                                            <input type="text" id="settingsAdminLogo" value="" placeholder="/assets/images/admin-logo.svg">
                                            <button type="button" class="input-clear-btn" data-clear-target="settingsAdminLogo" aria-label="<?php echo t('btn.clear'); ?>" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12"/></svg></button>
                                        </span>
                                        <button type="button" class="btn btn-secondary btn-sm" id="browseAdminLogoBtn"><?php echo t('btn.browse'); ?></button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="form-group">
                            <label class="toggle-label">
                                <span><?php echo t('settings.show_branding'); ?></span>
                                <div class="toggle-switch">
                                    <input type="checkbox" id="settingsShowBranding" checked>
                                    <span class="toggle-slider"></span>
                                </div>
                            </label>
                            <small class="form-hint"><?php echo t('settings.branding_hint'); ?></small>
                        </div>
                    </fieldset>
                    <div class="settings-actions branding-form-actions">
                        <button type="button" class="btn btn-secondary" id="resetBrandingBtn">&#x21BA; <?php echo t('settings.reset_branding'); ?></button>
                        <button type="submit" class="btn btn-primary" id="saveBrandingBtn"><?php echo t('settings.save_branding'); ?></button>
                    </div>
                </form>
            </div>

            <!-- Theme Panel -->
            <div class="settings-panel" id="settingsPanel-theme">
                <h2><?php echo t('settings.theme'); ?></h2>
                <p class="settings-description"><?php echo t('settings.theme_desc'); ?></p>
                <form id="themeForm" class="settings-form">
                    <fieldset class="settings-section">
                        <legend><?php echo t('settings.appearance'); ?></legend>

                        <div class="form-group">
                            <label id="settingsThemePresetLabel"><?php echo t('settings.theme_preset'); ?></label>
                            <div class="preset-grid" role="radiogroup" aria-labelledby="settingsThemePresetLabel">
                                <?php foreach (NIBBLY_THEME_PRESETS as $_preset): ?>
                                <button type="button" class="preset-card" role="radio" aria-checked="false" data-preset="<?php echo $_preset; ?>">
                                    <span class="preset-card__preview" aria-hidden="true"><span class="preset-card__stage"><span></span><span></span><span></span></span></span>
                                    <span class="preset-card__name"><?php echo t('settings.preset_' . $_preset); ?></span>
                                    <span class="preset-card__desc"><?php echo t('settings.preset_' . $_preset . '_desc'); ?></span>
                                </button>
                                <?php endforeach; ?>
                            </div>
                            <input type="hidden" id="settingsThemePreset" value="<?php echo NIBBLY_THEME_DEFAULT_PRESET; ?>">
                            <small class="form-hint"><?php echo t('settings.theme_preset_hint'); ?></small>
                        </div>

                        <div class="form-group">
                            <label id="settingsAdminThemeLabel"><?php echo t('settings.theme_mode'); ?></label>
                            <div class="theme-selector" role="radiogroup" aria-labelledby="settingsAdminThemeLabel">
                                <button type="button" class="theme-option selected" data-theme="light">
                                    <span class="theme-swatch theme-swatch--light"></span>
                                    <span><?php echo t('settings.theme_light'); ?></span>
                                </button>
                                <button type="button" class="theme-option" data-theme="dark">
                                    <span class="theme-swatch theme-swatch--dark"></span>
                                    <span><?php echo t('settings.theme_dark'); ?></span>
                                </button>
                                <button type="button" class="theme-option" data-theme="system">
                                    <span class="theme-swatch theme-swatch--system"></span>
                                    <span><?php echo t('settings.theme_system'); ?></span>
                                </button>
                            </div>
                            <input type="hidden" id="settingsAdminTheme" value="light">
                        </div>

                        <div class="form-group">
                            <label for="settingsPrimaryColor"><?php echo t('settings.base_color'); ?></label>
                            <div class="color-input-group">
                                <input type="color" id="settingsPrimaryColorPicker" value="#3858e9" class="color-picker">
                                <input type="text" id="settingsPrimaryColor" value="#3858e9" pattern="^#[0-9a-fA-F]{6}$" maxlength="7" class="color-hex-input">
                            </div>
                            <small class="form-hint"><?php echo t('settings.base_color_hint'); ?></small>
                            <small class="theme-contrast-feedback" data-contrast-for="primaryColor"></small>
                        </div>

                        <div class="form-group">
                            <label for="settingsFont"><?php echo t('settings.font'); ?></label>
                            <select id="settingsFont" class="access-select">
                                <option value="system"><?php echo t('settings.font_system'); ?></option>
                                <option value="inter"><?php echo t('settings.font_inter'); ?></option>
                                <option value="plex"><?php echo t('settings.font_plex'); ?></option>
                                <option value="atkinson"><?php echo t('settings.font_atkinson'); ?></option>
                                <option value="public"><?php echo t('settings.font_public'); ?></option>
                                <option value="geist-mono"><?php echo t('settings.font_geist_mono'); ?></option>
                            </select>
                            <small class="form-hint"><?php echo t('settings.font_hint'); ?></small>
                        </div>

                        <div class="form-group">
                            <label id="settingsDensityLabel"><?php echo t('settings.density'); ?></label>
                            <div class="segmented" role="radiogroup" aria-labelledby="settingsDensityLabel">
                                <label><input type="radio" name="settingsDensity" value="auto" checked><span><?php echo t('settings.density_auto'); ?></span></label>
                                <label><input type="radio" name="settingsDensity" value="compact"><span><?php echo t('settings.density_compact'); ?></span></label>
                                <label><input type="radio" name="settingsDensity" value="comfortable"><span><?php echo t('settings.density_comfortable'); ?></span></label>
                            </div>
                            <small class="form-hint"><?php echo t('settings.density_hint'); ?></small>
                        </div>

                        <div class="form-group">
                            <label id="settingsFontSizeLabel"><?php echo t('settings.font_size'); ?></label>
                            <div class="segmented" role="radiogroup" aria-labelledby="settingsFontSizeLabel">
                                <label><input type="radio" name="settingsFontSize" value="small"><span><?php echo t('settings.font_size_small'); ?></span></label>
                                <label><input type="radio" name="settingsFontSize" value="default" checked><span><?php echo t('settings.font_size_default'); ?></span></label>
                                <label><input type="radio" name="settingsFontSize" value="large"><span><?php echo t('settings.font_size_large'); ?></span></label>
                            </div>
                            <small class="form-hint"><?php echo t('settings.font_size_hint'); ?></small>
                        </div>

                        <div class="form-group">
                            <label for="settingsContentWidth"><?php echo t('settings.content_width'); ?></label>
                            <div class="theme-content-width">
                                <input type="number" id="settingsContentWidth" min="<?php echo NIBBLY_CONTENT_WIDTH_MIN; ?>" max="<?php echo NIBBLY_CONTENT_WIDTH_MAX; ?>" required aria-describedby="settingsContentWidthHint">
                                <label><input type="checkbox" id="settingsContentWidthFull"> <?php echo t('option.full_width'); ?></label>
                            </div>
                            <small class="form-hint" id="settingsContentWidthHint"><?php echo t('settings.content_width_hint'); ?></small>
                        </div>
                    </fieldset>

                    <details class="settings-advanced" id="themeAdvanced">
                        <summary><?php echo t('settings.advanced'); ?></summary>
                        <div class="settings-advanced__grid">
                        <div class="settings-advanced__colors">

                        <div class="form-group">
                            <label for="settingsAccentColor"><?php echo t('settings.accent_color'); ?></label>
                            <div class="color-input-group" data-auto-field="accentColor">
                                <input type="color" id="settingsAccentColorPicker" value="#3858e9" class="color-picker">
                                <input type="text" id="settingsAccentColor" value="#3858e9" pattern="^#[0-9a-fA-F]{6}$" maxlength="7" class="color-hex-input">
                                <span class="auto-badge" data-auto-for="accentColor" hidden><?php echo t('settings.auto_badge'); ?></span>
                                <button type="button" class="auto-reset-btn" data-auto-reset="accentColor" title="<?php echo htmlspecialchars(t('settings.reset_to_auto')); ?>" aria-label="<?php echo htmlspecialchars(t('settings.reset_to_auto')); ?>">&#x21BA;</button>
                            </div>
                            <small class="form-hint"><?php echo t('settings.accent_color_hint'); ?></small>
                            <small class="theme-contrast-feedback" data-contrast-for="accentColor"></small>
                        </div>

                        <div class="form-group">
                            <label for="settingsSidebarBg"><?php echo t('settings.sidebar_bg_light'); ?></label>
                            <div class="color-input-group" data-auto-field="sidebarBg">
                                <input type="color" id="settingsSidebarBgPicker" value="#e4ecfd" class="color-picker">
                                <input type="text" id="settingsSidebarBg" value="#e4ecfd" pattern="^#[0-9a-fA-F]{6}$" maxlength="7" class="color-hex-input">
                                <span class="auto-badge" data-auto-for="sidebarBg" hidden><?php echo t('settings.auto_badge'); ?></span>
                                <button type="button" class="auto-reset-btn" data-auto-reset="sidebarBg" title="<?php echo htmlspecialchars(t('settings.reset_to_auto')); ?>" aria-label="<?php echo htmlspecialchars(t('settings.reset_to_auto')); ?>">&#x21BA;</button>
                            </div>
                            <small class="form-hint"><?php echo t('settings.sidebar_bg_hint'); ?></small>
                            <small class="theme-contrast-feedback" data-contrast-for="sidebarBg"></small>
                        </div>

                        <div class="form-group">
                            <label for="settingsDarkSidebarBg"><?php echo t('settings.sidebar_bg_dark'); ?></label>
                            <div class="color-input-group" data-auto-field="darkSidebarBg">
                                <input type="color" id="settingsDarkSidebarBgPicker" value="#0e1420" class="color-picker">
                                <input type="text" id="settingsDarkSidebarBg" value="#0e1420" pattern="^#[0-9a-fA-F]{6}$" maxlength="7" class="color-hex-input">
                                <span class="auto-badge" data-auto-for="darkSidebarBg" hidden><?php echo t('settings.auto_badge'); ?></span>
                                <button type="button" class="auto-reset-btn" data-auto-reset="darkSidebarBg" title="<?php echo htmlspecialchars(t('settings.reset_to_auto')); ?>" aria-label="<?php echo htmlspecialchars(t('settings.reset_to_auto')); ?>">&#x21BA;</button>
                            </div>
                            <small class="theme-contrast-feedback" data-contrast-for="darkSidebarBg"></small>
                        </div>

                        <?php foreach ([['dangerColor', '#dc2626', 'danger_color'], ['warningColor', '#d97706', 'warning_color'], ['successColor', '#3858e9', 'success_color']] as [$_semField, $_semDefault, $_semLabel]): $_semId = 'settings' . ucfirst($_semField); ?>
                        <div class="form-group">
                            <label for="<?php echo $_semId; ?>"><?php echo t('settings.' . $_semLabel); ?></label>
                            <div class="color-input-group" data-auto-field="<?php echo $_semField; ?>">
                                <input type="color" id="<?php echo $_semId; ?>Picker" value="<?php echo $_semDefault; ?>" class="color-picker">
                                <input type="text" id="<?php echo $_semId; ?>" value="<?php echo $_semDefault; ?>" pattern="^#[0-9a-fA-F]{6}$" maxlength="7" class="color-hex-input">
                                <span class="auto-badge" data-auto-for="<?php echo $_semField; ?>" hidden><?php echo t('settings.auto_badge'); ?></span>
                                <button type="button" class="auto-reset-btn" data-auto-reset="<?php echo $_semField; ?>" title="<?php echo htmlspecialchars(t('settings.reset_to_auto')); ?>" aria-label="<?php echo htmlspecialchars(t('settings.reset_to_auto')); ?>">&#x21BA;</button>
                            </div>
                            <?php if ($_semField === 'dangerColor'): ?><small class="form-hint"><?php echo t('settings.semantic_colors_hint'); ?></small><?php endif; ?>
                            <small class="theme-contrast-feedback" data-contrast-for="<?php echo $_semField; ?>"></small>
                        </div>
                        <?php endforeach; ?>

                        </div>
                        <div class="settings-advanced__buttons">

                        <div class="form-group">
                            <label for="settingsButtonRadius"><?php echo t('settings.button_radius'); ?></label>
                            <div class="range-input-group">
                                <input type="range" id="settingsButtonRadius" min="0" max="24" value="6" class="range-input">
                                <span class="range-value" id="settingsButtonRadiusValue">6px</span>
                            </div>
                            <small class="form-hint"><?php echo t('settings.button_radius_hint'); ?></small>
                        </div>

                        <div class="form-group">
                            <label class="toggle-label">
                                <span><?php echo t('settings.button_glow'); ?></span>
                                <div class="toggle-switch">
                                    <input type="checkbox" id="settingsButtonGlow" checked>
                                    <span class="toggle-slider"></span>
                                </div>
                            </label>
                            <small class="form-hint"><?php echo t('settings.button_glow_hint'); ?></small>
                        </div>

                        <div class="form-group">
                            <label><?php echo t('settings.button_style'); ?></label>
                            <div class="btn-style-preview" id="btnStylePreview">
                                <button type="button" class="btn-preview-primary" id="previewBtnPrimary"><?php echo t('settings.preview_primary'); ?></button>
                                <button type="button" class="btn-preview-secondary" id="previewBtnSecondary"><?php echo t('settings.preview_secondary'); ?></button>
                            </div>
                        </div>

                        </div>
                        </div>
                    </details>

                    <fieldset class="settings-section settings-section--compact">
                        <legend><?php echo t('settings.list_pagination'); ?></legend>
                        <p class="settings-description settings-description--compact"><?php echo t('settings.list_pagination_desc'); ?></p>
                        <div class="form-group-row form-group-row--pagination">
                            <div class="form-group">
                                <label for="settingsItemsPerPage"><?php echo t('settings.items_per_page'); ?></label>
                                <input type="number" id="settingsItemsPerPage" min="10" max="500" step="5" value="50" inputmode="numeric">
                                <small class="form-hint"><?php echo t('settings.items_per_page_hint'); ?></small>
                            </div>
                            <div class="form-group">
                                <label for="settingsIconItemsPerPage"><?php echo t('settings.icon_items_per_page'); ?></label>
                                <input type="number" id="settingsIconItemsPerPage" min="10" max="500" step="5" value="50" inputmode="numeric">
                                <small class="form-hint"><?php echo t('settings.icon_items_per_page_hint'); ?></small>
                            </div>
                            <div class="form-group">
                                <label for="settingsMediaItemsPerPage"><?php echo t('settings.media_items_per_page'); ?></label>
                                <input type="number" id="settingsMediaItemsPerPage" min="10" max="500" step="5" value="25" inputmode="numeric">
                                <small class="form-hint"><?php echo t('settings.media_items_per_page_hint'); ?></small>
                            </div>
                        </div>
                    </fieldset>
                    <fieldset class="settings-section settings-section--compact">
                        <legend><?php echo t('settings.list_thumbnails'); ?></legend>
                        <p class="settings-description settings-description--compact"><?php echo t('settings.list_thumbnails_desc'); ?></p>
                        <div class="nb-list-thumbnail-settings">
                            <?php foreach (['pages', 'news', 'events', 'people'] as $_thumbnailKind): ?>
                            <label class="toggle-label">
                                <span><?php echo t('settings.list_thumbnails_' . $_thumbnailKind); ?></span>
                                <div class="toggle-switch"><input type="checkbox" id="settingsThumbnails-<?php echo $_thumbnailKind; ?>" checked><span class="toggle-slider"></span></div>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                    <div class="settings-actions theme-form-actions">
                        <button type="button" class="btn btn-secondary" id="resetThemeBtn">&#x21BA; <?php echo t('settings.reset_colors'); ?></button>
                        <button type="submit" class="btn btn-primary" id="saveThemeBtn"><?php echo t('settings.save_theme'); ?></button>
                    </div>
                </form>
            </div>

            <!-- Language Panel -->
            <div class="settings-panel" id="settingsPanel-language">
                <h2><?php echo t('settings.language'); ?></h2>
                <p class="settings-description"><?php echo t('settings.admin_language_hint'); ?></p>
                <form id="languageForm" class="settings-form">
                    <div class="form-group">
                        <label for="settingsAdminLanguage"><?php echo t('settings.admin_language'); ?></label>
                        <select id="settingsAdminLanguage" class="topbar-select" style="width: auto; min-width: 200px;">
                            <option value=""><?php echo t('settings.admin_language_default', ['lang' => (isset($SITE_LANGUAGES[SITE_LANG_DEFAULT]) ? $SITE_LANGUAGES[SITE_LANG_DEFAULT] : SITE_LANG_DEFAULT)]); ?></option>
                            <?php foreach (tAvailableLanguages() as $code => $name): ?>
                            <option value="<?php echo htmlspecialchars($code); ?>"><?php echo htmlspecialchars($name); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="settingsAiLabelArtwork"><?php echo t('settings.ai_label_artwork'); ?></label>
                        <select id="settingsAiLabelArtwork" class="topbar-select" style="width: auto; min-width: 200px;">
                            <option value="en"><?php echo t('settings.ai_label_artwork_en'); ?></option>
                            <option value="page"><?php echo t('settings.ai_label_artwork_page'); ?></option>
                        </select>
                        <small class="form-hint"><?php echo t('settings.ai_label_artwork_hint'); ?></small>
                    </div>
                    <div class="settings-actions">
                        <button type="submit" class="btn btn-primary" id="saveLanguageBtn"><?php echo t('settings.save_language'); ?></button>
                    </div>
                </form>

                <?php
                require_once __DIR__ . '/../includes/site-languages.php';
                $_slAll = nibblyCurrentSiteLanguages(dirname(__DIR__)) ?: $siteLanguages;
                $_slPrimary = defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en';
                ?>
                <div class="settings-form site-languages" id="siteLanguages">
                    <fieldset class="settings-section">
                        <legend><?php echo t('languages.title'); ?></legend>
                        <p class="form-hint site-languages__intro"><?php echo t('languages.intro'); ?></p>
                        <ol class="site-lang-list" id="siteLangList">
                            <?php foreach ($_slAll as $_slCode => $_slName): ?>
                            <li class="site-lang-item" data-code="<?php echo htmlspecialchars($_slCode); ?>">
                                <span class="site-lang-item__name"><?php echo htmlspecialchars($_slName); ?></span>
                                <code class="site-lang-item__path"><?php echo $_slCode === $_slPrimary ? '/' : '/' . htmlspecialchars($_slCode) . '/'; ?></code>
                                <?php if ($_slCode === $_slPrimary): ?><span class="site-lang-item__badge"><?php echo t('languages.primary'); ?></span><?php endif; ?>
                                <span class="site-lang-item__actions">
                                    <button type="button" class="btn-icon" data-site-lang-move="up" title="<?php echo htmlspecialchars(t('languages.move_up')); ?>" aria-label="<?php echo htmlspecialchars(t('languages.move_up') . ': ' . $_slName); ?>"><?php echo nbIcon('chevron-up', 14, '2'); ?></button>
                                    <button type="button" class="btn-icon" data-site-lang-move="down" title="<?php echo htmlspecialchars(t('languages.move_down')); ?>" aria-label="<?php echo htmlspecialchars(t('languages.move_down') . ': ' . $_slName); ?>"><?php echo nbIcon('chevron-down', 14, '2'); ?></button>
                                </span>
                            </li>
                            <?php endforeach; ?>
                        </ol>
                        <div class="settings-actions">
                            <button type="button" class="btn btn-secondary" id="saveSiteLangOrderBtn" disabled><?php echo t('languages.save_order'); ?></button>
                        </div>
                    </fieldset>

                    <fieldset class="settings-section">
                        <legend><?php echo t('languages.add_title'); ?></legend>
                        <div class="form-row-inline">
                            <div class="form-group">
                                <label for="newSiteLang"><?php echo t('languages.new'); ?></label>
                                <select id="newSiteLang" class="topbar-select">
                                    <?php foreach (nibblySiteLanguageCatalog() as $_slCode => $_slName): if (isset($_slAll[$_slCode])) continue; ?>
                                    <option value="<?php echo htmlspecialchars($_slCode); ?>"><?php echo htmlspecialchars($_slName); ?> (<?php echo htmlspecialchars($_slCode); ?>)</option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="newSiteLangFrom"><?php echo t('languages.copy_from'); ?></label>
                                <select id="newSiteLangFrom" class="topbar-select">
                                    <?php foreach ($_slAll as $_slCode => $_slName): ?>
                                    <option value="<?php echo htmlspecialchars($_slCode); ?>"<?php echo $_slCode === $_slPrimary ? ' selected' : ''; ?>><?php echo htmlspecialchars($_slName); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <small class="form-hint"><?php echo t('languages.add_hint'); ?></small>
                        <div class="settings-actions">
                            <button type="button" class="btn btn-primary" id="addSiteLangBtn"><?php echo t('languages.add'); ?></button>
                        </div>
                    </fieldset>
                </div>
            </div>

            <!-- Login Panel -->
            <div class="settings-panel" id="settingsPanel-login">
                <h2><?php echo t('settings.login'); ?></h2>
                <p class="settings-description"><?php echo t('settings.frontend_login_redirect_hint'); ?></p>
                <form id="loginForm" class="settings-form">
                    <div class="form-group">
                        <span class="form-group-label" id="frontendLoginRedirectLabel"><?php echo t('settings.frontend_login_redirect'); ?></span>
                        <div class="segmented" role="radiogroup" aria-labelledby="frontendLoginRedirectLabel">
                            <label>
                                <input type="radio" name="frontendLoginRedirect" value="auto" id="frontendLoginRedirectAuto"><span><?php echo t('settings.frontend_login_redirect_auto'); ?></span>
                            </label>
                            <label>
                                <input type="radio" name="frontendLoginRedirect" value="dashboard" id="frontendLoginRedirectDashboard"><span><?php echo t('settings.frontend_login_redirect_dashboard'); ?></span>
                            </label>
                        </div>
                    </div>
                    <fieldset class="settings-section settings-section--compact settings-section--visual">
                        <legend><?php echo t('settings.login_visual'); ?></legend>
                        <div class="settings-visual-grid">
                            <div class="form-group">
                                <label for="loginBrandAsset"><?php echo t('settings.visual_brand_asset'); ?></label>
                                <select id="loginBrandAsset" class="topbar-select access-select">
                                    <option value="none"><?php echo t('settings.visual_brand_none'); ?></option>
                                    <option value="favicon"><?php echo t('settings.visual_brand_favicon'); ?></option>
                                    <option value="logo"><?php echo t('settings.visual_brand_logo'); ?></option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="loginImageLayout"><?php echo t('settings.visual_image_layout'); ?></label>
                                <select id="loginImageLayout" class="topbar-select access-select">
                                    <option value="none"><?php echo t('settings.visual_image_none'); ?></option>
                                    <option value="left"><?php echo t('settings.visual_image_left'); ?></option>
                                    <option value="right"><?php echo t('settings.visual_image_right'); ?></option>
                                    <option value="background"><?php echo t('settings.visual_image_background'); ?></option>
                                </select>
                            </div>
                            <div class="form-group visual-overlay-color-group" id="loginOverlayColorGroup" hidden>
                                <label for="loginOverlayColor"><?php echo t('settings.visual_overlay_color'); ?></label>
                                <div class="visual-color-opacity-row">
                                    <input type="color" id="loginOverlayColor" value="#ffffff">
                                    <div class="range-input-group visual-opacity-control">
                                        <input type="range" id="loginOverlayOpacity" class="range-input" min="0" max="100" value="86">
                                        <span class="range-value" id="loginOverlayOpacityValue">86%</span>
                                    </div>
                                </div>
                                <small class="form-hint"><?php echo t('settings.visual_overlay_color_hint'); ?></small>
                            </div>
                            <div class="form-group">
                                <label for="loginBoxStyle"><?php echo t('settings.visual_login_box'); ?></label>
                                <select id="loginBoxStyle" class="topbar-select access-select">
                                    <option value="card"><?php echo t('settings.visual_login_box_card'); ?></option>
                                    <option value="plain"><?php echo t('settings.visual_login_box_plain'); ?></option>
                                </select>
                            </div>
                            <div class="form-group visual-box-color-group" id="loginBoxColorGroup">
                                <label for="loginBoxColor"><?php echo t('settings.visual_box_color'); ?></label>
                                <div class="color-input-group">
                                    <input type="color" id="loginBoxColorPicker" value="#ffffff" class="color-picker">
                                    <input type="text" id="loginBoxColor" value="#ffffff" class="color-hex-input" maxlength="7" pattern="#[0-9a-fA-F]{6}">
                                </div>
                                <small class="form-hint"><?php echo t('settings.visual_box_color_hint'); ?></small>
                            </div>
                            <div class="form-group visual-box-color-group">
                                <label for="loginBoxTextColor"><?php echo t('settings.visual_box_text_color'); ?></label>
                                <div class="color-input-group">
                                    <input type="color" id="loginBoxTextColorPicker" value="#111827" class="color-picker">
                                    <input type="text" id="loginBoxTextColor" value="#111827" class="color-hex-input" maxlength="7" pattern="#[0-9a-fA-F]{6}">
                                </div>
                                <small class="form-hint"><?php echo t('settings.visual_box_text_color_hint'); ?></small>
                            </div>
                            <div class="form-group access-wide">
                                <label for="loginImage"><?php echo t('settings.visual_image'); ?></label>
                                <div class="logo-path-input">
                                    <span class="input-with-clear">
                                        <input type="text" id="loginImage" placeholder="/assets/images/login.jpg">
                                        <button type="button" class="input-clear-btn" data-clear-target="loginImage" aria-label="<?php echo t('btn.clear'); ?>" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12"/></svg></button>
                                    </span>
                                    <button type="button" class="btn btn-secondary btn-sm" id="browseLoginImageBtn"><?php echo t('btn.browse'); ?></button>
                                </div>
                                <small class="form-hint"><?php echo t('settings.visual_image_hint'); ?></small>
                            </div>
                        </div>
                    </fieldset>
                    <div class="settings-actions">
                        <button type="submit" class="btn btn-primary" id="saveLoginBtn"><?php echo t('settings.save_login'); ?></button>
                    </div>
                </form>
            </div>

            <!-- Access Panel -->
            <div class="settings-panel" id="settingsPanel-access">
                <h2><?php echo t('settings.access'); ?></h2>
                <p class="settings-description"><?php echo t('settings.access_desc'); ?></p>
                <form id="accessForm" class="settings-form">
                    <fieldset class="settings-section settings-section--compact settings-section--maintenance">
                        <legend><?php echo t('settings.maintenance'); ?></legend>
                        <div class="access-maintenance-grid">
                        <div class="form-group access-toggle-row">
                            <label class="toggle-label">
                                <span><?php echo t('settings.maintenance_enabled'); ?></span>
                                <div class="toggle-switch">
                                    <input type="checkbox" id="maintenanceEnabled">
                                    <span class="toggle-slider"></span>
                                </div>
                            </label>
                        </div>
                        <div class="form-group">
                            <label for="maintenanceMode"><?php echo t('settings.maintenance_mode'); ?></label>
                            <select id="maintenanceMode" class="topbar-select access-select">
                                <option value="maintenance"><?php echo t('settings.maintenance_mode_maintenance'); ?></option>
                                <option value="offline"><?php echo t('settings.maintenance_mode_offline'); ?></option>
                                <option value="launch"><?php echo t('settings.maintenance_mode_launch'); ?></option>
                            </select>
                        </div>
                        <div class="form-group access-wide">
                            <label for="maintenanceTitle"><?php echo t('settings.maintenance_title'); ?></label>
                            <input type="text" id="maintenanceTitle" maxlength="160">
                        </div>
                        <div class="form-group access-wide">
                            <label for="maintenanceText"><?php echo t('settings.maintenance_text'); ?></label>
                            <textarea id="maintenanceText" rows="3"></textarea>
                        </div>
                            <div class="form-group">
                                <label for="maintenanceUntil"><?php echo t('settings.maintenance_until'); ?></label>
                                <input type="datetime-local" id="maintenanceUntil">
                            </div>
                            <div class="form-group access-toggle-row access-toggle-row--inline">
                                <label class="toggle-label">
                                    <span><?php echo t('settings.maintenance_countdown'); ?></span>
                                    <div class="toggle-switch">
                                        <input type="checkbox" id="maintenanceCountdown">
                                        <span class="toggle-slider"></span>
                                    </div>
                                </label>
                            </div>
                            <div class="form-group">
                                <label for="maintenanceImageLayout"><?php echo t('settings.visual_image_layout'); ?></label>
                                <select id="maintenanceImageLayout" class="topbar-select access-select">
                                    <option value="none"><?php echo t('settings.visual_image_none'); ?></option>
                                    <option value="left"><?php echo t('settings.visual_image_left'); ?></option>
                                    <option value="right"><?php echo t('settings.visual_image_right'); ?></option>
                                    <option value="background"><?php echo t('settings.visual_image_background'); ?></option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="maintenanceBrandAsset"><?php echo t('settings.visual_brand_asset'); ?></label>
                                <select id="maintenanceBrandAsset" class="topbar-select access-select">
                                    <option value="none"><?php echo t('settings.visual_brand_none'); ?></option>
                                    <option value="favicon"><?php echo t('settings.visual_brand_favicon'); ?></option>
                                    <option value="logo"><?php echo t('settings.visual_brand_logo'); ?></option>
                                </select>
                            </div>
                            <div class="form-group visual-overlay-color-group" id="maintenanceOverlayColorGroup" hidden>
                                <label for="maintenanceOverlayColor"><?php echo t('settings.visual_overlay_color'); ?></label>
                                <div class="visual-color-opacity-row">
                                    <input type="color" id="maintenanceOverlayColor" value="#ffffff">
                                    <div class="range-input-group visual-opacity-control">
                                        <input type="range" id="maintenanceOverlayOpacity" class="range-input" min="0" max="100" value="88">
                                        <span class="range-value" id="maintenanceOverlayOpacityValue">88%</span>
                                    </div>
                                </div>
                                <small class="form-hint"><?php echo t('settings.visual_overlay_color_hint'); ?></small>
                            </div>
                            <div class="form-group access-wide">
                                <label for="maintenanceImage"><?php echo t('settings.visual_image'); ?></label>
                                <div class="logo-path-input">
                                    <span class="input-with-clear">
                                        <input type="text" id="maintenanceImage" placeholder="/assets/images/maintenance.jpg">
                                        <button type="button" class="input-clear-btn" data-clear-target="maintenanceImage" aria-label="<?php echo t('btn.clear'); ?>" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12"/></svg></button>
                                    </span>
                                    <button type="button" class="btn btn-secondary btn-sm" id="browseMaintenanceImageBtn"><?php echo t('btn.browse'); ?></button>
                                </div>
                                <small class="form-hint"><?php echo t('settings.visual_image_hint'); ?></small>
                            </div>
                        </div>
                    </fieldset>
                    <fieldset class="settings-section settings-section--compact">
                        <legend><?php echo t('settings.access_bypass'); ?></legend>
                        <p class="settings-description settings-description--compact"><?php echo t('settings.access_bypass_desc'); ?></p>
                        <div class="bypass-links" id="bypassLinks"></div>
                        <div class="bypass-links__actions">
                            <button type="button" class="btn btn-secondary btn-sm" id="bypassAddBtn">+ <?php echo t('settings.access_bypass_add'); ?></button>
                        </div>
                        <template id="bypassRowTemplate">
                            <div class="bypass-row">
                                <div class="form-group bypass-row__param">
                                    <label><?php echo t('settings.access_bypass_param'); ?></label>
                                    <input type="text" class="bypass-row__param-input" placeholder="preview" maxlength="40" autocomplete="off" spellcheck="false">
                                </div>
                                <div class="form-group bypass-row__key">
                                    <label><?php echo t('settings.access_bypass_key'); ?></label>
                                    <input type="text" class="bypass-row__key-input" maxlength="120" autocomplete="off" spellcheck="false">
                                </div>
                                <button type="button" class="btn-icon bypass-row__remove" title="<?php echo htmlspecialchars(t('settings.access_bypass_remove'), ENT_QUOTES, 'UTF-8'); ?>" aria-label="<?php echo htmlspecialchars(t('settings.access_bypass_remove'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo nbIcon('trash', 16); ?></button>
                                <p class="access-bypass-link bypass-row__link"><span><?php echo t('settings.access_bypass_link'); ?></span> <code aria-live="polite"></code></p>
                            </div>
                        </template>
                    </fieldset>
                    <div class="settings-actions">
                        <button type="submit" class="btn btn-primary" id="saveAccessBtn"><?php echo t('settings.save_access'); ?></button>
                    </div>
                </form>
            </div>

            <!-- Privacy Panel -->
            <div class="settings-panel" id="settingsPanel-privacy">
                <h2><?php echo t('settings.privacy'); ?></h2>
                <p class="settings-description"><?php echo t('settings.privacy_desc'); ?></p>
                <form id="privacyForm" class="settings-form">
                    <fieldset class="settings-section settings-section--compact">
                        <legend><?php echo t('settings.privacy'); ?></legend>
                        <div class="form-group">
                            <label class="toggle-label">
                                <span><?php echo t('settings.email_obfuscation'); ?></span>
                                <div class="toggle-switch">
                                    <input type="checkbox" id="emailObfuscation">
                                    <span class="toggle-slider"></span>
                                </div>
                            </label>
                            <small class="form-hint"><?php echo t('settings.email_obfuscation_hint'); ?></small>
                        </div>
                        <div class="form-group">
                            <label class="toggle-label">
                                <span><?php echo t('settings.remember_public_theme'); ?></span>
                                <div class="toggle-switch">
                                    <input type="checkbox" id="rememberPublicTheme" checked>
                                    <span class="toggle-slider"></span>
                                </div>
                            </label>
                            <small class="form-hint"><?php echo t('settings.remember_public_theme_hint'); ?></small>
                        </div>
                        <div class="form-group">
                            <label class="toggle-label">
                                <span><?php echo t('analytics.enabled'); ?></span>
                                <span class="toggle-switch">
                                    <input type="checkbox" id="analyticsEnabled" checked>
                                    <span class="toggle-slider"></span>
                                </span>
                            </label>
                            <small class="form-hint"><?php echo t('analytics.hint'); ?></small>
                        </div>
                    </fieldset>
                    <div class="settings-actions">
                        <button type="submit" class="btn btn-primary" id="savePrivacyBtn"><?php echo t('settings.save_privacy'); ?></button>
                    </div>
                </form>
            </div>

            <!-- Email Panel -->
            <div class="settings-panel" id="settingsPanel-email">
                <h2><?php echo t('settings.email'); ?></h2>
                <p class="settings-description"><?php echo t('settings.email_desc'); ?></p>
                <form id="emailForm" class="settings-form">

                    <div class="form-group">
                        <label for="settingsEmailMethod"><?php echo t('settings.email_method'); ?></label>
                        <select id="settingsEmailMethod" class="topbar-select" style="width: auto; min-width: 200px;">
                            <option value="inactive"><?php echo t('settings.email_inactive'); ?></option>
                            <option value="smtp">SMTP</option>
                            <option value="sendmail">PHP mail() / Sendmail</option>
                        </select>
                    </div>

                    <div class="settings-hint-box" id="sendmailHint" style="display: none;">
                        <p><?php echo t('settings.sendmail_hint'); ?></p>
                    </div>

                    <div class="settings-hint-box" id="emailInactiveHint" style="display: none;">
                        <p><?php echo t('settings.email_inactive_hint'); ?></p>
                    </div>

                    <div class="form-group">
                        <label for="settingsRecipientEmail"><?php echo t('settings.recipient_email'); ?></label>
                        <input type="text" id="settingsRecipientEmail" placeholder="info@example.com, team@example.com">
                        <small class="form-hint"><?php echo t('settings.recipient_email_hint'); ?></small>
                    </div>

                    <div class="form-group">
                        <label for="settingsBccEmail"><?php echo t('settings.bcc_email'); ?></label>
                        <input type="text" id="settingsBccEmail" placeholder="archive@example.com, backup@example.com">
                        <small class="form-hint"><?php echo t('settings.bcc_email_hint'); ?></small>
                    </div>

                    <div class="form-group">
                        <label for="settingsFromEmail"><?php echo t('settings.from_email'); ?></label>
                        <input type="email" id="settingsFromEmail" placeholder="noreply@example.com">
                        <small class="form-hint"><?php echo t('settings.from_email_hint'); ?></small>
                    </div>

                    <div class="form-group">
                        <label for="settingsFromName"><?php echo t('settings.from_name'); ?></label>
                        <input type="text" id="settingsFromName" placeholder="My Website">
                    </div>

                    <div id="smtpFields" class="smtp-grid">
                        <hr class="settings-divider">
                        <h3 class="settings-subheading"><?php echo t('settings.smtp_settings'); ?></h3>

                        <div class="form-group smtp-grid__host">
                            <label for="settingsSmtpHost"><?php echo t('settings.smtp_host'); ?></label>
                            <input type="text" id="settingsSmtpHost" placeholder="mail.example.com">
                        </div>

                        <div class="form-row-inline smtp-grid__port-row">
                            <div class="form-group">
                                <label for="settingsSmtpPort"><?php echo t('settings.smtp_port'); ?></label>
                                <input type="number" id="settingsSmtpPort" value="587" min="1" max="65535">
                            </div>
                            <div class="form-group">
                                <label for="settingsSmtpEncryption"><?php echo t('settings.smtp_encryption'); ?></label>
                                <select id="settingsSmtpEncryption" class="topbar-select">
                                    <option value="tls">STARTTLS (587)</option>
                                    <option value="ssl">SSL/TLS (465)</option>
                                    <option value="none"><?php echo t('settings.smtp_encryption_none'); ?></option>
                                </select>
                            </div>
                        </div>

                        <div class="form-group smtp-grid__user">
                            <label for="settingsSmtpUsername"><?php echo t('settings.smtp_username'); ?></label>
                            <input type="text" id="settingsSmtpUsername" placeholder="user@example.com" autocomplete="off">
                        </div>

                        <div class="form-group smtp-grid__pass">
                            <label for="settingsSmtpPassword"><?php echo t('settings.smtp_password'); ?></label>
                            <input type="password" id="settingsSmtpPassword" placeholder="<?php echo t('settings.smtp_password_placeholder'); ?>" autocomplete="new-password">
                            <small class="form-hint"><?php echo t('settings.smtp_password_hint'); ?></small>
                        </div>
                    </div>

                    <div class="settings-actions settings-actions-row">
                        <div class="settings-action-buttons">
                            <button type="button" class="btn btn-secondary" id="testEmailBtn">
                                <?php echo t('settings.test_email'); ?>
                            </button>
                            <button type="submit" class="btn btn-primary" id="saveEmailBtn"><?php echo t('settings.save_email'); ?></button>
                        </div>
                        <div id="emailTestResult" class="settings-test-result" role="status" hidden></div>
                    </div>
                </form>
            </div>

            <?php if (!empty($dashboardModules['newsletter'])): ?>
            <div class="settings-panel nl nl-settings" id="settingsPanel-newsletter">
                <h2><?php echo t('newsletter.settings_title'); ?></h2>
                <div id="newsletterSettingsMount"></div>
            </div>
            <?php endif; ?>

            <!-- Forms Panel -->
            <div class="settings-panel" id="settingsPanel-forms">
                <h2><?php echo t('forms.title'); ?></h2>
                <p class="settings-description"><?php echo t('forms.desc'); ?></p>

                <div class="forms-admin-layout">
                    <aside class="forms-admin-list">
                        <div class="forms-admin-list__head">
                            <div class="form-group forms-admin-select-group">
                                <label for="formsAdminSelect"><?php echo t('forms.select_form'); ?></label>
                                <select id="formsAdminSelect" class="topbar-select"></select>
                            </div>
                            <button type="button" class="btn btn-secondary btn-sm" id="newFormBtn"><?php echo t('forms.new'); ?></button>
                        </div>
                        <p id="formsAdminMeta" class="forms-admin-meta"></p>
                    </aside>

                    <form id="formsAdminForm" class="settings-form forms-admin-editor">
                        <?php if (count($siteLanguages ?? []) > 1): ?>
                        <div class="form-group forms-text-lang">
                            <label id="formTextLangLabel"><?php echo t('forms.text_language'); ?></label>
                            <div class="segmented" role="radiogroup" aria-labelledby="formTextLangLabel">
                                <?php foreach ($siteLanguages as $_ftCode => $_ftName): ?>
                                <label><input type="radio" name="formTextLang" value="<?php echo htmlspecialchars($_ftCode); ?>"<?php if ($_ftCode === (defined('SITE_LANG_DEFAULT') ? SITE_LANG_DEFAULT : 'en')) echo ' checked'; ?>><span><?php echo htmlspecialchars($_ftName); ?></span></label>
                                <?php endforeach; ?>
                            </div>
                            <small class="form-hint"><?php echo t('forms.text_language_hint'); ?></small>
                        </div>
                        <?php endif; ?>
                        <fieldset class="settings-section">
                            <legend><?php echo t('forms.base_data'); ?></legend>
                            <div class="form-row-inline">
                                <div class="form-group">
                                    <label for="formEditorId"><?php echo t('forms.form_id'); ?></label>
                                    <input type="text" id="formEditorId" autocomplete="off">
                                    <small class="form-hint"><?php echo t('forms.form_id_hint'); ?></small>
                                </div>
                                <div class="form-group">
                                    <label for="formEditorLabel"><?php echo t('forms.label'); ?></label>
                                    <input type="text" id="formEditorLabel">
                                </div>
                            </div>
                            <div class="form-group">
                                <label for="formEditorDescription"><?php echo t('forms.description'); ?></label>
                                <textarea id="formEditorDescription" rows="3"></textarea>
                            </div>
                            <div class="forms-admin-switches">
                                <label class="checkbox-label"><input type="checkbox" id="formEditorEnabled"> <?php echo t('forms.enabled'); ?></label>
                                <label class="checkbox-label"><input type="checkbox" id="formEditorStore"> <?php echo t('forms.store'); ?></label>
                                <label class="checkbox-label"><input type="checkbox" id="formEditorEmail"> <?php echo t('forms.email'); ?></label>
                            </div>
                            <div class="form-row-inline">
                                <div class="form-group">
                                    <label for="formEditorSubject"><?php echo t('forms.subject'); ?></label>
                                    <input type="text" id="formEditorSubject" placeholder="{form}: {name}">
                                </div>
                                <div class="form-group">
                                    <label for="formEditorSuccess"><?php echo t('forms.success_text'); ?></label>
                                    <input type="text" id="formEditorSuccess">
                                </div>
                            </div>
                        </fieldset>

                        <fieldset class="settings-section">
                            <legend><?php echo t('forms.fields'); ?></legend>
                            <div class="forms-fields-toolbar">
                                <button type="button" class="btn btn-secondary btn-sm" id="addFormFieldBtn"><?php echo t('forms.add_field'); ?></button>
                            </div>
                            <div class="forms-fields-table-wrap">
                                <table class="users-table forms-fields-table">
                                    <thead>
                                        <tr>
                                            <th><?php echo t('forms.type'); ?></th>
                                            <th><?php echo t('forms.key'); ?></th>
                                            <th><?php echo t('forms.label'); ?></th>
                                            <th><?php echo t('forms.placeholder'); ?></th>
                                            <th><?php echo t('forms.width'); ?></th>
                                            <th><?php echo t('forms.required'); ?></th>
                                            <th><?php echo t('forms.options'); ?></th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody id="formFieldsBody"></tbody>
                                </table>
                            </div>
                            <small class="form-hint"><?php echo t('forms.options_hint'); ?></small>
                        </fieldset>

                        <div class="settings-actions settings-actions-row">
                            <div class="settings-action-buttons">
                                <button type="submit" class="btn btn-primary" id="saveFormBtn"><?php echo t('forms.save'); ?></button>
                            </div>
                            <div id="formsAdminResult" class="settings-test-result" role="status" hidden></div>
                        </div>
                    </form>
                </div>
            </div>

            <!-- News Panel: post URL pattern, archive paths, list size, categories -->
            <?php if (!empty($dashboardModules['news'])): ?>
            <div class="settings-panel" id="settingsPanel-news">
                <h2><?php echo t('settings.news'); ?></h2>
                <p class="settings-description"><?php echo t('settings.news_desc'); ?></p>
                <form id="newsSettingsForm" class="settings-form">
                    <fieldset class="settings-section">
                        <legend><?php echo t('settings.news_urls'); ?></legend>
                        <div class="form-group">
                            <label for="newsUrlPattern"><?php echo t('settings.news_url_pattern'); ?></label>
                            <input type="text" id="newsUrlPattern" list="newsUrlPatternPresets" autocomplete="off" spellcheck="false" placeholder="/news/{slug}">
                            <datalist id="newsUrlPatternPresets">
                                <option value="/news/{slug}"></option>
                                <option value="/blog/{slug}"></option>
                                <option value="/{yyyy}/{mm}/{dd}/{slug}"></option>
                                <option value="/{yyyy}/{mm}/{slug}"></option>
                                <option value="/blog/{yyyy}/{slug}"></option>
                            </datalist>
                            <small class="form-hint"><?php echo t('settings.news_url_pattern_hint'); ?> <code id="newsUrlPatternExample"></code></small>
                        </div>
                        <div class="form-row-inline">
                            <div class="form-group">
                                <label for="newsArchiveBase"><?php echo t('settings.news_archive_base'); ?></label>
                                <input type="text" id="newsArchiveBase" autocomplete="off" spellcheck="false" placeholder="/news">
                                <small class="form-hint"><?php echo t('settings.news_archive_base_hint'); ?></small>
                            </div>
                            <div class="form-group">
                                <label for="newsArchiveCategoryBase"><?php echo t('settings.news_archive_category_base'); ?></label>
                                <input type="text" id="newsArchiveCategoryBase" autocomplete="off" spellcheck="false" placeholder="/category">
                                <small class="form-hint"><?php echo t('settings.news_archive_category_base_hint'); ?></small>
                            </div>
                            <div class="form-group">
                                <label for="newsArchiveTag"><?php echo t('settings.news_archive_tag'); ?></label>
                                <input type="text" id="newsArchiveTag" autocomplete="off" spellcheck="false" placeholder="tag">
                            </div>
                            <div class="form-group">
                                <label for="newsArchiveYear"><?php echo t('settings.news_archive_year'); ?></label>
                                <input type="text" id="newsArchiveYear" autocomplete="off" spellcheck="false" placeholder="year">
                            </div>
                            <div class="form-group">
                                <label for="newsArchiveDecade"><?php echo t('settings.news_archive_decade'); ?></label>
                                <input type="text" id="newsArchiveDecade" autocomplete="off" spellcheck="false" placeholder="decade">
                            </div>
                        </div>
                        <small class="form-hint"><?php echo t('settings.news_archive_hint'); ?> <code id="newsArchiveExample"></code></small>
                    </fieldset>
                    <fieldset class="settings-section">
                        <legend><?php echo t('settings.news_lists'); ?></legend>
                        <div class="form-group">
                            <label for="newsTimezone"><?php echo t('settings.news_timezone'); ?></label>
                            <select id="newsTimezone">
                                <?php foreach (DateTimeZone::listIdentifiers() as $zone): ?>
                                <option value="<?php echo htmlspecialchars($zone); ?>"><?php echo htmlspecialchars($zone); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-row-inline">
                            <div class="form-group">
                                <label for="newsPerPage"><?php echo t('settings.news_per_page'); ?></label>
                                <input type="number" id="newsPerPage" min="1" max="200" step="1">
                            </div>
                            <div class="form-group">
                                <label for="newsPageParam"><?php echo t('settings.news_page_param'); ?></label>
                                <input type="text" id="newsPageParam" autocomplete="off" spellcheck="false" placeholder="page">
                                <small class="form-hint"><?php echo t('settings.news_page_param_hint'); ?></small>
                            </div>
                        </div>
                    </fieldset>
                    <fieldset class="settings-section">
                        <legend><?php echo t('settings.news_categories'); ?></legend>
                        <p class="form-hint"><?php echo t('settings.news_categories_hint'); ?></p>
                        <div class="page-list-table-wrap">
                            <table class="page-list-table news-categories-table" id="newsCategoriesTable">
                                <thead>
                                    <tr>
                                        <th><?php echo t('settings.news_category_name'); ?></th>
                                        <th><?php echo t('settings.news_category_slug'); ?></th>
                                        <th><?php echo t('settings.news_category_description'); ?></th>
                                        <th class="news-categories-table__order"><?php echo t('settings.news_category_order'); ?></th>
                                        <th class="news-categories-table__actions"><span class="sr-only"><?php echo t('btn.delete'); ?></span></th>
                                    </tr>
                                </thead>
                                <tbody id="newsCategoriesBody"></tbody>
                            </table>
                        </div>
                        <button type="button" class="btn btn-secondary btn-sm" id="newsAddCategoryBtn"><?php echo t('settings.news_add_category'); ?></button>
                    </fieldset>
                    <div class="settings-actions">
                        <button type="submit" class="btn btn-primary" id="saveNewsSettingsBtn"><?php echo t('settings.save_news'); ?></button>
                    </div>
                </form>
            </div>
            <?php endif; ?>

            <!-- AI Settings Panel -->
            <?php if ($aiFeaturesEnabled): ?>
            <div class="settings-panel" id="settingsPanel-ai">
                <h2><?php echo t('ai.settings'); ?></h2>
                <p class="settings-description"><?php echo t(nibblyAiLocalRequest() && $isAdminUser ? 'ai.connections_hint' : 'ai.settings_desc'); ?></p>
                <?php if (nibblyAiLocalRequest() && $isAdminUser): ?>
                <div class="ai-profile-row" id="aiConnections">
                    <div>
                        <div class="segmented" role="radiogroup" aria-label="<?php echo t('ai.edit_connection'); ?>">
                            <?php foreach (['local', 'site'] as $type): ?>
                            <label><input type="radio" name="aiEditProfile" value="<?php echo $type; ?>" <?php echo ($type === 'local') === nibblyAiActiveLocalProfile() ? 'checked' : ''; ?>><?php echo t('ai.profile_' . $type); ?></label>
                            <?php endforeach; ?>
                        </div>
                        <small class="form-hint" id="aiProfileHint" aria-live="polite"></small>
                    </div>
                    <button type="button" class="btn btn-secondary btn-sm" id="aiSwitchProfile" hidden><?php echo t('ai.use_here'); ?></button>
                </div>
                <?php endif; ?>
                <form id="aiSettingsForm" class="settings-form">
                    <div class="ai-status-box" id="aiProviderStatus"></div>

                    <fieldset class="settings-section">
                        <legend><?php echo t('ai.provider'); ?></legend>
                        <div class="ai-settings-compact">
                        <div class="form-group ai-enable-row">
                            <label class="toggle-label">
                                <span><?php echo t('ai.enable_ai'); ?></span>
                                <div class="toggle-switch">
                                    <input type="checkbox" id="aiEnabled">
                                    <span class="toggle-slider"></span>
                                </div>
                            </label>
                        </div>
                            <?php if (nibblyAiLocalRequest() && $isAdminUser): ?>
                            <div class="form-group" id="aiLocalServerGroup" hidden>
                                <label for="aiLocalServer"><?php echo t('ai.local_server'); ?></label>
                                <select id="aiLocalServer" data-native-select>
                                    <option value=""><?php echo t('ai.manual_url'); ?></option>
                                </select>
                                <div class="ai-discovery">
                                    <small class="form-hint" id="aiDiscoveryStatus" role="status"></small>
                                    <button type="button" class="btn btn-secondary btn-sm" id="aiDiscoverLocal"><?php echo t('ai.discover'); ?></button>
                                </div>
                            </div>
                            <?php endif; ?>
                            <div class="form-group" id="aiProviderGroup">
                                <label for="aiProvider"><?php echo t('ai.provider'); ?></label>
                                <select id="aiProvider" class="topbar-select">
                                    <option value="openai-compatible"><?php echo t('ai.openai_compatible'); ?></option>
                                    <option value="openrouter"><?php echo t('ai.openrouter'); ?></option>
                                    <option value="anthropic"><?php echo t('ai.anthropic'); ?></option>
                                    <option value="kie"><?php echo t('ai.kie'); ?></option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="aiBaseUrl"><?php echo t('ai.base_url'); ?></label>
                                <input type="url" id="aiBaseUrl" placeholder="https://api.openai.com/v1">
                            </div>
                            <div class="form-group">
                                <label for="aiApiKey"><?php echo t('ai.api_key'); ?></label>
                                <div class="secret-field">
                                    <input type="password" id="aiApiKey" autocomplete="new-password">
                                    <button type="button" class="input-clear-btn secret-field__remove" id="aiRemoveApiKey" data-secret-target="provider" title="<?php echo t('ai.clear_api_key'); ?>" aria-label="<?php echo t('ai.clear_api_key'); ?>" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12"/></svg></button>
                                </div>
                                <small class="form-hint" id="aiApiKeyHint"></small>
                            </div>
                            <div class="form-group" id="aiOrganizationGroup">
                                <label for="aiOrganization"><?php echo t('ai.organization'); ?></label>
                                <input type="text" id="aiOrganization" maxlength="120" autocomplete="off">
                                <small class="form-hint"><?php echo t('ai.organization_hint'); ?></small>
                            </div>
                        </div>
                        <div class="form-group ai-local-toggle" id="aiAllowLocalGroup">
                            <label class="toggle-label">
                                <span><?php echo t('ai.allow_local_provider'); ?></span>
                                <div class="toggle-switch">
                                    <input type="checkbox" id="aiAllowLocalProvider">
                                    <span class="toggle-slider"></span>
                                </div>
                            </label>
                            <small class="form-hint"><?php echo t('ai.allow_local_provider_hint'); ?></small>
                        </div>
                    </fieldset>

                    <fieldset class="settings-section">
                        <legend><?php echo t('ai.models'); ?></legend>
                        <div class="ai-model-toolbar" id="aiModelToolbar" hidden>
                            <button type="button" class="btn btn-secondary btn-sm" id="aiRefreshModelsBtn" onclick="aiHasModelCatalog(aiCurrentProvider()) ? loadAiModelCatalog(aiCurrentProvider(), true) : loadProviderModels(true)" hidden><?php echo t('ai.refresh_model_list'); ?></button>
                            <label class="checkbox-label" title="Anthropic, OpenAI, Google, Mistral">
                                <input type="checkbox" id="aiImportantVendorsOnly" checked onchange="aiModelFilterChanged()">
                                <span><?php echo t('ai.important_vendors_only'); ?></span>
                            </label>
                        </div>
                        <p class="form-hint ai-section-hint" id="aiModelsHint" aria-live="polite"></p>
                        <div class="ai-model-columns">
                            <div class="ai-model-col" id="aiModelCol_chat">
                                <h3 class="ai-model-col__title"><?php echo t('ai.model_group_chat'); ?></h3>
                                <p class="form-hint ai-model-col__hint"><?php echo t('ai.model_group_chat_hint'); ?></p>
                                <div class="form-group">
                                    <label for="aiChatModel"><?php echo t('ai.model_label'); ?></label>
                                    <div class="nb-combobox" data-model-combobox>
                                        <input type="text" id="aiChatModel" placeholder="" role="combobox" aria-autocomplete="list" aria-expanded="false" autocomplete="off" spellcheck="false">
                                        <button type="button" class="input-clear-btn nb-combobox__clear" data-clear-target="aiChatModel" aria-label="<?php echo t('btn.clear'); ?>" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12"/></svg></button>
                                        <button type="button" class="nb-combobox__toggle" aria-label="<?php echo t('ai.model_list_open'); ?>" tabindex="-1"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 9l6 6 6-6"/></svg></button>
                                        <div class="nb-combobox__list" role="listbox" hidden></div>
                                    </div>
                                </div>
                                <div class="form-group" id="aiChatEffortGroup">
                                    <label for="aiChatEffort"><?php echo t('ai.reasoning_effort'); ?></label>
                                    <select id="aiChatEffort" class="topbar-select" data-purpose="chat"></select>
                                    <small class="form-hint" id="aiChatEffortHint" aria-live="polite"></small>
                                </div>
                            </div>
                            <div class="ai-model-col" id="aiModelCol_text">
                                <h3 class="ai-model-col__title"><?php echo t('ai.model_group_text'); ?></h3>
                                <p class="form-hint ai-model-col__hint"><?php echo t('ai.model_group_text_hint'); ?></p>
                                <div class="form-group">
                                    <label for="aiTextModel"><?php echo t('ai.model_label'); ?></label>
                                    <div class="nb-combobox" data-model-combobox>
                                        <input type="text" id="aiTextModel" placeholder="" role="combobox" aria-autocomplete="list" aria-expanded="false" autocomplete="off" spellcheck="false">
                                        <button type="button" class="input-clear-btn nb-combobox__clear" data-clear-target="aiTextModel" aria-label="<?php echo t('btn.clear'); ?>" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12"/></svg></button>
                                        <button type="button" class="nb-combobox__toggle" aria-label="<?php echo t('ai.model_list_open'); ?>" tabindex="-1"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 9l6 6 6-6"/></svg></button>
                                        <div class="nb-combobox__list" role="listbox" hidden></div>
                                    </div>
                                </div>
                                <div class="form-group" id="aiTextEffortGroup">
                                    <label for="aiTextEffort"><?php echo t('ai.reasoning_effort'); ?></label>
                                    <select id="aiTextEffort" class="topbar-select" data-purpose="text"></select>
                                    <small class="form-hint" id="aiTextEffortHint" aria-live="polite"></small>
                                </div>
                            </div>
                            <input type="hidden" id="aiImageModel" value="gpt-image-2">
                        </div>
                        <p class="form-hint ai-section-hint"><?php echo t('ai.reasoning_hint'); ?></p>
                    </fieldset>

                    <fieldset class="settings-section" id="aiUsagePanel" hidden>
                        <legend><?php echo t('ai.usage_panel'); ?></legend>
                        <div class="ai-usage-stats" id="aiUsagePanelBody"></div>
                    </fieldset>

                    <fieldset class="settings-section" id="aiImageServiceSection">
                        <legend><?php echo t('ai.images_section'); ?></legend>
                        <p class="form-hint ai-section-hint"><?php echo t('ai.images_section_hint'); ?></p>
                        <div class="info-banner info-banner--warning info-banner--contained" id="aiImageServiceNotice" aria-live="polite" hidden></div>
                        <div class="ai-settings-compact">
                            <div class="form-group">
                                <label for="aiImageService"><?php echo t('ai.image_service'); ?></label>
                                <select id="aiImageService" class="topbar-select">
                                    <option value="inherit"><?php echo t('ai.image_service_inherit'); ?></option>
                                    <option value="openai-compatible"><?php echo t('ai.image_service_openai'); ?></option>
                                    <option value="openrouter"><?php echo t('ai.image_service_openrouter'); ?></option>
                                    <option value="kie"><?php echo t('ai.image_service_kie'); ?></option>
                                    <option value="fal"><?php echo t('ai.image_service_fal'); ?></option>
                                    <option value="comet"><?php echo t('ai.image_service_comet'); ?></option>
                                    <option value="custom"><?php echo t('ai.image_service_custom'); ?></option>
                                </select>
                                <small class="form-hint" id="aiImageServiceHint"></small>
                            </div>
                            <?php if (nibblyAiLocalRequest() && $isAdminUser): ?>
                            <div class="form-group" id="aiDrawThingsGroup" hidden>
                                <label for="aiDrawThingsModel"><?php echo t('ai.image_model'); ?></label>
                                <select id="aiDrawThingsModel" class="topbar-select"></select>
                                <div class="ai-discovery">
                                    <small class="form-hint" id="aiDrawThingsStatus" role="status"></small>
                                    <button type="button" class="btn btn-secondary btn-sm" id="aiDiscoverDrawThings"><?php echo t('ai.discover'); ?></button>
                                </div>
                            </div>
                            <?php endif; ?>
                            <div class="form-group" id="aiImageServiceModelGroup" hidden>
                                <label for="aiImageServiceModel"><?php echo t('ai.image_model'); ?></label>
                                <div class="nb-combobox" data-model-combobox data-image-combobox>
                                    <input type="text" id="aiImageServiceModel" placeholder="" role="combobox" aria-autocomplete="list" aria-expanded="false" autocomplete="off" spellcheck="false">
                                    <button type="button" class="input-clear-btn nb-combobox__clear" data-clear-target="aiImageServiceModel" aria-label="<?php echo t('btn.clear'); ?>" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12"/></svg></button>
                                    <button type="button" class="nb-combobox__toggle" aria-label="<?php echo t('ai.model_list_open'); ?>" tabindex="-1"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 9l6 6 6-6"/></svg></button>
                                    <div class="nb-combobox__list" role="listbox" hidden></div>
                                </div>
                                <small class="form-hint" id="aiImageServiceModelHint"></small>
                            </div>
                            <div class="form-group" id="aiImageServiceKeyGroup" hidden>
                                <label for="aiImageApiKey"><?php echo t('ai.api_key'); ?></label>
                                <div class="secret-field">
                                    <input type="password" id="aiImageApiKey" autocomplete="new-password">
                                    <button type="button" class="input-clear-btn secret-field__remove" id="aiRemoveImageApiKey" data-secret-target="image" title="<?php echo t('ai.clear_api_key'); ?>" aria-label="<?php echo t('ai.clear_api_key'); ?>" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12"/></svg></button>
                                </div>
                                <small class="form-hint" id="aiImageApiKeyHint"></small>
                            </div>
                        </div>
                        <div id="aiImageCustomGroup" hidden>
                            <div class="form-group">
                                <label for="aiImageCustomBaseUrl"><?php echo t('ai.image_service_custom_base_url'); ?></label>
                                <input type="url" id="aiImageCustomBaseUrl" placeholder="https://api.example.com/v1" autocomplete="off">
                                <small class="form-hint"><?php echo t('ai.image_service_custom_base_url_hint'); ?></small>
                            </div>
                            <div class="form-row-inline">
                                <div class="form-group">
                                    <label for="aiImageCustomSizeMode"><?php echo t('ai.image_service_size_mode'); ?></label>
                                    <select id="aiImageCustomSizeMode" class="topbar-select">
                                        <option value="size"><?php echo t('ai.image_service_size_mode_size'); ?></option>
                                        <option value="aspect_ratio"><?php echo t('ai.image_service_size_mode_aspect'); ?></option>
                                        <option value="none"><?php echo t('ai.image_service_size_mode_none'); ?></option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label for="aiImageCustomAuth"><?php echo t('ai.image_service_auth_style'); ?></label>
                                    <select id="aiImageCustomAuth" class="topbar-select">
                                        <option value="bearer">Authorization: Bearer</option>
                                        <option value="x-api-key">x-api-key</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        <div class="form-group" id="aiImageExtraGroup" hidden>
                            <label for="aiImageCustomParams"><?php echo t('ai.image_service_extra_params'); ?></label>
                            <textarea id="aiImageCustomParams" rows="3" spellcheck="false" placeholder='{"param": "value"}'></textarea>
                            <small class="form-hint"><?php echo t('ai.image_service_extra_params_hint'); ?></small>
                        </div>
                    </fieldset>

                    <fieldset class="settings-section" id="aiImageStylesSection">
                        <legend><?php echo t('ai.styles'); ?></legend>
                        <p class="form-hint ai-section-hint"><?php echo t('ai.style_hint'); ?></p>
                        <div id="aiStyleEditor"></div>
                        <button type="button" class="btn btn-secondary btn-sm" id="aiStyleAdd"><?php echo t('ai.style_add'); ?></button>
                    </fieldset>

                    <fieldset class="settings-section">
                        <legend><?php echo t('ai.features'); ?></legend>
                        <div class="form-group access-toggle-row ai-feature-toggle-grid">
                            <label class="toggle-label"><span><?php echo t('ai.feature_assistant'); ?></span><div class="toggle-switch"><input type="checkbox" id="aiFeatureAssistant"><span class="toggle-slider"></span></div></label>
                            <label class="toggle-label"><span><?php echo t('ai.feature_seo'); ?></span><div class="toggle-switch"><input type="checkbox" id="aiFeatureSeo"><span class="toggle-slider"></span></div></label>
                            <label class="toggle-label"><span><?php echo t('ai.feature_images'); ?></span><div class="toggle-switch"><input type="checkbox" id="aiFeatureImages"><span class="toggle-slider"></span></div></label>
                            <label class="toggle-label"><span><?php echo t('ai.assistant_surface_visual_editor'); ?></span><div class="toggle-switch"><input type="checkbox" id="aiAssistantSurfaceVisualEditor"><span class="toggle-slider"></span></div></label>
                            <label class="toggle-label"><span><?php echo t('ai.assistant_surface_dashboard'); ?></span><div class="toggle-switch"><input type="checkbox" id="aiAssistantSurfaceDashboard"><span class="toggle-slider"></span></div></label>
                            <label class="toggle-label"><span><?php echo t('ai.assistant_force_english'); ?></span><div class="toggle-switch"><input type="checkbox" id="aiAssistantForceEnglish"><span class="toggle-slider"></span></div></label>
                        </div>
                    </fieldset>

                    <fieldset class="settings-section">
                        <legend><?php echo t('ai.limits'); ?></legend>
                        <p class="form-hint ai-section-hint"><?php echo t('ai.limits_hint'); ?></p>
                        <div class="info-banner info-banner--warning info-banner--contained ai-limit-banner" id="aiLimitBannerSettings" data-ai-limit-banner="settings" hidden></div>
                        <div class="form-row-inline">
                            <div class="form-group"><label for="aiMonthlyBudget"><?php echo t('ai.monthly_budget'); ?></label><input type="number" id="aiMonthlyBudget" min="0" value="1000"></div>
                            <div class="form-group"><label for="aiDailyRequests"><?php echo t('ai.daily_requests'); ?></label><input type="number" id="aiDailyRequests" min="0" value="300"></div>
                            <div class="form-group"><label for="aiDailyTextRequests"><?php echo t('ai.daily_text_requests'); ?></label><input type="number" id="aiDailyTextRequests" min="0" value="250"></div>
                            <div class="form-group"><label for="aiDailyImageRequests"><?php echo t('ai.daily_image_requests'); ?></label><input type="number" id="aiDailyImageRequests" min="0" value="10"></div>
                            <?php if (nibblyAiLocalRequest() && $isAdminUser): ?>
                            <div class="form-group" id="aiDrawThingsLimitGroup" hidden>
                                <label for="aiDrawThingsMinutes"><?php echo t('ai.drawthings_minutes'); ?></label>
                                <input type="number" id="aiDrawThingsMinutes" min="1" max="120" value="45" disabled>
                            </div>
                            <?php endif; ?>
                        </div>
                        <div class="form-row-inline">
                            <div class="form-group"><label for="aiMaxInputTokens"><?php echo t('ai.max_input_tokens'); ?></label><input type="number" id="aiMaxInputTokens" min="100" value="64000"><small class="form-hint"><?php echo t('ai.max_input_tokens_hint'); ?></small></div>
                            <div class="form-group"><label for="aiMaxOutputTokens"><?php echo t('ai.max_output_tokens'); ?></label><input type="number" id="aiMaxOutputTokens" min="16" value="16000"><small class="form-hint"><?php echo t('ai.max_output_tokens_hint'); ?></small></div>
                            <div class="form-group"><label for="aiRequestTimeout"><?php echo t('ai.request_timeout'); ?></label><input type="number" id="aiRequestTimeout" min="5" max="600" value="300"><small class="form-hint"><?php echo t('ai.request_timeout_hint'); ?></small></div>
                        </div>
                    </fieldset>

                    <fieldset class="settings-section" id="aiPricingSection">
                        <legend><?php echo t('ai.pricing'); ?></legend>
                        <p class="form-hint ai-section-hint"><?php echo t('ai.pricing_hint'); ?></p>
                        <div class="info-banner info-banner--warning info-banner--contained" id="aiUnpricedNotice" hidden><?php echo t('ai.price_unknown_notice'); ?></div>
                        <div class="ai-price-row" id="aiPriceRow_chat" hidden>
                            <h3 class="ai-model-col__title" data-price-title><?php echo t('ai.model_group_chat'); ?></h3>
                            <p class="form-hint ai-price-status" data-price-status aria-live="polite"></p>
                            <div class="form-row-inline">
                                <div class="form-group"><label for="aiPriceIn_chat"><?php echo t('ai.price_input'); ?></label><input type="number" id="aiPriceIn_chat" min="0" step="any" inputmode="decimal"></div>
                                <div class="form-group"><label for="aiPriceOut_chat"><?php echo t('ai.price_output'); ?></label><input type="number" id="aiPriceOut_chat" min="0" step="any" inputmode="decimal"></div>
                                <div class="form-group"><label for="aiPriceCur_chat"><?php echo t('ai.price_currency'); ?></label><select id="aiPriceCur_chat" class="topbar-select"><option value="USD">USD</option><option value="EUR">EUR</option></select></div>
                            </div>
                            <button type="button" class="btn btn-secondary btn-sm" id="aiPriceRemove_chat" hidden><?php echo t('ai.price_remove'); ?></button>
                        </div>
                        <div class="ai-price-row" id="aiPriceRow_text" hidden>
                            <h3 class="ai-model-col__title" data-price-title><?php echo t('ai.model_group_text'); ?></h3>
                            <p class="form-hint ai-price-status" data-price-status aria-live="polite"></p>
                            <div class="form-row-inline">
                                <div class="form-group"><label for="aiPriceIn_text"><?php echo t('ai.price_input'); ?></label><input type="number" id="aiPriceIn_text" min="0" step="any" inputmode="decimal"></div>
                                <div class="form-group"><label for="aiPriceOut_text"><?php echo t('ai.price_output'); ?></label><input type="number" id="aiPriceOut_text" min="0" step="any" inputmode="decimal"></div>
                                <div class="form-group"><label for="aiPriceCur_text"><?php echo t('ai.price_currency'); ?></label><select id="aiPriceCur_text" class="topbar-select"><option value="USD">USD</option><option value="EUR">EUR</option></select></div>
                            </div>
                            <button type="button" class="btn btn-secondary btn-sm" id="aiPriceRemove_text" hidden><?php echo t('ai.price_remove'); ?></button>
                        </div>
                        <div class="ai-price-row" id="aiPriceRow_image" hidden>
                            <h3 class="ai-model-col__title" data-price-title><?php echo t('ai.image_price_model'); ?></h3>
                            <p class="form-hint ai-price-status" data-price-status aria-live="polite"></p>
                            <div class="form-row-inline">
                                <div class="form-group"><label for="aiPriceImage"><?php echo t('ai.image_price_per_image'); ?></label><input type="number" id="aiPriceImage" min="0" step="any" inputmode="decimal"></div>
                                <div class="form-group"><label for="aiPriceCur_image"><?php echo t('ai.price_currency'); ?></label><select id="aiPriceCur_image" class="topbar-select"><option value="USD">USD</option><option value="EUR">EUR</option></select></div>
                            </div>
                            <details class="ai-agent-details" id="aiPriceImageDetails">
                                <summary><?php echo t('ai.image_price_tables'); ?></summary>
                                <p class="form-hint"><?php echo t('ai.image_price_tables_hint'); ?></p>
                                <div class="form-row-inline">
                                    <?php foreach (['1K', '2K', '3K', '4K'] as $_step): ?>
                                    <div class="form-group"><label for="aiPriceRes_<?php echo $_step; ?>"><?php echo $_step; ?></label><input type="number" id="aiPriceRes_<?php echo $_step; ?>" min="0" step="any" inputmode="decimal"></div>
                                    <?php endforeach; ?>
                                </div>
                                <div class="form-row-inline">
                                    <div class="form-group"><label for="aiPriceQual_low"><?php echo t('ai.image_quality_low'); ?></label><input type="number" id="aiPriceQual_low" min="0" step="any" inputmode="decimal"></div>
                                    <div class="form-group"><label for="aiPriceQual_medium"><?php echo t('ai.image_quality_medium'); ?></label><input type="number" id="aiPriceQual_medium" min="0" step="any" inputmode="decimal"></div>
                                    <div class="form-group"><label for="aiPriceQual_high"><?php echo t('ai.image_quality_high'); ?></label><input type="number" id="aiPriceQual_high" min="0" step="any" inputmode="decimal"></div>
                                </div>
                            </details>
                            <button type="button" class="btn btn-secondary btn-sm" id="aiPriceRemove_image" hidden><?php echo t('ai.price_remove'); ?></button>
                        </div>
                        <div class="form-row-inline ai-fx-row">
                            <div class="form-group">
                                <label for="aiFxRate"><?php echo t('ai.fx_custom'); ?></label>
                                <input type="number" id="aiFxRate" min="0" step="any" inputmode="decimal">
                                <small class="form-hint" id="aiFxHint"></small>
                            </div>
                            <div class="form-group"><label for="aiImagePrice"><?php echo t('ai.image_price'); ?></label><input type="number" id="aiImagePrice" min="0" value="5"></div>
                        </div>
                    </fieldset>

                    <fieldset class="settings-section" id="aiAgentSection">
                        <legend><?php echo t('ai.agent_title'); ?></legend>
                        <p class="form-hint ai-section-hint"><?php echo t('ai.agent_hint'); ?></p>
                        <div class="ai-status-box" id="aiAgentStatus" hidden></div>
                        <div class="form-group ai-enable-row">
                            <label class="toggle-label"><span><?php echo t('ai.agent_enable'); ?></span><div class="toggle-switch"><input type="checkbox" id="aiAgentEnabled"><span class="toggle-slider"></span></div></label>
                        </div>
                        <div class="form-group ai-enable-row">
                            <label class="toggle-label"><span><?php echo t('ai.agent_classic_mode'); ?></span><div class="toggle-switch"><input type="checkbox" id="aiAgentClassicMode"><span class="toggle-slider"></span></div></label>
                            <small class="form-hint"><?php echo t('ai.agent_classic_mode_hint'); ?></small>
                        </div>

                        <details class="ai-agent-details">
                        <summary><?php echo t('ai.agent_limits'); ?></summary>
                        <div class="form-row-inline">
                            <div class="form-group"><label for="aiAgentRunsPerHour"><?php echo t('ai.agent_runs_per_hour'); ?></label><input type="number" id="aiAgentRunsPerHour" min="1" max="200" value="10"></div>
                            <div class="form-group"><label for="aiAgentMaxTurns"><?php echo t('ai.agent_max_turns'); ?></label><input type="number" id="aiAgentMaxTurns" min="1" max="40" value="14"></div>
                            <div class="form-group"><label for="aiAgentMaxToolCalls"><?php echo t('ai.agent_max_tool_calls'); ?></label><input type="number" id="aiAgentMaxToolCalls" min="1" max="200" value="40"></div>
                        </div>
                        <div class="form-row-inline">
                            <div class="form-group"><label for="aiAgentMaxCost"><?php echo t('ai.agent_max_cost'); ?></label><input type="number" id="aiAgentMaxCost" min="1" max="10000" value="100"></div>
                            <div class="form-group"><label for="aiAgentMaxRuntime"><?php echo t('ai.agent_max_runtime'); ?></label><input type="number" id="aiAgentMaxRuntime" min="1" max="60" value="15"></div>
                            <div class="form-group"><label for="aiAgentUploads"><?php echo t('ai.agent_uploads'); ?></label><input type="number" id="aiAgentUploads" min="1" max="100" value="10"></div>
                        </div>
                        <div class="form-group"><button type="button" class="btn btn-secondary btn-sm" id="aiAgentRecommendedLimits"><?php echo t('ai.agent_recommended_limits'); ?></button><small class="form-hint"><?php echo t('ai.agent_recommended_limits_hint'); ?></small></div>
                        </details>

                        <details class="ai-agent-details">
                        <summary><?php echo t('ai.agent_roles'); ?></summary>
                        <p class="form-hint"><?php echo t('ai.agent_roles_hint'); ?></p>
                        <div class="form-group access-toggle-row ai-feature-toggle-grid">
                            <?php foreach (['publish', 'stockImages', 'uploadImages', 'generateImages', 'research', 'structural', 'createPages', 'createNews', 'createEvents', 'editSharedContent'] as $_agentRight): ?>
                            <label class="toggle-label"><span><?php echo t('ai.agent_right_' . $_agentRight); ?></span><div class="toggle-switch"><input type="checkbox" id="aiAgentRight_<?php echo $_agentRight; ?>" data-agent-right="<?php echo $_agentRight; ?>"><span class="toggle-slider"></span></div></label>
                            <?php endforeach; ?>
                        </div>

                        </details>

                        <details class="ai-agent-details">
                        <summary><?php echo t('ai.agent_images'); ?></summary>
                        <div class="form-row-inline">
                            <div class="form-group">
                                <label for="aiAgentMediaFolder"><?php echo t('ai.agent_media_folder'); ?></label>
                                <input type="text" id="aiAgentMediaFolder" maxlength="40" pattern="[a-z0-9_\-]{1,40}" placeholder="agent">
                                <small class="form-hint"><?php echo t('ai.agent_media_folder_hint'); ?></small>
                            </div>
                            <div class="form-group">
                                <label for="aiPexelsApiKey"><?php echo t('ai.agent_pexels_key'); ?></label>
                                <div class="secret-field">
                                    <input type="password" id="aiPexelsApiKey" autocomplete="new-password">
                                    <button type="button" class="input-clear-btn secret-field__remove" id="aiRemovePexelsApiKey" data-secret-target="pexels" title="<?php echo t('ai.agent_clear_key'); ?>" aria-label="<?php echo t('ai.agent_clear_key'); ?>" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12"/></svg></button>
                                </div>
                                <small class="form-hint" id="aiPexelsApiKeyHint"></small>
                            </div>
                        </div>
                        <div class="form-group"><label class="toggle-label"><span><?php echo t('ai.agent_credit_in_news'); ?></span><div class="toggle-switch"><input type="checkbox" id="aiAgentCreditInNews"><span class="toggle-slider"></span></div></label></div>

                        </details>

                        <details class="ai-agent-details">
                        <summary><?php echo t('ai.agent_research'); ?></summary>
                        <p class="form-hint"><?php echo t('ai.agent_research_hint'); ?></p>
                        <div class="form-group">
                            <label for="aiBraveApiKey"><?php echo t('ai.agent_brave_key'); ?></label>
                            <div class="secret-field">
                                <input type="password" id="aiBraveApiKey" autocomplete="new-password">
                                <button type="button" class="input-clear-btn secret-field__remove" id="aiRemoveBraveApiKey" data-secret-target="brave" title="<?php echo t('ai.agent_clear_key'); ?>" aria-label="<?php echo t('ai.agent_clear_key'); ?>" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12"/></svg></button>
                            </div>
                            <small class="form-hint" id="aiBraveApiKeyHint"></small>
                        </div>
                        <div class="form-row-inline">
                            <div class="form-group"><label for="aiAgentAllowDomains"><?php echo t('ai.agent_allow_domains'); ?></label><textarea id="aiAgentAllowDomains" rows="3" spellcheck="false" placeholder="example.org"></textarea></div>
                            <div class="form-group"><label for="aiAgentDenyDomains"><?php echo t('ai.agent_deny_domains'); ?></label><textarea id="aiAgentDenyDomains" rows="3" spellcheck="false" placeholder="example.com"></textarea></div>
                        </div>
                        <div class="form-group access-toggle-row ai-feature-toggle-grid">
                            <label class="toggle-label"><span><?php echo t('ai.agent_respect_robots'); ?></span><div class="toggle-switch"><input type="checkbox" id="aiAgentRespectRobots"><span class="toggle-slider"></span></div></label>
                            <label class="toggle-label"><span><?php echo t('ai.agent_sources_in_news'); ?></span><div class="toggle-switch"><input type="checkbox" id="aiAgentSourcesInNews"><span class="toggle-slider"></span></div></label>
                        </div>

                        </details>

                        <div class="form-group">
                            <button type="button" class="btn btn-secondary" id="aiAgentClearCache"><?php echo t('ai.agent_clear_cache'); ?></button>
                            <small class="form-hint"><?php echo t('ai.agent_cache_hint'); ?></small>
                        </div>
                    </fieldset>

                    <div class="settings-actions settings-actions-row">
                        <div class="settings-action-buttons">
                            <button type="button" class="btn btn-secondary" id="testAiBtn"><?php echo t('ai.test_connection'); ?></button>
                            <button type="submit" class="btn btn-primary" id="saveAiSettingsBtn"><?php echo t('ai.save_settings'); ?></button>
                        </div>
                        <div id="aiSettingsResult" class="settings-test-result" role="status" hidden></div>
                    </div>
                </form>
            </div>
            <?php endif; ?>

            <!-- Users Panel -->
            <div class="settings-panel" id="settingsPanel-users">
                <h2><?php echo t('settings.users'); ?></h2>
                <p class="settings-description"><?php echo t('settings.users_desc'); ?></p>

                <div class="users-toolbar">
                    <button type="button" class="btn btn-primary" id="addUserBtn">+ <?php echo t('settings.add_user'); ?></button>
                </div>

                <div class="page-list-table-wrap users-table-wrap">
                    <table class="page-list-table users-table users-table--admin" id="usersTable">
                        <thead>
                            <tr>
                                <th><?php echo t('settings.user_username'); ?></th>
                                <th><?php echo t('settings.user_email'); ?></th>
                                <th><?php echo t('settings.user_role'); ?></th>
                                <th><?php echo t('settings.user_last_login'); ?></th>
                                <th><?php echo t('settings.user_actions'); ?></th>
                            </tr>
                        </thead>
                        <tbody id="usersTableBody">
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Dashboard Modules Panel -->
            <div class="settings-panel" id="settingsPanel-modules">
                <h2><?php echo t('settings.modules'); ?></h2>
                <p class="settings-description"><?php echo t('settings.modules_desc'); ?></p>
                <form id="moduleForm" class="settings-form">
                    <fieldset class="settings-section settings-section--compact">
                        <legend><?php echo t('settings.modules'); ?></legend>
                        <div class="settings-toggle-grid settings-toggle-grid--modules">
                            <div class="form-group access-toggle-row access-toggle-row--module">
                                <label class="toggle-label">
                                    <span><?php echo t('people.title'); ?></span>
                                    <div class="toggle-switch">
                                        <input type="checkbox" id="modulePeople" checked>
                                        <span class="toggle-slider"></span>
                                    </div>
                                </label>
                            </div>
                            <div class="form-group access-toggle-row access-toggle-row--module">
                                <label class="toggle-label">
                                    <span><?php echo t('settings.module_news'); ?></span>
                                    <div class="toggle-switch">
                                        <input type="checkbox" id="moduleNews" checked>
                                        <span class="toggle-slider"></span>
                                    </div>
                                </label>
                            </div>
                            <div class="form-group access-toggle-row access-toggle-row--module">
                                <label class="toggle-label">
                                    <span><?php echo t('settings.module_events'); ?></span>
                                    <div class="toggle-switch">
                                        <input type="checkbox" id="moduleEvents" checked>
                                        <span class="toggle-slider"></span>
                                    </div>
                                </label>
                            </div>
                            <div class="form-group access-toggle-row access-toggle-row--module">
                                <label class="toggle-label">
                                    <span><?php echo t('settings.module_menus'); ?></span>
                                    <div class="toggle-switch">
                                        <input type="checkbox" id="moduleMenus" checked>
                                        <span class="toggle-slider"></span>
                                    </div>
                                </label>
                            </div>
                            <div class="form-group access-toggle-row access-toggle-row--module">
                                <label class="toggle-label">
                                    <span><?php echo t('settings.module_messages'); ?></span>
                                    <div class="toggle-switch">
                                        <input type="checkbox" id="moduleMessages" checked>
                                        <span class="toggle-slider"></span>
                                    </div>
                                </label>
                            </div>
                            <div class="form-group access-toggle-row access-toggle-row--module">
                                <label class="toggle-label">
                                    <span><?php echo t('settings.module_comments'); ?></span>
                                    <div class="toggle-switch">
                                        <input type="checkbox" id="moduleComments" checked>
                                        <span class="toggle-slider"></span>
                                    </div>
                                </label>
                            </div>
                            <div class="form-group access-toggle-row access-toggle-row--module">
                                <label class="toggle-label">
                                    <span><?php echo t('settings.module_newsletter'); ?></span>
                                    <div class="toggle-switch">
                                        <input type="checkbox" id="moduleNewsletter">
                                        <span class="toggle-slider"></span>
                                    </div>
                                </label>
                            </div>
                            <div class="form-group access-toggle-row access-toggle-row--module">
                                <label class="toggle-label">
                                    <span><?php echo t('settings.module_icon_manager'); ?></span>
                                    <div class="toggle-switch">
                                        <input type="checkbox" id="moduleIconManager" checked>
                                        <span class="toggle-slider"></span>
                                    </div>
                                </label>
                            </div>
                            <div class="form-group access-toggle-row access-toggle-row--module">
                                <label class="toggle-label">
                                    <span><?php echo t('settings.module_ai'); ?></span>
                                    <div class="toggle-switch">
                                        <input type="checkbox" id="moduleAi" checked>
                                        <span class="toggle-slider"></span>
                                    </div>
                                </label>
                            </div>
                            <div class="form-group access-toggle-row access-toggle-row--module">
                                <label class="toggle-label">
                                    <span><?php echo t('settings.module_handbook'); ?></span>
                                    <div class="toggle-switch">
                                        <input type="checkbox" id="moduleHandbook" checked>
                                        <span class="toggle-slider"></span>
                                    </div>
                                </label>
                            </div>
                        </div>
                        <small class="form-hint"><?php echo t('settings.modules_hint'); ?></small>
                    </fieldset>
                    <fieldset class="settings-section settings-section--compact">
                        <legend><?php echo t('settings.media_section'); ?></legend>
                        <div class="form-row-inline">
                            <div class="form-group">
                                <label for="settingsMediaMaxUpload"><?php echo t('settings.media_max_upload'); ?></label>
                                <input type="number" id="settingsMediaMaxUpload" min="1" max="200" step="1" value="20" inputmode="numeric">
                                <small class="form-hint"><?php echo t('settings.media_max_upload_hint'); ?></small>
                            </div>
                            <div class="form-group">
                                <label for="settingsMediaWebMaxSide"><?php echo t('settings.media_web_max_side'); ?></label>
                                <input type="number" id="settingsMediaWebMaxSide" min="800" max="6000" step="100" value="2000" inputmode="numeric">
                            </div>
                            <div class="form-group">
                                <label for="settingsMediaWebQuality"><?php echo t('settings.media_web_quality'); ?></label>
                                <input type="number" id="settingsMediaWebQuality" min="50" max="95" step="1" value="82" inputmode="numeric">
                            </div>
                        </div>
                        <div class="form-group access-toggle-row access-toggle-row--module">
                            <label class="toggle-label">
                                <span><?php echo t('settings.media_web_version'); ?></span>
                                <div class="toggle-switch">
                                    <input type="checkbox" id="settingsMediaWebVersion" checked>
                                    <span class="toggle-slider"></span>
                                </div>
                            </label>
                            <small class="form-hint"><?php echo t('settings.media_web_version_hint'); ?></small>
                        </div>
                    </fieldset>
                    <div class="settings-actions">
                        <button type="submit" class="btn btn-primary" id="saveModulesBtn"><?php echo t('settings.save_modules'); ?></button>
                    </div>
                </form>
            </div>
            <?php endif; ?>

            <!-- My Account Panel -->
            <div class="settings-panel<?php echo !$isAdminUser ? ' active' : ''; ?>" id="settingsPanel-my-account">
                <h2><?php echo t('settings.change_password'); ?></h2>
                <form id="changePasswordForm" class="change-password-form">
                    <div class="form-group">
                        <label for="currentPassword"><?php echo t('settings.current_password'); ?></label>
                        <input type="password" id="currentPassword" name="current_password" required autocomplete="current-password">
                    </div>
                    <div class="form-group">
                        <label for="newPassword"><?php echo t('settings.new_password'); ?></label>
                        <input type="password" id="newPassword" name="new_password" required autocomplete="new-password">
                    </div>
                    <div class="form-group">
                        <label for="newPasswordConfirm"><?php echo t('settings.confirm_password'); ?></label>
                        <input type="password" id="newPasswordConfirm" name="new_password_confirm" required autocomplete="new-password">
                    </div>
                    <div class="password-requirements" id="pwReqs">
                        <small><?php echo t('settings.pw_requirements'); ?></small>
                        <ul>
                            <li class="requirement" data-req="length"><?php echo t('settings.pw_length'); ?></li>
                            <li class="requirement" data-req="upper"><?php echo t('settings.pw_upper'); ?></li>
                            <li class="requirement" data-req="lower"><?php echo t('settings.pw_lower'); ?></li>
                            <li class="requirement" data-req="digit"><?php echo t('settings.pw_digit'); ?></li>
                            <li class="requirement" data-req="special"><?php echo t('settings.pw_special'); ?></li>
                            <li class="requirement" data-req="match"><?php echo t('settings.pw_match'); ?></li>
                        </ul>
                    </div>
                    <div class="settings-actions">
                        <button type="submit" class="btn btn-primary" id="changePwBtn"><?php echo t('settings.change_password'); ?></button>
                    </div>
                </form>
            </div>


        </div><!-- /.settings-panels -->
        </div><!-- /.settings-layout -->
    </div>

    <!-- Backup Tab -->
    <div class="admin-container" id="backupTab" style="display: none;">
        <div class="page-list-header">
            <div class="page-list-header-left">
                <h2><?php echo t('settings.backup'); ?></h2>
                <p class="page-description"><?php echo t('backup.trust'); ?></p>
            </div>
        </div>

        <div class="backup-manual-grid">
            <div class="backup-site-card">
                <div class="backup-site-card__info">
                    <h3><?php echo t('settings.backup_site'); ?></h3>
                    <label class="backup-profile">
                        <?php echo t('backup.profile'); ?>
                        <select id="backupProfile">
                            <option value="full"><?php echo t('backup.full'); ?></option>
                            <option value="editorial"><?php echo t('backup.editorial'); ?></option>
                        </select>
                    </label>
                    <label id="backupMediaOption" hidden>
                        <input type="checkbox" id="backupMedia" checked> <?php echo t('backup.include'); ?>
                    </label>
                    <p id="backupScope"><?php echo t('settings.backup_site_desc'); ?></p>
                </div>
                <div class="backup-site-card__action">
                    <button type="button" class="btn btn-primary" id="createSiteBackupBtn">
                        <?php echo nbIcon('download', 16); ?>
                        <span><?php echo t('settings.backup_create'); ?></span>
                    </button>
                    <div class="backup-progress" id="backupProgress" style="display: none;">
                        <div class="backup-progress__spinner"></div>
                        <span id="backupProgressText"><?php echo t('settings.backup_creating'); ?></span>
                    </div>
                </div>
            </div>

            <!-- Restore from Backup -->
            <div class="backup-site-card">
                <div class="backup-site-card__info">
                    <h3><?php echo t('settings.restore_title'); ?></h3>
                    <p><?php echo t('settings.restore_desc'); ?></p>
                </div>
                <div class="backup-site-card__action backup-site-card__action--restore">
                    <div class="restore-upload-area" id="restoreUploadArea">
                        <?php require_once __DIR__ . '/../includes/media-web-version.php'; ?>
                        <input type="file" id="restoreFileInput" data-upload-limit="<?php echo nibblyUploadServerLimit(); ?>" accept=".zip" style="display: none;">
                        <button type="button" class="btn btn-secondary" id="restoreSelectBtn">
                            <?php echo nbIcon('upload', 16); ?>
                            <span><?php echo t('settings.restore_select_file'); ?></span>
                        </button>
                        <span class="restore-filename" id="restoreFilename" style="display: none;"></span>
                    </div>

                    <p class="restore-filename" id="restoreLimitHint" role="status" hidden></p>

                    <div class="restore-mode-block" id="restoreModeSelector" style="display: none;">
                        <p class="restore-mode-heading"><?php echo t('settings.restore_mode_prompt'); ?></p>
                        <div class="restore-mode-selector">
                            <label class="restore-mode-option">
                                <input type="radio" name="restore_mode" value="content" checked>
                                <div class="restore-mode-card">
                                    <div class="restore-mode-card__header">
                                        <strong><?php echo t('settings.restore_content'); ?></strong>
                                        <span class="restore-mode-indicator" aria-hidden="true"></span>
                                    </div>
                                    <span><?php echo t('settings.restore_content_desc'); ?></span>
                                </div>
                            </label>
                            <label class="restore-mode-option">
                                <input type="radio" name="restore_mode" value="full">
                                <div class="restore-mode-card">
                                    <div class="restore-mode-card__header">
                                        <strong><?php echo t('settings.restore_full'); ?></strong>
                                        <span class="restore-mode-indicator" aria-hidden="true"></span>
                                    </div>
                                    <span><?php echo t('settings.restore_full_desc'); ?></span>
                                </div>
                            </label>
                        </div>
                    </div>

                    <div class="restore-actions" id="restoreActions" style="display: none;">
                        <button type="button" class="btn btn-danger" id="restoreBtn">
                            <?php echo nbIcon('upload', 16); ?>
                            <span><?php echo t('settings.restore_btn'); ?></span>
                        </button>
                        <div class="backup-progress" id="restoreProgress" style="display: none;">
                            <div class="backup-progress__spinner"></div>
                            <span id="restoreProgressText"><?php echo t('settings.restore_uploading'); ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Backup list -->
        <div class="scheduled-list">
            <div class="scheduled-list__header">
                <h4><?php echo t('settings.backup_list_title'); ?></h4>
                <div class="scheduled-storage" id="scheduledStorage">
                    <strong><?php echo t('backup.full'); ?></strong>
                    <span id="scheduledStorageCount">—</span>
                    <span class="scheduled-storage__dates" id="scheduledStorageDates"></span>
                    <div id="editorialStorage"></div>
                </div>
            </div>
            <div class="backup-locations-bar" id="backupLocationBar" hidden>
                <button type="button" class="btn btn-secondary btn-sm" id="backupLocationRefresh"><?php echo t('backup.scan'); ?></button>
                <span role="status" id="backupLocationStatus"></span>
            </div>
            <table class="scheduled-list__table" id="scheduledList">
                <thead>
                    <tr>
                        <th><?php echo t('settings.backup_list_col_date'); ?></th>
                        <th><?php echo t('settings.backup_list_col_tier'); ?></th>
                        <th><?php echo t('settings.backup_list_col_size'); ?></th>
                        <th><?php echo t('backup.locations'); ?></th>
                        <th><?php echo t('settings.backup_list_col_actions'); ?></th>
                    </tr>
                </thead>
                <tbody id="scheduledListBody">
                    <tr><td colspan="5" class="scheduled-list__empty"><?php echo t('settings.backup_list_empty'); ?></td></tr>
                </tbody>
            </table>
        </div>

        <?php if ($isAdminUser): ?>
        <details class="scheduled-details" id="pageHistoryPolicy">
            <summary><?php echo t('history.retention_title'); ?></summary>
            <form id="pageHistoryForm">
                <div class="history-column">
                    <label for="historyMode"><?php echo t('history.rule'); ?></label>
                    <select id="historyMode" disabled>
                        <option value="count"></option>
                        <option value="tiered"><?php echo t('history.tiered'); ?></option>
                    </select>
                    <p class="scheduled-form__hint" id="historyRuleHint"></p>
                    <p class="scheduled-form__hint"><?php echo t('history.hint'); ?></p>
                    <button type="submit" class="btn btn-primary" disabled><?php echo t('history.save'); ?></button>
                </div>
                <div class="history-column">
                    <label for="historyPage"><?php echo t('history.preview'); ?></label>
                    <select id="historyPage" disabled></select>
                    <p id="historyStatus" role="status"></p>
                    <ul id="historyPreview" class="backup-list"></ul>
                </div>
            </form>
        </details>
        <?php endif; ?>

        <?php $renderDelivery = static function () { ?>
            <fieldset class="scheduled-form__fieldset backup-delivery">
                <legend><?php echo t('backup.delivery'); ?></legend>
                <div>
                    <select data-native-select data-delivery="mode" aria-label="<?php echo t('backup.delivery'); ?>">
                        <?php foreach (['all','fallback','local'] as $mode) { ?>
                            <option value="<?php echo $mode; ?>"><?php echo t('backup.delivery_' . $mode); ?></option>
                        <?php } ?>
                    </select>
                    <?php foreach (['primary','reserve'] as $key) { ?>
                        <label hidden><?php echo t('backup.' . $key); ?><select data-native-select data-delivery="<?php echo $key; ?>"></select></label>
                    <?php } ?>
                </div>
                <p class="form-hint" hidden><?php echo t('backup.delivery_hint'); ?></p>
            </fieldset>
        <?php }; ?>
        <?php $renderRunStatus = static function (string $id, string $prefix) { ?>
            <div class="scheduled-status" id="<?php echo $id; ?>" data-state="loading" role="status">
                <div class="scheduled-status__row">
                    <span class="scheduled-status__icon" aria-hidden="true"><?php echo nbIcon('clock', 16); ?></span>
                    <strong><?php echo t('settings.last_run'); ?>:</strong>
                    <span class="scheduled-status__value" id="<?php echo $prefix; ?>LastRun">—</span>
                </div>
                <div class="scheduled-status__message" id="<?php echo $prefix; ?>StatusMessage"></div>
            </div>
        <?php }; ?>
        <details class="scheduled-details" id="editorialSchedule">
            <summary><?php echo t('backup.editorial') . ' · ' . t('settings.scheduled_backups'); ?></summary>
            <form class="scheduled-form" id="editorialScheduleForm">
                <div class="scheduled-form__activation">
                    <p class="scheduled-form__hint"><?php echo t('backup.schedule'); ?></p>
                    <label class="toggle-label scheduled-form__toggle">
                        <span class="toggle-switch">
                            <input type="checkbox" name="enabled">
                            <span class="toggle-slider"></span>
                        </span>
                        <?php echo t('settings.scheduled_enabled'); ?>
                    </label>
                    <label class="toggle-label scheduled-form__toggle">
                        <span class="toggle-switch">
                            <input type="checkbox" name="include_media" checked>
                            <span class="toggle-slider"></span>
                        </span>
                        <?php echo t('backup.include'); ?>
                    </label>
                </div>
                <?php $renderRunStatus('editorialRunStatus', 'editorial'); ?>
                <fieldset class="scheduled-form__fieldset editorial-retention">
                    <legend><?php echo t('settings.retention_title'); ?></legend>
                    <div class="scheduled-form__grid">
                        <label><?php echo t('backup.interval'); ?><input type="number" required name="interval_days" min="1" max="365"></label>
                        <?php foreach (['daily'=>365,'weekly'=>52,'monthly'=>60,'yearly'=>20] as $frequency=>$maximum): ?>
                            <label><span><?php echo t('settings.retention_' . $frequency); ?></span>
                                <input type="number" required name="<?php echo $frequency; ?>" min="0" max="<?php echo $maximum; ?>">
                            </label>
                        <?php endforeach; ?>
                        <label><?php echo t('settings.storage_limit'); ?><input type="number" required name="storage_limit_mb" min="0"></label>
                    </div>
                </fieldset>
                <fieldset class="scheduled-form__fieldset">
                    <legend><label for="editorialProjectId"><?php echo t('backup.project'); ?></label></legend>
                    <div class="form-group">
                        <input type="text" id="editorialProjectId" name="project_id" aria-describedby="editorialProjectHint" minlength="3" maxlength="64" pattern="[a-zA-Z0-9][a-zA-Z0-9_\-]{2,63}" autocomplete="off">
                        <p id="editorialProjectHint" class="form-hint"><?php echo t('backup.project_hint'); ?></p>
                    </div>
                </fieldset>
                <fieldset class="scheduled-form__fieldset">
                    <legend><?php echo t('settings.remote_backups'); ?></legend>
                    <div id="editorialTargets"></div>
                    <p id="editorialRemoteFolder" class="form-hint"></p>
                </fieldset>
                <?php $renderDelivery(); ?>
                <div class="scheduled-form__actions">
                    <button class="btn btn-primary" type="submit" disabled><?php echo t('settings.backup_settings_save'); ?></button>
                </div>
            </form>
        </details>


        <!-- Automated / scheduled backups -->
        <div class="backup-site-card backup-scheduled">
            <div class="backup-site-card__info">
                <h3><?php echo t('backup.full') . ' · ' . t('settings.scheduled_backups'); ?></h3>
            </div>

            <!-- Settings form -->
            <form id="scheduledBackupForm" class="scheduled-form">
                <div class="scheduled-form__activation">
                    <p class="scheduled-form__hint"><?php echo t('settings.scheduled_backups_desc'); ?></p>
                    <label class="toggle-label scheduled-form__toggle">
                        <span class="toggle-switch">
                            <input type="checkbox" id="scheduledEnabled" name="enabled" aria-describedby="scheduledEnabledHint">
                            <span class="toggle-slider"></span>
                        </span>
                        <?php echo t('settings.scheduled_enabled'); ?>
                    </label>
                    <p class="scheduled-form__hint" id="scheduledEnabledHint"><?php echo t('settings.scheduled_enabled_hint'); ?></p>
                </div>

                <div class="scheduled-form__mode">
                    <strong id="scheduledCronModeLabel"><?php echo t('settings.cron_mode'); ?></strong>
                    <div class="segmented" role="radiogroup" aria-labelledby="scheduledCronModeLabel">
                        <label>
                            <input type="radio" name="scheduledCronMode" value="server" checked><span><?php echo t('settings.cron_mode_server'); ?></span>
                        </label>
                        <label>
                            <input type="radio" name="scheduledCronMode" value="web"><span><?php echo t('settings.cron_mode_web'); ?></span>
                        </label>
                    </div>
                    <p class="scheduled-form__hint"><?php echo t('settings.cron_mode_hint'); ?></p>
                    <?php $renderRunStatus('scheduledStatus', 'scheduled'); ?>
                </div>

                <fieldset class="scheduled-form__fieldset full-retention">
                    <legend><?php echo t('settings.retention_title'); ?></legend>
                    <p class="scheduled-form__hint"><?php echo t('settings.retention_hint'); ?></p>
                    <div class="scheduled-form__grid">
                        <label>
                            <span><?php echo t('settings.retention_daily'); ?></span>
                            <input type="number" id="retentionDaily" name="retention_daily" min="0" max="365" step="1">
                        </label>
                        <label>
                            <span><?php echo t('settings.retention_weekly'); ?></span>
                            <input type="number" id="retentionWeekly" name="retention_weekly" min="0" max="52" step="1">
                        </label>
                        <label>
                            <span><?php echo t('settings.retention_monthly'); ?></span>
                            <input type="number" id="retentionMonthly" name="retention_monthly" min="0" max="60" step="1">
                        </label>
                        <label>
                            <span><?php echo t('settings.retention_yearly'); ?></span>
                            <input type="number" id="retentionYearly" name="retention_yearly" min="0" max="20" step="1">
                        </label>
                        <label>
                            <span><?php echo t('settings.storage_limit'); ?></span>
                            <input type="number" id="storageLimitMb" name="storage_limit_mb" min="0" step="1" aria-describedby="storageLimitHint">
                        </label>
                    </div>
                    <p class="scheduled-form__hint" id="storageLimitHint"><?php echo t('settings.storage_limit_hint'); ?></p>
                </fieldset>

                <?php $renderDelivery(); ?>
                <div class="scheduled-form__actions">
                    <button type="submit" class="btn btn-primary" id="scheduledSaveBtn">
                        <?php echo t('settings.backup_settings_save'); ?>
                    </button>
                </div>
            </form>

            <div class="backup-remote">
                <div class="backup-remote__header">
                    <h4><?php echo t('settings.remote_backups'); ?></h4>
                    <div>
                        <p><?php echo t('settings.remote_backups_hint'); ?></p>
                        <p class="backup-remote__beta-note"><?php echo t('settings.remote_oauth_beta_note'); ?></p>
                    </div>
                    <div class="backup-remote__add">
                        <select id="remoteProviderSelect" aria-label="<?php echo t('settings.remote_add_target'); ?>">
                            <option value="dropbox">Dropbox</option>
                            <option value="google_drive">Google Drive</option>
                            <option value="onedrive">Microsoft OneDrive</option>
                            <option value="sftp">SFTP / SCP</option>
                            <option value="ftp">FTP / FTPS</option>
                            <option value="s3">S3-Compatible</option>
                            <option value="webdav">WebDAV</option>
                        </select>
                        <button type="button" class="btn btn-secondary btn-sm" id="remoteAddBtn">
                            <?php echo t('settings.remote_add_target'); ?>
                        </button>
                    </div>
                </div>
                <div class="backup-remote__list" id="remoteTargetList"></div>
            </div>

            <!-- Cron setup help -->
            <details class="scheduled-details scheduled-cron">
                <summary><?php echo t('settings.cron_setup'); ?></summary>
                <?php
                    $backupScriptPath = (realpath(__DIR__ . '/..') ?: dirname(__DIR__)) . '/cli/backup.php';
                    $renderCronLine = static function (string $id, string $label, string $value) { ?>
                        <div class="scheduled-cron__line">
                            <span><?php echo t($label); ?></span>
                            <code id="<?php echo $id; ?>"><?php echo htmlspecialchars($value); ?></code>
                            <button type="button" class="btn btn-secondary btn-sm" data-copy-code="<?php echo $id; ?>"
                                    aria-label="<?php echo htmlspecialchars(t('settings.cron_copy') . ' · ' . t($label)); ?>"<?php if ($value === '') echo ' disabled'; ?>>
                                <?php echo t('settings.cron_copy'); ?>
                            </button>
                        </div>
                <?php }; ?>
                <div id="serverCronSetup">
                    <p><strong><?php echo t('settings.cron_php'); ?></strong> <?php echo t('settings.cron_setup_hint'); ?></p>
                    <?php $renderCronLine('cronScriptPath', 'settings.cron_script_path', $backupScriptPath); ?>
                    <?php $renderCronLine('cronArguments', 'settings.cron_arguments', '--action=run'); ?>
                    <details class="scheduled-cron__alternative">
                        <summary><?php echo t('settings.cron_alternative'); ?></summary>
                        <p><?php echo t('settings.cron_shell_hint'); ?></p>
                        <?php $renderCronLine('cronShellCommand', 'settings.cron_shell_command', '/absolute/path/to/php ' . escapeshellarg($backupScriptPath) . ' --action=run'); ?>
                    </details>
                </div>
                <div id="webCronSetup" hidden>
                    <p><?php echo t('settings.web_cron_hint'); ?></p>
                    <?php $renderCronLine('webCronUrl', 'settings.web_cron_url', ''); ?>
                </div>
            </details>
        </div>
        <?php if ($isAdminUser): ?>
        <details class="scheduled-details" id="dangerZone">
            <summary><?php echo t('settings.danger_zone'); ?></summary>
            <p><?php echo t('settings.total_reset_desc'); ?></p>
            <div class="danger-zone-card__warning">
                <?php echo nbIcon('alert', 16); ?>
                <strong><?php echo t('settings.total_reset_warning'); ?></strong>
            </div>
            <div class="danger-zone-card__action">
                <label for="totalResetConfirm"><?php echo t('settings.total_reset_confirm_label'); ?></label>
                <input type="text" id="totalResetConfirm" placeholder="<?php echo t('settings.total_reset_confirm_placeholder'); ?>" autocomplete="off" spellcheck="false">
                <button type="button" class="btn btn-danger" id="totalResetBtn" disabled><?php echo t('settings.total_reset_btn'); ?></button>
            </div>
        </details>
        <?php endif; ?>
    </div>

    <?php if ($isAdminUser): ?>
    <div class="admin-container" id="systemTab" style="display: none;">
        <div class="page-list-header">
            <div class="page-list-header-left"><h2><?php echo t('system.title'); ?></h2></div>
            <div class="page-list-header-actions"><button type="button" class="btn btn-secondary btn-sm" onclick="loadSystemStatus()"><?php echo t('btn.refresh'); ?></button></div>
        </div>
        <div id="systemStatusBody" class="system-status-grid" aria-live="polite"></div>
    </div>
    <?php endif; ?>
    </div><!-- /.admin-main -->
    </div><!-- /.admin-body -->

    <!-- Mail detail is now rendered inline within #mailsTab as #mailDetailView -->


    <!-- Confirmation Modal -->
    <div class="modal-overlay" id="modalOverlay" style="display: none;" aria-hidden="true">
        <div class="modal" role="dialog" aria-modal="true" aria-labelledby="modalTitle" aria-describedby="modalText">
            <h3 id="modalTitle"><?php echo t('btn.confirm'); ?></h3>
            <div id="modalText" class="modal-text"></div>
            <div class="modal-actions">
                <button class="btn btn-secondary" id="modalCancel" onclick="closeModal()"><?php echo t('btn.cancel'); ?></button>
                <button class="btn btn-secondary" id="modalAlt" style="display: none;"></button>
                <button class="btn btn-danger" id="modalConfirm"><?php echo t('btn.confirm'); ?></button>
            </div>
        </div>
    </div>

    <?php if ($isAdminUser): ?>
    <!-- Icon Manager Modal -->
    <div class="modal-overlay" id="iconManagerModalOverlay" style="display: none;">
        <div class="modal modal-large icon-manager-modal">
            <h3 id="iconManagerModalTitle"><?php echo t('icons.edit_icon'); ?></h3>
            <form id="iconManagerForm">
                <input type="hidden" id="iconManagerOldKey" value="">
                <div class="modal-form">
                    <div class="icon-manager-field-row icon-manager-field-row--identity">
                        <label class="modal-label"><?php echo t('icons.key'); ?>
                            <input type="text" id="iconManagerKey" class="modal-input" aria-describedby="iconManagerKeyHint" required>
                        </label>
                        <p class="form-hint" id="iconManagerKeyHint"><?php echo t('icons.key_hint'); ?></p>
                        <label class="modal-label"><?php echo t('icons.label'); ?>
                            <input type="text" id="iconManagerLabel" class="modal-input">
                        </label>
                    </div>
                    <div class="icon-manager-field-row">
                        <label class="modal-label"><?php echo t('icons.tags'); ?>
                            <input type="text" id="iconManagerTags" class="modal-input" placeholder="media, file, feature" aria-describedby="iconManagerTagsHint">
                        </label>
                        <p class="form-hint" id="iconManagerTagsHint"><?php echo t('icons.tags_hint'); ?></p>
                    </div>
                    <div class="icon-manager-field-row icon-manager-field-row--catalog">
                        <label class="modal-label"><?php echo t('icons.category'); ?>
                            <input type="text" class="modal-input" id="iconManagerCategory" list="iconManagerCategories" placeholder="<?php echo t('icons.no_category'); ?>">
                        </label>
                        <datalist id="iconManagerCategories"></datalist>
                        <label class="modal-label"><?php echo t('icons.library'); ?>
                            <input type="text" class="modal-input" id="iconManagerLibrary" list="iconManagerLibraries" placeholder="<?php echo t('icons.no_library'); ?>">
                        </label>
                        <datalist id="iconManagerLibraries"></datalist>
                    </div>
                    <div class="icon-manager-field-row icon-manager-field-row--appearance">
                        <label class="modal-label"><?php echo t('icons.viewbox'); ?>
                            <input type="text" id="iconManagerViewBox" class="modal-input" placeholder="0 0 24 24">
                        </label>
                        <label class="modal-label"><?php echo t('icons.style'); ?>
                            <select id="iconManagerStyle" class="modal-input">
                                <option value="stroke"><?php echo t('icons.style_stroke'); ?></option>
                                <option value="fill"><?php echo t('icons.style_fill'); ?></option>
                            </select>
                        </label>
                        <label class="modal-label icon-manager-stroke-toggle">
                            <?php echo t('icons.stroke_global_label'); ?>
                            <span class="icon-manager-switch-control">
                                <span class="toggle-switch">
                                    <input type="checkbox" role="switch" id="iconManagerInheritStroke" aria-label="<?php echo htmlspecialchars(t('icons.stroke_inherit'), ENT_QUOTES, 'UTF-8'); ?>" aria-controls="iconManagerStrokeWidth" checked>
                                    <span class="toggle-slider" aria-hidden="true"></span>
                                </span>
                            </span>
                        </label>
                        <label class="modal-label"><?php echo t('icons.stroke_width'); ?>
                            <input type="number" id="iconManagerStrokeWidth" class="modal-input" min="0.25" max="6" step="0.01" inputmode="decimal" aria-describedby="iconManagerStrokeHint" disabled>
                        </label>
                        <p class="form-hint" id="iconManagerStrokeHint"><?php echo t('icons.stroke_width_hint'); ?></p>
                    </div>
                    <div id="iconManagerPlayback" hidden>
                        <label class="modal-label"><?php echo t('icons.playback'); ?>
                            <select id="iconManagerTrigger" class="modal-input">
                                <option value=""></option>
                                <?php foreach (nibblyIconPlaybackModes() as $mode): ?>
                                    <option value="<?php echo $mode; ?>"><?php echo t('icons.motion_' . $mode); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label><input type="checkbox" id="iconManagerReverse"> <?php echo t('icons.motion_reverse'); ?></label>
                        <div class="nb-icon-events" id="iconManagerEvents" hidden></div>
                        <a id="iconManagerSource" target="_blank" rel="noopener"><?php echo t('icons.motion_source', ['library' => 'useAnimations']); ?></a>
                    </div>
                    <details id="iconManagerSvgDetails" open>
                        <summary hidden><?php echo t('icons.static_svg'); ?></summary>
                        <div class="icon-manager-svg-field">
                            <label class="modal-label"><?php echo t('icons.svg'); ?>
                                <textarea id="iconManagerSvg" class="modal-input icon-manager-svg-input" aria-describedby="iconManagerSvgHint" required rows="8"></textarea>
                            </label>
                            <div class="icon-manager-svg-tools">
                                <button type="button" class="btn btn-secondary btn-sm" id="iconManagerCleanupBtn"><?php echo t('icons.cleanup'); ?></button>
                                <button type="button" class="btn btn-secondary btn-sm" id="iconManagerCurrentColorBtn"><?php echo t('icons.current_color'); ?></button>
                            </div>
                            <small class="form-hint" id="iconManagerSvgHint"></small>
                        </div>
                    </details>
                    <div class="icon-manager-preview-box">
                        <span><?php echo t('icons.preview'); ?></span>
                        <button type="button" id="iconManagerPlayPreview" data-nb-preview disabled aria-label="<?php echo t('icons.preview'); ?>"><svg id="iconManagerPreview" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"></svg></button>
                    </div>
                    <div class="info-banner info-banner--warning icon-manager-rename-warning" id="iconRenameWarning" hidden>
                        <div class="info-banner__inner">
                            <strong class="info-banner__title"><?php echo nbIcon('alert'); ?> <?php echo t('icons.rename_warning_title'); ?></strong>
                            <span class="info-banner__body"><?php echo t('icons.rename_warning'); ?></span>
                        </div>
                    </div>
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeIconManagerModal()"><?php echo t('btn.cancel'); ?></button>
                    <button type="submit" class="btn btn-primary"><?php echo t('btn.save'); ?></button>
                </div>
            </form>
        </div>
    </div>

    <!-- Iconify Import Modal -->
    <div class="modal-overlay" id="iconifyImportModalOverlay" style="display: none;">
        <div class="modal modal-large icon-manager-modal">
            <h3><?php echo t('icons.import_icon'); ?></h3>
            <div class="modal-form">
                <div class="iconify-import-controls">
                    <label class="modal-label" id="iconifyImportSetLabel"><?php echo t('icons.icon_set'); ?>
                        <div class="icon-set-picker" id="iconifyImportSetPicker">
                            <button type="button" class="icon-set-picker__btn modal-input" id="iconifyImportSetBtn" aria-haspopup="listbox" aria-expanded="false">
                                <span id="iconifyImportSetLabel2">Lucide</span>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
                            </button>
                            <ul class="icon-set-picker__list" id="iconifyImportSetList" role="listbox" hidden>
                                <li role="option" data-value="lucide" aria-selected="true">Lucide</li>
                                <li role="option" data-value="tabler">Tabler Icons</li>
                                <li role="option" data-value="heroicons">Heroicons</li>
                                <li role="option" data-value="ph">Phosphor</li>
                                <li role="option" data-value="bi">Bootstrap Icons</li>
                                <li role="option" data-value="iconoir">Iconoir</li>
                                <li role="option" data-value="ion">Ionicons</li>
                                <li role="option" data-value="mynaui">Myna UI</li>
                                <li role="option" data-value="mingcute">MingCute</li>
                                <li role="option" data-value="tdesign">TDesign Icons</li>
                            </ul>
                            <input type="hidden" id="iconifyImportSet" value="lucide">
                        </div>
                    </label>
                    <label class="modal-label"><?php echo t('icons.search'); ?>
                        <input type="search" id="iconifyImportQuery" class="modal-input" placeholder="search, home, calendar">
                    </label>
                    <button type="button" class="btn btn-secondary btn-sm" id="iconifyImportSearchBtn"><?php echo t('icons.search'); ?></button>
                </div>
                <p class="form-hint" id="iconifyImportLicense"><?php echo t('icons.import_license_hint'); ?></p>
                <div class="iconify-import-results" id="iconifyImportResults"></div>
                <p class="trash-empty-msg" id="iconifyImportEmpty" style="display:none;"><?php echo t('icons.import_empty'); ?></p>
            </div>
            <div class="modal-actions">
                <button type="button" class="btn btn-secondary" onclick="closeIconifyImportModal()"><?php echo t('btn.close'); ?></button>
            </div>
        </div>
    </div>

    <!-- User Modal (Add/Edit) -->
    <div class="modal-overlay" id="userModalOverlay" style="display: none;">
        <div class="modal modal-large">
            <h3 id="userModalTitle"><?php echo t('settings.add_user'); ?></h3>
            <form id="userForm">
                <input type="hidden" id="userFormId" value="">
                <div class="modal-form">
                    <label class="modal-label"><?php echo t('settings.user_username'); ?>
                        <input type="text" id="userFormUsername" class="modal-input" required minlength="3">
                    </label>
                    <label class="modal-label"><?php echo t('settings.user_email'); ?>
                        <input type="email" id="userFormEmail" class="modal-input">
                    </label>
                    <label class="modal-label"><?php echo t('settings.user_role'); ?>
                        <select id="userFormRole" class="modal-input">
                            <option value="admin">Admin</option>
                            <option value="editor">Editor</option>
                        </select>
                    </label>
                    <div id="userFormPasswordGroup">
                        <label class="modal-label"><?php echo t('login.password'); ?>
                            <div class="password-field-row">
                                <input type="password" id="userFormPassword" class="modal-input" autocomplete="new-password">
                                <button type="button" class="btn btn-secondary" id="userGenPwBtn"><?php echo t('setup.generate'); ?></button>
                            </div>
                        </label>
                        <div class="generated-password" id="userGeneratedPw" style="display: none;">
                            <code id="userGeneratedPwText"></code>
                        </div>
                    </div>
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeUserModal()"><?php echo t('btn.cancel'); ?></button>
                    <button type="submit" class="btn btn-primary" id="userFormSubmit"><?php echo t('btn.save'); ?></button>
                </div>
            </form>
        </div>
    </div>

    <!-- Reset Password Modal -->
    <div class="modal-overlay" id="resetPwModalOverlay" style="display: none;">
        <div class="modal modal-large">
            <h3 id="resetPwModalTitle"><?php echo t('settings.reset_password'); ?></h3>
            <form id="resetPwForm">
                <input type="hidden" id="resetPwUserId" value="">
                <div class="modal-form">
                    <label class="modal-label"><?php echo t('login.password'); ?>
                        <div class="password-field-row">
                            <input type="password" id="resetPwInput" class="modal-input" required minlength="8" autocomplete="new-password">
                            <button type="button" class="btn btn-secondary" id="resetPwGenBtn"><?php echo t('setup.generate'); ?></button>
                        </div>
                    </label>
                    <div class="generated-password" id="resetPwGenerated" style="display: none;">
                        <code id="resetPwGeneratedText"></code>
                    </div>
                    <div class="password-requirements" id="resetPwReqs">
                        <small><?php echo t('settings.pw_requirements'); ?></small>
                        <ul>
                            <li class="requirement" data-req="length"><?php echo t('settings.pw_length'); ?></li>
                            <li class="requirement" data-req="upper"><?php echo t('settings.pw_upper'); ?></li>
                            <li class="requirement" data-req="lower"><?php echo t('settings.pw_lower'); ?></li>
                            <li class="requirement" data-req="digit"><?php echo t('settings.pw_digit'); ?></li>
                            <li class="requirement" data-req="special"><?php echo t('settings.pw_special'); ?></li>
                        </ul>
                    </div>
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn btn-secondary" onclick="closeResetPwModal()"><?php echo t('btn.cancel'); ?></button>
                    <button type="submit" class="btn btn-primary"><?php echo t('btn.save'); ?></button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <link rel="stylesheet" href="../css/notifications.css?v=<?php echo filemtime(__DIR__ . '/../css/notifications.css'); ?>">
    <script src="../js/notifications.js?v=<?php echo filemtime(__DIR__ . '/../js/notifications.js'); ?>" data-api="api.php" data-token="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES); ?>" data-lang="<?php echo htmlspecialchars(_nbAdminLang(), ENT_QUOTES); ?>"></script>
    <?php require_once __DIR__ . '/../includes/element-transfer.php'; ?>
    <script src="../js/element-transfer.js?v=<?php echo filemtime(__DIR__ . '/../js/element-transfer.js'); ?>" data-api="api.php" data-options="<?php echo nbElementEditorOptions(); ?>"></script>
    <script src="../js/session-activity.js?v=<?php echo filemtime(__DIR__ . '/../js/session-activity.js'); ?>" data-api="api.php" data-lifetime="<?php echo (int)SESSION_LIFETIME; ?>"></script>
    <link rel="stylesheet" href="../css/revision-client.css?v=<?php echo filemtime(__DIR__ . '/../css/revision-client.css'); ?>">
    <script src="../js/revision-client.js?v=<?php echo filemtime(__DIR__ . '/../js/revision-client.js'); ?>"></script>
    <script>window.NB_REFERENCE_STRINGS = <?php echo json_encode(array_filter(tAll(), static fn($key) => str_starts_with($key, 'reference.'), ARRAY_FILTER_USE_KEY), JSON_HEX_TAG | JSON_UNESCAPED_UNICODE); ?>;</script>
    <link rel="stylesheet" href="../css/content-reference-picker.css?v=<?php echo filemtime(__DIR__ . '/../css/content-reference-picker.css'); ?>">
    <script src="../js/content-reference-picker.js?v=<?php echo filemtime(__DIR__ . '/../js/content-reference-picker.js'); ?>"></script>
    <link rel="stylesheet" href="../css/icon-motion.css?v=<?php echo filemtime(__DIR__ . '/../css/icon-motion.css'); ?>">
    <script type="module" src="../js/useanimations.js?v=<?php echo filemtime(__DIR__ . '/../js/useanimations.js'); ?>"></script>
    <script src="../js/icon-placement.js?v=<?php echo filemtime(__DIR__ . '/../js/icon-placement.js'); ?>"></script>
    <script src="../js/nb-select.js?v=<?php echo @filemtime(__DIR__ . '/../js/nb-select.js') ?: time(); ?>"></script>
    <script src="../js/image-manager.js?v=<?php echo @filemtime(__DIR__ . '/../js/image-manager.js') ?: time(); ?>"></script>
    <script src="../js/format-review.js?v=<?php echo filemtime(__DIR__ . '/../js/format-review.js'); ?>"></script>
    <script src="../js/block-detect.js?v=<?php echo filemtime(__DIR__ . '/../js/block-detect.js'); ?>"></script>
    <script data-site-host="<?php require_once __DIR__ . '/../includes/html-sanitizer.php'; echo htmlspecialchars(nibblyEditorialSiteHost(), ENT_QUOTES); ?>" src="../js/rich-editor.js?v=<?php echo @filemtime(__DIR__ . '/../js/rich-editor.js') ?: time(); ?>"></script>
    <script>
    <?php require __DIR__ . '/dashboard/scripts/bootstrap.php'; ?>
    <?php require __DIR__ . '/dashboard/scripts/element-transfer.php'; ?>
    <?php require __DIR__ . '/dashboard/scripts/list-thumbnails.php'; ?>
    <?php require __DIR__ . '/dashboard/scripts/page-writing.php'; ?>
    <?php require __DIR__ . '/dashboard/scripts/pages.php'; ?>
    <?php require __DIR__ . '/dashboard/scripts/page-directory.php'; ?>
    <?php require __DIR__ . '/dashboard/scripts/media.php'; ?>
    <?php require __DIR__ . '/dashboard/scripts/page-actions.php'; ?>
    <?php require __DIR__ . '/dashboard/scripts/navigation.php'; ?>
    <?php require __DIR__ . '/dashboard/scripts/menus.php'; ?>
    <?php require __DIR__ . '/dashboard/scripts/icons.php'; ?>
    <?php require __DIR__ . '/dashboard/scripts/messages.php'; ?>
    <?php require __DIR__ . '/dashboard/scripts/comments.php'; ?>
    <?php require __DIR__ . '/dashboard/scripts/news.php'; ?>
    <?php require __DIR__ . '/dashboard/scripts/image-styles.php'; ?>
    <?php require __DIR__ . '/dashboard/scripts/overview-ai.php'; ?>
    <?php require __DIR__ . '/dashboard/scripts/forms.php'; ?>
    <?php require __DIR__ . '/dashboard/scripts/languages.php'; ?>
    <?php require __DIR__ . '/dashboard/scripts/ai-mask.php'; ?>
    <?php require __DIR__ . '/dashboard/scripts/settings.php'; ?>
    <?php require __DIR__ . '/dashboard/scripts/password.php'; ?>
    <?php require __DIR__ . '/dashboard/scripts/backups.php'; ?>
    <?php require __DIR__ . '/dashboard/scripts/reset.php'; ?>
    <?php require __DIR__ . '/dashboard/scripts/events.php'; ?>
    <?php require __DIR__ . '/dashboard/scripts/people.php'; ?>
    <?php require __DIR__ . '/dashboard/scripts/newsletter.php'; ?>
    <?php require __DIR__ . '/dashboard/scripts/users-navigation.php'; ?>
    <?php require __DIR__ . '/dashboard/scripts/system.php'; ?>
    </script>
    <?php
    // The agent chats in the dashboard too (js/ai-agent.js plugs into the assistant). Same conditions as on the website:
    // switched on, a provider with tool calling, and a role that may chat with it.
    $_aiDashboardAgentConfig = null;
    if ($_aiDashboardCopilotAvailable && is_file(__DIR__ . '/../includes/ai/agent/agent-config.php')) {
        require_once __DIR__ . '/../includes/ai/agent/agent-config.php';
        $_aiDashboardAgentReason = '';
        if (nibblyAgentAvailable($_aiDashboardAgentReason) && nibblyAgentCan('chat')) {
            $_aiDashboardAgentConfig = [
                'available' => true,
                'rights' => array_combine(NIBBLY_AGENT_RIGHTS, array_map('nibblyAgentCan', NIBBLY_AGENT_RIGHTS)),
                'classic' => nibblyAgentSettings()['classicMode'] !== false,
                'maxUploadFiles' => 6,
                'maxUploadBytes' => function_exists('getMediaConfig') ? (int)(getMediaConfig('image')['maxSize'] ?? 10485760) : 10485760,
            ];
        }
    }
    if ($_aiDashboardAgentConfig === null && !empty($_aiDashboardPublicSettings['agent']['enabled']) && ($_aiDashboardPublicSettings['agent']['classicMode'] ?? true) === false) {
        $_aiDashboardCopilotAvailable = false;
    }
    ?>
    <?php if ($_aiDashboardAgentConfig !== null): ?>
    <script>window.NB_AI_AGENT = <?php echo json_encode($_aiDashboardAgentConfig, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG); ?>;</script>
    <?php endif; ?>
    <?php if ($_aiDashboardCopilotAvailable && is_file(__DIR__ . '/../js/ai-copilot.js')): ?>
    <script src="../js/ai-copilot.js?v=<?php echo @filemtime(__DIR__ . '/../js/ai-copilot.js') ?: time(); ?>"></script>
    <?php if ($_aiDashboardAgentConfig !== null && is_file(__DIR__ . '/../js/ai-agent.js')): ?>
    <script src="../js/ai-agent.js?v=<?php echo @filemtime(__DIR__ . '/../js/ai-agent.js') ?: time(); ?>"></script>
    <?php endif; ?>
    <?php endif; ?>
    <link rel="stylesheet" href="../css/page-tools.css?v=<?php echo filemtime(__DIR__ . '/../css/page-tools.css'); ?>">
    <script>
    window.NB_PAGE_TOOLS_AI_AVAILABLE = <?php echo json_encode($aiFeaturesEnabled && !empty($_aiDashboardPublicSettings['enabled']) && !empty($_aiDashboardPublicSettings['providerConfigured']) && !empty($_aiDashboardPublicSettings['features']['seoTextGeneration'])); ?>;
    window.NB_PAGE_TOOLS_HOST = {
        csrf: CSRF_TOKEN, api: 'api.php',
        updateHealth(key, health) {
            if (!key || key !== currentPage || !health) return;
            currentSeoHealth = health;
            setPageSeoHealth(document.getElementById('langSelect').value, document.getElementById('pageSelect').value, health);
            updateEditorSeoHealth(health);
        },
        target(kind) {
            if (kind === 'news') return {key: editingPostId ? 'news:' + editingPostId : null, dirty: newsHasUnsavedChanges(), url: document.getElementById('newsViewBtn')?.href, reload: () => editPost(editingPostId)};
            return {key: currentPage, dirty: isDirty, url: document.getElementById('editorViewBtn')?.href, reload: async () => { await loadPageList(); await loadContent(false); }};
        }
    };
    </script>
    <?php if (!empty($dashboardModules['newsletter'])): ?>
    <?php require_once __DIR__ . '/../includes/newsletter-posts.php'; ?>
    <script data-enabled="<?= nibblyPostMailHandlers() ? '1' : '0' ?>" src="../js/newsletter-post.js?v=<?php echo filemtime(__DIR__ . '/../js/newsletter-post.js'); ?>"></script>
    <?php endif; ?>
    <script src="../js/page-tools.js?v=<?php echo filemtime(__DIR__ . '/../js/page-tools.js'); ?>"></script>
    <?php if ($aiFeaturesEnabled && $isAdminUser): ?>
    <script>window.NB_SEO_BULK_QUERY = <?php echo json_encode(array_intersect_key($_GET, array_flip(['seoBulk','seoKind','seoMode','seoType','seoLang','seoStatus'])), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;</script>
    <link rel="stylesheet" href="../css/seo-bulk.css?v=<?php echo filemtime(__DIR__ . '/../css/seo-bulk.css'); ?>">
    <script src="../js/seo-bulk.js?v=<?php echo filemtime(__DIR__ . '/../js/seo-bulk.js'); ?>"></script>
    <?php endif; ?>
</body>
</html>
