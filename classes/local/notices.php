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

namespace local_oksigeniaaty\local;

/**
 * The notices of the app in two: what asks something of the person, first, and what is only for knowing.
 *
 * A notification that asks something (approve, answer, give back a book, hand in a task) is one the person has to act
 * on; the others only tell. The app shows the first as cards, each with the button to the place where it is done, and
 * its bell counts only them. Which kinds ask is said here for Moodle's own and for the plugins of Oksigenia, and any
 * plugin may say it of its own with a function in its lib.php, <component>_oksigeniaaty_notices(), which returns
 * ['service' => its short name, 'asks' => [eventtype => the words for several, with {$a}, or null]]. A kind nobody
 * names is only for knowing: that is the safe side, it never lights the bell.
 *
 * A notice says that something waited when it was sent, and it stays unread after the thing is done somewhere else (on the
 * web, by someone else of the team): the app would go on asking for what nobody has to do any more. For the kinds whose
 * plugin says in «Your work» (<component>_oksigenia_work(), the dashboard block's contract) what waits now, and with a
 * line to the very page the notice goes to, the notices close by themselves: once the plugin has no line to that page for
 * the person, they are marked as read, on opening the app and every ten minutes, so they leave the web's bell too. While
 * the thing waits, its card says what the plugin says now («1 sending waits for your approval»), not how many notices
 * came. A notice younger than twenty minutes is left alone, as a plugin may keep its figures for a while, and a plugin
 * that cannot say (no «Your work», a failure, no door of the person's) leaves its notices as they are: not knowing is not
 * the same as nothing waiting. Which kinds close so is said here for Oksigenia's, and a plugin may say it of its own with
 * 'settles' => [eventtype, ...] in <component>_oksigeniaaty_notices().
 *
 * @package    local_oksigeniaaty
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notices {
    /**
     * @var array<string, array<string, bool>> The kinds that ask something, by component and eventtype: true when this
     *     plugin has the words for several of them (notices:many:<component>:<eventtype>).
     */
    private const ASKS = [
        'moodle' => ['courserequested' => true, 'messagecontactrequests' => true],
        'tool_dataprivacy' => ['contactdataprotectionofficer' => true],
        'mod_assign' => ['assign_due_soon' => true, 'assign_overdue' => true, 'assign_due_digest' => false],
        'mod_quiz' => ['attempt_overdue' => false],
        'mod_feedback' => ['message' => false],
        'local_oksigeniameals' => [
            'choosingopen' => true, 'choosingreminder' => true, 'dayrequest' => true, 'dietlist' => false,
            'familyanswers' => true, 'lightwaiting' => false, 'menumissing' => false, 'proposal' => true,
            'sendsheld' => true,
        ],
        'local_oksigeniaeguahe' => [
            'detailsready' => true, 'listheld' => false, 'newfamily' => true, 'renewalasked' => false, 'proposal' => true,
        ],
        'local_oksigeniaayvurenda' => [
            'bankreturn' => false, 'holdready' => false, 'overdue' => true, 'readersheld' => false, 'stafftodo' => false,
            'yearreturn' => false, 'proposal' => true,
        ],
        'local_oksigeniamarandu' => ['chat' => true, 'wachannel' => false, 'proposal' => true],
        'local_oksigeniafamily' => ['consent' => true, 'consentconflict' => true, 'proposal' => true],
        'local_oksigeniahechauka' => ['proposal' => true],
        'local_oksigeniaaty' => ['proposal' => true],
        'local_oksigeniatesape' => ['proposal' => true],
        'local_oksigeniaclasstools' => ['proposal' => true],
        'block_oksigeniatembiapo' => ['proposal' => true],
        'block_oksigeniaaravo' => ['proposal' => true],
    ];

    /** @var string[] Moodle's own kinds by what they are about: the short name of their «service». */
    private const CORE_SERVICES = [
        'newlogin' => 'account', 'coursecontentupdated' => 'courses', 'coursecompleted' => 'courses',
        'enrolcoursewelcomemessage' => 'courses', 'courserequested' => 'courses', 'courserequestapproved' => 'courses',
        'courserequestrejected' => 'courses', 'badgerecipientnotice' => 'badges', 'badgecreatornotice' => 'badges',
        'gradenotifications' => 'grades', 'messagecontactrequests' => 'messages',
    ];

    /**
     * @var array<string, string[]> The kinds that close by themselves once «Your work» of their plugin has no line to
     *     their page for the person: the notice and that line go to the same page and to the same people (Meals 0.154.0,
     *     Eguahe 0.171.0). Not the ones whose line goes to one page for several notices of different pages, such as the
     *     days asked for in the canteen, whose line opens only the first day.
     */
    private const SETTLE = [
        'local_oksigeniameals' => ['familyanswers', 'sendsheld'],
        'local_oksigeniaeguahe' => ['detailsready'],
    ];

    /** @var int Seconds a notice is left alone before it can close by itself: a plugin may keep its figures a while. */
    public const YOUNG = 1200;

    /** @var int The most unread notices that groups() reads: a pile of old ones does not make the call slow. */
    private const MOST = 500;

    /** @var array|null The catalogue of this request: the plugins are asked once. */
    private static ?array $catalogue = null;

    /** @var array|null What the plugins said of their own notices, in this request. */
    private static ?array $declared = null;

    /** @var array<string, array|null> What waits now, by plugin and person, in this request: see waiting(). */
    private static array $waiting = [];

    /** @var callable|null Who gives the doors of «Your work» in place of the plugins, in tests. */
    private static $source = null;

    /**
     * The kinds that ask something, with whether there are words for several: Moodle's and Oksigenia's, and what each
     * plugin says of its own.
     *
     * @return array<string, array<string, string|null>> component => [eventtype => the words for several, or null]
     */
    public static function catalogue(): array {
        if (self::$catalogue !== null) {
            return self::$catalogue;
        }
        $catalogue = [];
        foreach (self::ASKS as $component => $kinds) {
            foreach ($kinds as $eventtype => $many) {
                $catalogue[$component][$eventtype] = $many ? self::many_string($component, $eventtype) : null;
            }
        }
        foreach (self::declared() as $component => $declared) {
            $catalogue[$component] = [];
            foreach ((array) ($declared['asks'] ?? []) as $eventtype => $many) {
                $catalogue[$component][(string) $eventtype] = $many === null ? null : (string) $many;
            }
        }

        return self::$catalogue = array_filter($catalogue);
    }

    /**
     * Forget the catalogue of this request, so that the plugins are asked again (in tests).
     */
    public static function reset(): void {
        self::$catalogue = null;
        self::$declared = null;
        self::$waiting = [];
        self::$source = null;
    }

    /**
     * Who gives the doors of «Your work» in place of the plugins, in tests: a function of (component, userid) that
     * returns the doors, as <component>_oksigenia_work() does.
     *
     * @param callable|null $source The function, or null for the plugins themselves.
     */
    public static function use_work(?callable $source): void {
        self::$source = $source;
        self::$waiting = [];
    }

    /**
     * Whether a kind of notification asks something of whoever gets it.
     *
     * @param string $component The component that sent it.
     * @param string $eventtype Its name in the component.
     * @return bool
     */
    public static function asks(string $component, string $eventtype): bool {
        return array_key_exists($eventtype, self::catalogue()[$component] ?? []);
    }

    /**
     * How many unread notices ask something of a person: the app's bell.
     *
     * @param int $userid The person.
     * @return int
     */
    public static function count(int $userid): int {
        global $DB;

        [$where, $params] = self::where_asks();
        if ($where === '') {
            return 0;
        }
        self::settle($userid);
        [$settles, $settleparams] = self::where_settles();
        if (
            $settles !== '' && $DB->record_exists_select(
                'notifications',
                "useridto = :userid AND timeread IS NULL AND ($settles)",
                ['userid' => $userid] + $settleparams
            )
        ) {
            // Some of them say what waits now and not how many notices came: the bell counts as the cards do.
            return (int) array_sum(array_column(self::groups($userid), 'count'));
        }

        return $DB->count_records_select(
            'notifications',
            "useridto = :userid AND timeread IS NULL AND ($where)",
            ['userid' => $userid] + $params
        );
    }

    /**
     * The unread notices that ask something of a person, one group for each kind, the newest first. A group says what
     * it is in one line and where it is done: one place, or the places, each with its own notices.
     *
     * For a kind that closes by itself, what is done has left already, and the group says what waits now as its plugin
     * says it: its line's words and how many things, in place of how many notices came.
     *
     * @param int $userid The person.
     * @return array[] component, eventtype, service, logo, headline, count, timecreated, ids, places (url, label,
     *     subject, timecreated, ids), notices (id, subject, timecreated)
     */
    public static function groups(int $userid): array {
        global $DB;

        [$where, $params] = self::where_asks();
        if ($where === '') {
            return [];
        }
        self::settle($userid);
        $rows = $DB->get_records_select(
            'notifications',
            "useridto = :userid AND timeread IS NULL AND ($where)",
            ['userid' => $userid] + $params,
            'timecreated DESC, id DESC',
            'id, component, eventtype, subject, contexturl, contexturlname, timecreated',
            0,
            self::MOST
        );

        $catalogue = self::catalogue();
        $groups = [];
        foreach ($rows as $row) {
            $key = $row->component . '/' . $row->eventtype;
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'component' => (string) $row->component,
                    'eventtype' => (string) $row->eventtype,
                    'service' => self::service((string) $row->component, (string) $row->eventtype),
                    'logo' => self::logo((string) $row->component),
                    'timecreated' => (int) $row->timecreated,
                    'ids' => [],
                    'places' => [],
                    'notices' => [],
                ];
            }
            $group = &$groups[$key];
            $group['ids'][] = (int) $row->id;
            $group['notices'][] = [
                'id' => (int) $row->id,
                'subject' => (string) $row->subject,
                'timecreated' => (int) $row->timecreated,
            ];
            $url = trim((string) $row->contexturl);
            if (!isset($group['places'][$url])) {
                // The newest of a place says it: its words and its link name are those of now.
                $group['places'][$url] = [
                    'url' => $url,
                    'label' => trim((string) $row->contexturlname),
                    'subject' => (string) $row->subject,
                    'timecreated' => (int) $row->timecreated,
                    'ids' => [],
                ];
            }
            $group['places'][$url]['ids'][] = (int) $row->id;
            unset($group);
        }

        foreach ($groups as &$group) {
            $count = count($group['ids']);
            $many = $catalogue[$group['component']][$group['eventtype']] ?? null;
            $group['places'] = array_values($group['places']);
            $words = '';
            $live = self::settles($group['component'], $group['eventtype'])
                ? self::waiting($group['component'], $userid) : null;
            if ($live !== null) {
                // What waits now, place by place; a place with no line yet (a notice just come) counts its notices.
                $count = 0;
                foreach ($group['places'] as &$place) {
                    $line = $live[self::page($place['url'])] ?? null;
                    if ($line === null) {
                        $count += count($place['ids']);
                        continue;
                    }
                    $count += $line['count'];
                    if ($line['text'] !== '') {
                        $place['subject'] = $line['text'];
                    }
                }
                unset($place);
                if (count($group['places']) === 1) {
                    $words = $live[self::page($group['places'][0]['url'])]['text'] ?? '';
                }
            }
            $group['count'] = $count;
            if ($words !== '') {
                $group['headline'] = $words;
            } else if ($count === 1) {
                $group['headline'] = $group['notices'][0]['subject'];
            } else if ($many !== null && $many !== '') {
                $group['headline'] = str_replace('{$a}', (string) $count, $many);
            } else {
                // No words for several: what kind of notice it is, as the person's preferences call it.
                $group['headline'] = self::kind_name($group['component'], $group['eventtype'])
                    ?? $group['notices'][0]['subject'];
            }
        }
        unset($group);

        return array_values($groups);
    }

    /**
     * The kinds of notification a person has, said for the app: whether each asks something, its service and its logo.
     *
     * @param int $userid The person.
     * @return array[] component, eventtype, asks, service, logo
     */
    public static function kinds(int $userid): array {
        global $DB;

        $rows = $DB->get_recordset_sql(
            "SELECT DISTINCT component, eventtype
               FROM {notifications}
              WHERE useridto = :userid",
            ['userid' => $userid]
        );
        $kinds = [];
        foreach ($rows as $row) {
            $component = (string) $row->component;
            $eventtype = (string) $row->eventtype;
            $kinds[] = [
                'component' => $component,
                'eventtype' => $eventtype,
                'asks' => self::asks($component, $eventtype),
                'service' => self::service($component, $eventtype),
                'logo' => self::logo($component),
            ];
        }
        $rows->close();

        return $kinds;
    }

    /**
     * A notice of a person back to unread, to keep it for later.
     *
     * @param int $userid The person, who has to be the one it was sent to.
     * @param int $notificationid The notice.
     * @return bool Whether it was the person's and is now unread.
     */
    public static function unread(int $userid, int $notificationid): bool {
        global $DB;

        if (!$DB->record_exists('notifications', ['id' => $notificationid, 'useridto' => $userid])) {
            return false;
        }
        $DB->set_field('notifications', 'timeread', null, ['id' => $notificationid, 'useridto' => $userid]);

        return true;
    }

    /**
     * Whether the notices of a kind close by themselves once their plugin no longer has them waiting: said here for
     * Oksigenia's, or by the plugin with 'settles' in <component>_oksigeniaaty_notices(). Only for a kind that asks.
     *
     * @param string $component The component that sent it.
     * @param string $eventtype Its name in the component.
     * @return bool
     */
    public static function settles(string $component, string $eventtype): bool {
        $declared = self::declared()[$component] ?? null;
        $kinds = is_array($declared) && array_key_exists('settles', $declared)
            ? array_map('strval', array_values((array) $declared['settles']))
            : (self::SETTLE[$component] ?? []);

        return in_array($eventtype, $kinds, true) && self::asks($component, $eventtype);
    }

    /**
     * What waits now for a person in a plugin, as its «Your work» says it: by page, how many things and the words of its
     * line. The lines of what waits (alerts), and the shortcuts with something behind them where no line goes.
     *
     * @param string $component The plugin.
     * @param int $userid The person.
     * @return array<string, array>|null page (see page()) => ['count' => int, 'text' => string]; null when it cannot be
     *     known: the plugin has no «Your work», it failed, or it gave the person no door.
     */
    public static function waiting(string $component, int $userid): ?array {
        $key = $component . '/' . $userid;
        if (array_key_exists($key, self::$waiting)) {
            return self::$waiting[$key];
        }
        $doors = null;
        try {
            if (self::$source !== null) {
                $doors = (self::$source)($component, $userid);
            } else {
                // Moodle 4.5 throws for a plugin that is not installed, where 5.x says there is no function.
                $function = \core_component::get_component_directory($component)
                    ? component_callback_exists($component, 'oksigenia_work') : false;
                $doors = $function ? $function($userid) : null;
            }
        } catch (\Throwable $e) {
            debugging('The notices, «Your work» of ' . $component . ': ' . $e->getMessage(), DEBUG_DEVELOPER);
            $doors = null;
        }
        if (!is_array($doors) || !$doors) {
            return self::$waiting[$key] = null;
        }

        $pages = [];
        $behind = [];
        foreach ($doors as $door) {
            if (!is_array($door)) {
                continue;
            }
            foreach (is_array($door['alerts'] ?? null) ? $door['alerts'] : [] as $alert) {
                $page = is_array($alert) ? self::page((string) ($alert['url'] ?? '')) : '';
                if ($page === '') {
                    continue;
                }
                // The first line to a page says it, as a title: without the full stop of a sentence.
                $text = $pages[$page]['text'] ?? '';
                if ($text === '') {
                    $text = html_entity_decode(strip_tags((string) ($alert['text'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $text = (string) preg_replace('/(?<!\.)\.$/u', '', trim($text));
                }
                $pages[$page] = [
                    'count' => ($pages[$page]['count'] ?? 0) + max(1, (int) ($alert['count'] ?? 1)),
                    'text' => $text,
                ];
            }
            foreach (is_array($door['actions'] ?? null) ? $door['actions'] : [] as $action) {
                $count = is_array($action) ? (int) ($action['count'] ?? 0) : 0;
                $page = $count > 0 ? self::page((string) ($action['url'] ?? '')) : '';
                if ($page !== '') {
                    $behind[$page] = max($behind[$page] ?? 0, $count);
                }
            }
        }
        foreach ($behind as $page => $count) {
            $pages[$page] ??= ['count' => $count, 'text' => ''];
        }

        return self::$waiting[$key] = $pages;
    }

    /**
     * A page as a notice and a line of «Your work» are compared: the address without its anchor and with its parameters
     * in order, so that the same page with its parameters said in another order is the same.
     *
     * @param string $url The address.
     * @return string The page, or empty when there is none.
     */
    public static function page(string $url): string {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        try {
            $moodleurl = new \moodle_url($url);
        } catch (\Throwable $e) {
            return '';
        }
        $params = $moodleurl->params();
        ksort($params);

        return $moodleurl->out_omit_querystring() . ($params ? '?' . http_build_query($params, '', '&') : '');
    }

    /**
     * The notices of a person that asked something already done close: those of the kinds that close by themselves,
     * older than YOUNG, whose page the plugin's «Your work» no longer has for the person. They are marked as read, as if
     * the person had seen them, so they leave the web's bell too.
     *
     * @param int $userid The person.
     * @param int|null $now The time, now if not given.
     * @return int How many closed.
     */
    public static function settle(int $userid, ?int $now = null): int {
        global $DB;

        [$where, $params] = self::where_settles();
        if ($where === '' || $userid <= 0) {
            return 0;
        }
        $now = $now ?? time();
        $rows = $DB->get_records_select(
            'notifications',
            "useridto = :userid AND timeread IS NULL AND timecreated <= :young AND ($where)",
            ['userid' => $userid, 'young' => $now - self::YOUNG] + $params,
            'id',
            'id, useridfrom, useridto, component, eventtype, contexturl, timeread',
            0,
            self::MOST
        );
        $closed = 0;
        foreach ($rows as $row) {
            $page = self::page((string) $row->contexturl);
            $waiting = $page === '' ? null : self::waiting((string) $row->component, $userid);
            if ($waiting === null || isset($waiting[$page])) {
                continue;
            }
            \core_message\api::mark_notification_as_read($row, $now);
            $closed++;
        }

        return $closed;
    }

    /**
     * The notices of everyone that asked something already done close, as settle() does for one person: the
     * scheduled task, so that they also leave the web's bell of whoever does not open the app.
     *
     * @param int|null $now The time, now if not given.
     * @return int How many closed.
     */
    public static function settle_all(?int $now = null): int {
        global $DB;

        [$where, $params] = self::where_settles();
        if ($where === '') {
            return 0;
        }
        $now = $now ?? time();
        $userids = $DB->get_fieldset_select(
            'notifications',
            'DISTINCT useridto',
            "timeread IS NULL AND timecreated <= :young AND ($where)",
            ['young' => $now - self::YOUNG] + $params
        );
        $closed = 0;
        foreach ($userids as $userid) {
            $closed += self::settle((int) $userid, $now);
        }
        // A long round does not keep what each plugin said of everyone.
        self::$waiting = [];

        return $closed;
    }

    /**
     * The short name of the service a kind of notice comes from: «Dining hall», «Library», «Courses».
     *
     * @param string $component The component.
     * @param string $eventtype The kind, for Moodle's own.
     * @return string
     */
    public static function service(string $component, string $eventtype): string {
        $sm = get_string_manager();
        $declared = self::declared()[$component]['service'] ?? null;
        if (is_string($declared) && trim($declared) !== '') {
            return trim($declared);
        }
        if ($component === 'moodle' || $component === 'core') {
            return get_string('notices:service:core:' . (self::CORE_SERVICES[$eventtype] ?? 'site'), 'local_oksigeniaaty');
        }
        if ($sm->string_exists('notices:service:' . $component, 'local_oksigeniaaty')) {
            return get_string('notices:service:' . $component, 'local_oksigeniaaty');
        }
        if (str_starts_with($component, 'mod_') && $sm->string_exists('modulename', $component)) {
            return get_string('modulename', $component);
        }
        if ($sm->string_exists('pluginname', $component)) {
            return get_string('pluginname', $component);
        }

        return get_string('notices:service:core:site', 'local_oksigeniaaty');
    }

    /**
     * The logo of a plugin, its own pix/icon, or empty when it has none: the app then draws one of its own.
     *
     * @param string $component The component.
     * @return string The address of the picture, or empty.
     */
    public static function logo(string $component): string {
        global $OUTPUT;

        if ($component === 'moodle' || $component === 'core' || str_starts_with($component, 'mod_')) {
            return '';
        }
        $dir = \core_component::get_component_directory($component);
        if (!$dir || (!is_file($dir . '/pix/icon.svg') && !is_file($dir . '/pix/icon.png'))) {
            return '';
        }

        return $OUTPUT->image_url('icon', $component)->out(false);
    }

    /**
     * The name of a kind of notice as the preferences call it, «messageprovider:<eventtype>» of its component.
     *
     * @param string $component The component.
     * @param string $eventtype The kind.
     * @return string|null
     */
    private static function kind_name(string $component, string $eventtype): ?string {
        if (!get_string_manager()->string_exists('messageprovider:' . $eventtype, $component)) {
            return null;
        }

        return get_string('messageprovider:' . $eventtype, $component);
    }

    /**
     * The words for several notices of a kind, with {$a} for how many.
     *
     * @param string $component The component.
     * @param string $eventtype The kind.
     * @return string|null
     */
    private static function many_string(string $component, string $eventtype): ?string {
        $identifier = $eventtype === 'proposal' ? 'notices:many:proposal' : 'notices:many:' . $component . ':' . $eventtype;
        if (!get_string_manager()->string_exists($identifier, 'local_oksigeniaaty')) {
            return null;
        }

        return get_string($identifier, 'local_oksigeniaaty', '{$a}');
    }

    /**
     * What the plugins say of their own notices, by component.
     *
     * @return array<string, array> component => ['service' => ?string, 'asks' => [eventtype => ?string]]
     */
    private static function declared(): array {
        if (self::$declared !== null) {
            return self::$declared;
        }
        $declared = [];
        foreach (get_plugins_with_function('oksigeniaaty_notices') as $plugintype => $plugins) {
            foreach ($plugins as $pluginname => $function) {
                try {
                    $said = $function();
                } catch (\Throwable $e) {
                    // One plugin that fails does not take the notices down.
                    debugging(
                        'oksigeniaaty_notices of ' . $plugintype . '_' . $pluginname . ': ' . $e->getMessage(),
                        DEBUG_DEVELOPER
                    );
                    continue;
                }
                if (is_array($said)) {
                    $declared[$plugintype . '_' . $pluginname] = $said;
                }
            }
        }

        return self::$declared = $declared;
    }

    /**
     * The part of a query on {notifications} that keeps the kinds that ask something.
     *
     * @return array [sql, params], an empty sql when no kind asks
     */
    private static function where_asks(): array {
        global $DB;

        $parts = [];
        $params = [];
        $i = 0;
        foreach (self::catalogue() as $component => $kinds) {
            $i++;
            [$in, $inparams] = $DB->get_in_or_equal(array_keys($kinds), SQL_PARAMS_NAMED, 'askk' . $i . '_');
            $parts[] = "(component = :askc$i AND eventtype $in)";
            $params['askc' . $i] = $component;
            $params += $inparams;
        }

        return [implode(' OR ', $parts), $params];
    }

    /**
     * The part of a query on {notifications} that keeps the kinds that close by themselves.
     *
     * @return array [sql, params], an empty sql when no kind does
     */
    private static function where_settles(): array {
        global $DB;

        $parts = [];
        $params = [];
        $i = 0;
        foreach (self::catalogue() as $component => $kinds) {
            $settle = array_values(array_filter(
                array_map('strval', array_keys($kinds)),
                fn(string $eventtype): bool => self::settles((string) $component, $eventtype)
            ));
            if (!$settle) {
                continue;
            }
            $i++;
            [$in, $inparams] = $DB->get_in_or_equal($settle, SQL_PARAMS_NAMED, 'setk' . $i . '_');
            $parts[] = "(component = :setc$i AND eventtype $in)";
            $params['setc' . $i] = $component;
            $params += $inparams;
        }

        return [implode(' OR ', $parts), $params];
    }
}
