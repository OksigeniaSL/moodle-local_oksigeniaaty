<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Callbacks and helpers for local_oksigeniaaty.
 *
 * @package    local_oksigeniaaty
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * The URL of this plugin's app stylesheet (without the cache-busting version).
 *
 * @return string
 */
function local_oksigeniaaty_cssurl(): string {
    global $CFG;

    return $CFG->wwwroot . '/local/oksigeniaaty/styles_app.php';
}

/**
 * The client's own extra app CSS, served after the brand skin so the site keeps its course styles.
 *
 * It is the Boost Union "Additional CSS for Mobile app" setting (theme_boost_union/mobilescss) when that theme is
 * installed and the box is filled, otherwise this plugin's own "extracss" setting. Empty when neither is set.
 *
 * @return string
 */
function local_oksigeniaaty_client_css(): string {
    global $CFG;

    if (file_exists($CFG->dirroot . '/theme/boost_union/version.php')) {
        $boostunion = (string) get_config('theme_boost_union', 'mobilescss');
        if (trim($boostunion) !== '') {
            return $boostunion;
        }
    }

    return (string) get_config('local_oksigeniaaty', 'extracss');
}

/**
 * A short content hash for the app CSS, so mobilecssurl's ?v= changes only when the design or the client CSS changes.
 *
 * @return string
 */
function local_oksigeniaaty_appcss_version(): string {
    $brand = (string) get_config('local_oksigeniaaty', 'brandcolour');
    // The plugin version is in the hash too, so a release that only changes the generated CSS still busts the cache
    // (the app and Cloudflare refetch) without needing a brand or client-CSS change. It is the version on disk: during
    // an upgrade the stored one only changes after the upgrade steps run.
    $version = (string) \core_plugin_manager::instance()->get_plugin_info('local_oksigeniaaty')->versiondisk;

    // Family's sheet goes in the home's (appcss::family()): a change of it busts the cache too.
    $family = \local_oksigeniaaty\local\appcss::family();

    return substr(sha1($version . "\n" . $brand . "\n" . local_oksigeniaaty_client_css() . "\n" . $family), 0, 12);
}

/**
 * Point the app's remote CSS (mobilecssurl) at this plugin, which serves the brand skin plus the client's own app CSS.
 *
 * Runs when a design setting changes, at install, and from the observer when Boost Union rewrites mobilecssurl. The
 * plugin takes over from an empty value, from its own URL (to refresh the version) and from Boost Union's styles.php,
 * because its stylesheet now carries that CSS too; any other deliberate value is left alone. The ?v= is a content hash,
 * so the app refetches only when something changed.
 *
 * @return void
 */
function local_oksigeniaaty_refresh_appcss(): void {
    $target = local_oksigeniaaty_cssurl() . '?v=' . local_oksigeniaaty_appcss_version();
    $current = (string) get_config('core', 'mobilecssurl');

    $manageable = $current === ''
        || strpos($current, '/local/oksigeniaaty/styles_app.php') !== false
        || strpos($current, '/theme/boost_union/mobile/styles.php') !== false;

    if ($manageable && $current !== $target) {
        set_config('mobilecssurl', $target);
    }

    // The version of the home's own sheet, in db/mobile.php, changes with the brand: the apps ask for the handlers again.
    \cache::make('tool_mobile', 'plugininfo')->purge();
}

/**
 * The home shortcuts, parsed from the setting (one "Label | https://url | fas-icon" per line).
 *
 * The icon is optional (a default is used). A shortcut is "external" when its URL does not point at this site, or points
 * at a page a plugin wants in the phone's browser (local\browserpages), so the app opens it there and marks it.
 *
 * @return array[] A list of ['label', 'url', 'icon', 'external']; malformed lines are skipped.
 */
function local_oksigeniaaty_get_shortcuts(): array {
    global $CFG;

    $raw = (string) get_config('local_oksigeniaaty', 'homeshortcuts');
    $shortcuts = [];
    foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
        $line = trim($line);
        if ($line === '' || strpos($line, '|') === false) {
            continue;
        }
        $parts = array_map('trim', explode('|', $line));
        $label = $parts[0] ?? '';
        $url = $parts[1] ?? '';
        $icon = $parts[2] ?? '';
        if ($label === '' || !preg_match('#^https?://#i', $url)) {
            continue;
        }
        // Only solid Font Awesome names the app ships (fas-*); anything else falls back to a neutral icon.
        if (!preg_match('/^fas-[a-z0-9-]+$/', $icon)) {
            $icon = 'fas-circle-chevron-right';
        }
        $shortcuts[] = [
            'label' => $label,
            'url' => $url,
            'icon' => $icon,
            'external' => strpos($url, $CFG->wwwroot) !== 0 || \local_oksigeniaaty\local\browserpages::matches($url),
        ];
    }
    return $shortcuts;
}

/**
 * Whether an account is administrator-level: a site admin or anyone who can change the site's configuration. Such
 * accounts never get a passwordless app token.
 *
 * @param int $userid The user id.
 * @return bool
 */
function local_oksigeniaaty_is_admin_account(int $userid): bool {
    return is_siteadmin($userid) || has_capability('moodle/site:config', context_system::instance(), $userid);
}

/**
 * Whether someone may use Aty: another plugin can say no through <component>_oksigeniaaty_user_allowed(int $userid): bool in
 * its lib.php, for example where a plan of a shared site does not include the app. One that fails does not close the door.
 *
 * @param int $userid The user id.
 * @return bool
 */
function local_oksigeniaaty_user_allowed(int $userid): bool {
    foreach (get_plugins_with_function('oksigeniaaty_user_allowed') as $plugins) {
        foreach ($plugins as $function) {
            try {
                if (!$function($userid)) {
                    return false;
                }
            } catch (\Throwable $e) {
                debugging('User allowed in the app: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
    }
    return true;
}

/**
 * Whether a user may use passwordless self-service sign-in (get their own link or QR).
 *
 * Gated by the selfservicecohorts setting: empty means everyone, otherwise only members of the listed cohorts. This
 * lets a site open self-service to, say, staff and older students only. Staff-issued links are not affected.
 *
 * @param int $userid The user id.
 * @return bool
 */
function local_oksigeniaaty_user_can_selfservice(int $userid): bool {
    global $DB;

    // Administrators never sign in without a password (token.php refuses them), so they are not offered it.
    if (local_oksigeniaaty_is_admin_account($userid) || !local_oksigeniaaty_user_allowed($userid)) {
        return false;
    }

    $setting = trim((string) get_config('local_oksigeniaaty', 'selfservicecohorts'));
    if ($setting === '') {
        return true;
    }

    $cohortids = array_values(array_filter(array_map('intval', explode(',', $setting))));
    if (empty($cohortids)) {
        return true;
    }

    [$insql, $params] = $DB->get_in_or_equal($cohortids, SQL_PARAMS_NAMED);
    $params['userid'] = $userid;

    return $DB->record_exists_select('cohort_members', "cohortid $insql AND userid = :userid", $params);
}

/**
 * The families' way into the app has just been turned on or off. The accounts it makes need the web service authentication:
 * on, it is turned on. Off, it stays as it is, because the accounts already made go on using it.
 *
 * @return void
 */
function local_oksigeniaaty_familyapp_changed(): void {
    if (get_config('local_oksigeniaaty', 'familyapp')) {
        \core\plugininfo\auth::enable_plugin('webservice', 1);
    }
}

/**
 * What the family plugin shows to whoever has just claimed a child's code: the way into the app. For an adult without an
 * account, their family's account, not made until the link is used. For an adult with a real account of the site (a
 * teacher who is also a parent), that account, and only to that account signed in here: a link that came by email can
 * be opened again from a history or a log, and never leads into a real account.
 *
 * @param stdClass $adult The adult of the family.
 * @param int $childuserid The child.
 * @param bool $proven Whether whoever claimed has shown the adult's account is theirs: signed in to it, or come through the
 *     link sent to its address.
 * @return array A list of ['label', 'url', 'note'].
 */
function local_oksigeniaaty_oksigeniafamily_links(stdClass $adult, int $childuserid, bool $proven = false): array {
    global $USER;
    if (!\local_oksigeniaaty\local\familyaccount::available()) {
        return [];
    }
    if ($adult->userid) {
        $user = core_user::get_user((int) $adult->userid);
        if (!$user || $user->deleted || $user->suspended) {
            return [];
        }
        if (!\local_oksigeniaaty\local\familyaccount::is_own($user)) {
            // A real account of the site, such as a teacher who is also a parent: into the app with it, but only when
            // whoever is here has shown it is theirs (signed in, or through the link sent to its address) and may have a
            // link of their own. Holding a child's code alone never leads into it.
            $signedin = isloggedin() && !isguestuser() && (int) $USER->id === (int) $user->id;
            $allowed = $proven && $signedin && !local_oksigeniaaty_is_admin_account((int) $user->id)
                && local_oksigeniaaty_user_can_selfservice((int) $user->id);
            if (!$allowed) {
                return [];
            }
            // Half an hour, as «Open in the app» from the site: not the day of a link sent by the centre, nor taking
            // its place.
            $key = \local_oksigeniaaty\local\loginkey::create((int) $user->id);
            return [[
                'label' => get_string('family:openapp', 'local_oksigeniaaty'),
                'url' => (new moodle_url('/local/oksigeniaaty/open.php', ['key' => $key]))->out(false),
                'note' => get_string('family:openappyours', 'local_oksigeniaaty', format_string(get_site()->shortname)),
            ]];
        }
    }

    return [[
        'label' => get_string('family:openapp', 'local_oksigeniaaty'),
        'url' => \local_oksigeniaaty\local\familyaccount::link((int) $adult->id),
        'note' => get_string('family:openappnote', 'local_oksigeniaaty'),
    ]];
}

/**
 * How «Open in the Aty app» offers the app here. On the phone, its button: a phone cannot scan its own screen. On a
 * computer, a QR to scan with the phone's camera: the button would look for the app on the computer. On a tablet, which
 * may have the app, both.
 *
 * @return string button, qr or both.
 */
function local_oksigeniaaty_link_mode(): string {
    switch (\core_useragent::get_device_type()) {
        case \core_useragent::DEVICETYPE_MOBILE:
            return 'button';
        case \core_useragent::DEVICETYPE_TABLET:
            return 'both';
        default:
            return 'qr';
    }
}

/**
 * The store of the visitor's phone: ios on an iPhone or an iPad, android on Android, '' when it cannot be told (a
 * computer, or an iPad whose Safari presents itself as a Mac). Then both stores are offered, the App Store first.
 *
 * @return string
 */
function local_oksigeniaaty_store_platform(): string {
    $useragent = (string) \core_useragent::get_user_agent_string();
    if (preg_match('/iPhone|iPad|iPod/', $useragent) === 1) {
        return 'ios';
    }
    if (preg_match('/Android/i', $useragent) === 1) {
        return 'android';
    }
    return '';
}

/**
 * Whether the visitor is on an iPhone or an iPad while the site has no App Store address: there is no app to offer them.
 * iPadOS's Safari can present itself as a Mac, and then it is taken for a computer, which is offered the QR.
 *
 * @return bool
 */
function local_oksigeniaaty_is_ios_without_app(): bool {
    $useragent = (string) \core_useragent::get_user_agent_string();

    return preg_match('/iPhone|iPad|iPod/', $useragent) === 1
        && trim((string) get_config('local_oksigeniaaty', 'iosstoreurl')) === '';
}

/**
 * Add a link to a user's own Aty sign-in page on their profile (self-service).
 *
 * @param \core_user\output\myprofile\tree $tree The profile tree.
 * @param stdClass $user The user whose profile is shown.
 * @param bool $iscurrentuser Whether it is the current user's own profile.
 * @param stdClass $course The course, if any.
 * @return void
 */
function local_oksigeniaaty_myprofile_navigation(
    \core_user\output\myprofile\tree $tree,
    $user,
    $iscurrentuser,
    $course
): void {
    if (!$iscurrentuser) {
        return;
    }

    $userid = (int) $user->id;

    // Whoever may send the app to others finds it here too: the site's administration is far for a secretary.
    if (has_capability('local/oksigeniaaty:issuelink', context_system::instance())) {
        $tree->add_node(new \core_user\output\myprofile\node(
            'miscellaneous',
            'oksigeniaatysendapp',
            get_string('sendapp:heading', 'local_oksigeniaaty'),
            null,
            new moodle_url('/local/oksigeniaaty/sendapp.php')
        ));
    }

    if (local_oksigeniaaty_user_can_selfservice($userid) && !local_oksigeniaaty_is_ios_without_app()) {
        $tree->add_node(new \core_user\output\myprofile\node(
            'miscellaneous',
            'oksigeniaatylink',
            get_string('mylink:nav', 'local_oksigeniaaty'),
            null,
            new moodle_url('/local/oksigeniaaty/mylink.php')
        ));
    }

    // Let a user who set a PIN clear it (the secure "forgot my PIN" path, since this needs their web password).
    if (\local_oksigeniaaty\local\pin::has_pin($userid)) {
        $tree->add_node(new \core_user\output\myprofile\node(
            'miscellaneous',
            'oksigeniaatyresetpin',
            get_string('resetpin:nav', 'local_oksigeniaaty'),
            null,
            new moodle_url('/local/oksigeniaaty/resetpin.php')
        ));
    }
}

/**
 * For «Your work», the dashboard block of the Oksigenia plugins: the door of the app, for whoever may send it.
 *
 * @param int $userid The person.
 * @return array Its door; none when the person may not send the app.
 */
function local_oksigeniaaty_oksigenia_work(int $userid): array {
    return \local_oksigeniaaty\local\work::for_user($userid);
}

/**
 * Turned on, make the site's H5P content playable in the app at once, without waiting for the task; turned off, put
 * download off again where this plugin turned it on.
 *
 * @return void
 */
function local_oksigeniaaty_h5pinapp_changed(): void {
    if (\local_oksigeniaaty\local\h5pinapp::enabled()) {
        \local_oksigeniaaty\local\h5pinapp::apply();
    } else {
        \local_oksigeniaaty\local\h5pinapp::undo();
    }
}

/**
 * The site status checks of the plugin (Site administration > Reports > Check system status).
 *
 * @return \core\check\check[]
 */
function local_oksigeniaaty_status_checks(): array {
    return [new \local_oksigeniaaty\check\appready(), new \local_oksigeniaaty\check\loginform()];
}

/**
 * Serves the picture of a suggestion (the kit «Suggestions»), only to whoever reads the suggestions.
 *
 * @param stdClass $course Not used.
 * @param stdClass|null $cm Not used.
 * @param context $context The context of the file (the system).
 * @param string $filearea The area of the pictures of the suggestions.
 * @param array $args The suggestion, then the path and the name.
 * @param bool $forcedownload Whether to force the download.
 * @param array $options More options.
 * @return bool False if it cannot be sent.
 */
function local_oksigeniaaty_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    global $USER;
    if ($context->contextlevel != CONTEXT_SYSTEM || $filearea !== \local_oksigeniaaty\local\proposals::AREA) {
        return false;
    }
    require_login();
    if (!\local_oksigeniaaty\local\proposals::can_read_id((int)$USER->id, (int)$args[0])) {
        return false;
    }
    $itemid = (int)array_shift($args);
    $file = get_file_storage()->get_file($context->id, 'local_oksigeniaaty', $filearea, $itemid, '/', array_pop($args));
    if (!$file || $file->is_directory()) {
        return false;
    }
    send_stored_file($file, 0, 0, $forcedownload, ['cacheability' => 'private'] + $options);
}

/**
 * The help of each named piece of this plugin's pages, for «I don't understand something» (the common kit): what a
 * person who rounds that piece reads first, before asking.
 *
 * @return array The name of the piece (its data-oks-anchor) => its help (cadena, a string of this plugin).
 */
function local_oksigeniaaty_oks_ayudas(): array {
    return [
        'sendapp.search' => ['cadena' => 'help:sendapp:search'],
        'sendapp.badge' => ['cadena' => 'help:sendapp:badge'],
        'sendapp.bar' => ['cadena' => 'help:sendapp:bar'],
        'sendapp.legend' => ['cadena' => 'help:sendapp:bar'],
        'sendapp.sendall' => ['cadena' => 'help:sendapp:sendall'],
        'centreqr.code' => ['cadena' => 'help:centreqr:code'],
        'centreqr.download' => ['cadena' => 'centreqr:hint'],
    ];
}
