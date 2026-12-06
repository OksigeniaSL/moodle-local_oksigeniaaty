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
        'mod_assign' => ['assign_due_soon' => false, 'assign_overdue' => false, 'assign_due_digest' => false],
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

    /** @var int The most unread notices that groups() reads: a pile of old ones does not make the call slow. */
    private const MOST = 500;

    /** @var array|null The catalogue of this request: the plugins are asked once. */
    private static ?array $catalogue = null;

    /** @var array|null What the plugins said of their own notices, in this request. */
    private static ?array $declared = null;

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
            $group['count'] = $count;
            $group['places'] = array_values($group['places']);
            if ($count === 1) {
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
}
