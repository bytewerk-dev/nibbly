<?php
/**
 * Nibbly CMS - Configuration
 * Copy this file to config.php and adjust the values for your site.
 * User accounts are managed in content/users.json (created by the setup wizard).
 */

// Default favicon path used as fallback by the admin UI before settings.json
// values are applied. Override in settings.json -> "favicon".
define('NIBBLY_DEFAULT_FAVICON', '/assets/images/favicon.svg');

// ============================================================
// SITE SETTINGS
// ============================================================

define('SITE_NAME', 'My Website');
// Optional stable identifier for backup filenames and remote folders.
// If omitted, Nibbly derives it from the request host or hosting path.
// define('NIBBLY_SITE_DOMAIN', 'example.com');

// Optional existing, owner-only directory outside the document root for AI keys.
// Set this on the host after copying and verifying any existing ai-secrets.json.
// The NIBBLY_PRIVATE_DIR environment variable also works for PHP and cron.
// define('NIBBLY_PRIVATE_DIR', dirname(__DIR__, 2) . '/private');

// Canonical public address of the site (scheme and host, optional port). Password reset mails
// use only this address (or the site address in Settings → Search engines), never the Host
// header of the request, so a forged header can not redirect reset links to another domain.
// define('NIBBLY_SITE_URL', 'https://www.example.com');

// Development login. Existing admin users can log in with password "dev" only
// from loopback hosts (localhost, 127.0.0.1, ::1). This is ignored on non-local
// hosts even if accidentally left enabled. Set false to disable it locally too.
define('NIBBLY_DEV_LOGIN', false);

// Local tools in the media library (reveal in Finder/Explorer, open with the default app, copy the
// absolute path). Only offered on loopback requests, i.e. when Nibbly runs on your own machine; on a
// web host this is ignored. Set false to hide the buttons locally too.
define('NIBBLY_LOCAL_TOOLS', false);

// ============================================================
// LANGUAGES
// ============================================================
// Primary language: pages live at root (no URL prefix).
// Additional languages: pages live under /{code}/ (e.g. /de/).
// ISO 639-1 codes: de, en, fr, es, it, pt, nl, etc.

define('SITE_LANG_DEFAULT', 'en');

$SITE_LANGUAGES = [
    'en' => 'English',
    'de' => 'Deutsch',
    'es' => 'Español',
];

// ============================================================
// PATHS (relative to webroot)
// ============================================================

define('CONTENT_PATH', __DIR__ . '/../content/pages/');
define('PAGES_TRASH_PATH', __DIR__ . '/../content/pages-trash/');
define('BACKUP_PATH', __DIR__ . '/../backups/');
define('EVENTS_PATH', __DIR__ . '/../content/events.json');
define('IMAGES_PATH', __DIR__ . '/../assets/images/');
define('IMAGES_TRASH_PATH', __DIR__ . '/../assets/images-trash/');
define('AUDIO_PATH', __DIR__ . '/../assets/audio/');
define('AUDIO_TRASH_PATH', __DIR__ . '/../assets/audio-trash/');
define('VIDEO_PATH', __DIR__ . '/../assets/videos/');
define('VIDEO_TRASH_PATH', __DIR__ . '/../assets/videos-trash/');
define('DOCUMENTS_PATH', __DIR__ . '/../assets/documents/');
define('DOCUMENTS_TRASH_PATH', __DIR__ . '/../assets/documents-trash/');
define('SETTINGS_PATH', __DIR__ . '/../content/settings.json');
define('USERS_PATH', __DIR__ . '/../content/users.json');

// ============================================================
// LIMITS
// ============================================================

define('MAX_BACKUPS', 30);

// Optional maximum size in MiB for a restore ZIP and for its selected expanded files.
// Direct browser uploads also depend on PHP and web server request limits.
// define('NIBBLY_RESTORE_MAX_MIB', 2048);
define('SESSION_LIFETIME', 3600); // 1 hour of inactivity; editor actions renew the session and cookie

// ============================================================
// REMOTE BACKUP OAUTH
// ============================================================
// Shared OAuth broker for Dropbox, Google Drive and OneDrive. The broker only
// handles OAuth codes/tokens; backup ZIP files upload directly from this
// installation to the selected remote target. Set to an empty string for
// direct OAuth with your own registered apps for these providers.
define('NIBBLY_AUTH_BROKER_URL', 'https://auth.nibbly.dev');
