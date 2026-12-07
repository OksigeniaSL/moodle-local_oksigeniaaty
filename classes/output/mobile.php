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
 * Output for the Moodle app.
 *
 * @package    local_oksigeniaaty
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_oksigeniaaty\output;

use local_oksigeniaaty\local\channels;
use local_oksigeniaaty\local\freshness;
use local_oksigeniaaty\local\homecards;
use local_oksigeniaaty\local\template;
use local_oksigeniaaty\local\yourwork;

/**
 * Builds what the app shows: for now, the per-site home tab.
 */
class mobile {
    /** @var int How long before a class it shows as about to start, with its way in. */
    private const SOON = 30 * MINSECS;

    /** @var int The most courses the home lists when the app has no tab "My courses"; "See all" leads to the rest. */
    private const HOME_COURSES = 8;

    /** @var int The first Oksigenia Family whose name a person goes by can be trusted for the greeting (0.3.49-dev). */
    private const FAMILY_NAMES = 2026120504;

    /**
     * The home tab of the site: a low band of the brand with the greeting and a line that says the day, the children of an
     * adult of a family, "Today" first (what is about to start, with "Join"; what there is to do; what is left of today),
     * «Your work» for whoever runs something, what other plugins add, what comes next and the shortcuts the tab bar does
     * not have.
     *
     * The server decides what is starting when it draws the home; the app asks for it again when it opens and when the
     * home is refreshed. A home no longer recent says when it was made (freshness).
     *
     * @param array $args The arguments the app sends (site URL, user id, language...).
     * @return array The template, javascript and data the app expects.
     */
    public static function mobile_home(array $args): array {
        global $OUTPUT, $CFG, $USER;

        require_once($CFG->dirroot . '/local/oksigeniaaty/lib.php');

        // Whoever entered Aty with a password, on a plan without the app. The official app stays as it is.
        if (($args['appid'] ?? '') === \local_oksigeniaaty\api::ATY_PACKAGE && !local_oksigeniaaty_user_allowed((int) $USER->id)) {
            return [
                'templates' => [
                    [
                        'id' => 'main',
                        'html' => $OUTPUT->render_from_template('local_oksigeniaaty/mobile_notallowed', template::inert([
                            'message' => get_string('appnotallowed', 'local_oksigeniaaty'),
                            'url' => $CFG->wwwroot,
                        ], true)),
                    ],
                ],
                'javascript' => '',
                'otherdata' => [],
            ];
        }

        // The brand's logo, small, in the band; the centre's name is already in the header above it.
        $logourl = (string) get_config('local_oksigeniaaty', 'homelogourl');
        // In a site shared by several schools or libraries, the home is the user's own one's.
        $brand = \local_oksigeniaaty\local\brand::for_user((int) $USER->id);
        if ($brand !== null) {
            $logourl = \local_oksigeniaaty\local\brand::logo_for_app($brand['logo'], (int) $USER->id);
        }
        $now = time();
        $events = self::events($now);
        $starting = self::starting_now($now);
        [$today, $upcoming] = self::split_events($events, array_column($starting, 'id'));
        $grading = self::grading();
        $unread = self::unread();
        $children = self::children();
        // What other plugins add for this user, each of their texts already inert; what asks for something to do goes to
        // "Today".
        $cardsfailed = false;
        $cards = homecards::for_user((int) $USER->id, $cardsfailed);
        [$shown, $todo] = homecards::on_home($cards, $now);
        $name = self::greeting_name($USER);
        // A family's account greets in a line, low, with the day: what it has to do comes right under it.
        $familyonly = $children !== null && \local_oksigeniaaty\local\familyaccount::is_own($USER);
        if ($familyonly) {
            // Those who came in before 0.6.0: their sign-in did not say it.
            \local_oksigeniaaty\local\familyaccount::came_in($USER);
        }
        // «Your work»: the panel of the dashboard block of the Oksigenia plugins, for whoever runs something.
        $workfailed = false;
        $work = $familyonly ? null : yourwork::for_user((int) $USER->id, $workfailed);
        // Nothing and not knowing are not the same: when something could not be asked, the home does not say «nothing».
        $unsure = $cardsfailed || $workfailed || !empty($work['unsure']);

        $data = template::inert([
            'logourl' => $logourl,
            'greeting' => $name !== ''
                ? get_string('home:greeting', 'local_oksigeniaaty', $name)
                : get_string('home:hello', 'local_oksigeniaaty'),
            // An adult of a family with an account of their own says here, too, how they want to be called.
            'greetingurl' => !$familyonly && self::is_family_adult((int) $USER->id) ? self::name_page() : '',
            'namechange' => get_string('family:namechange', 'local_oksigeniaaty'),
            'familyheading' => get_string('family:heading', 'local_oksigeniaaty'),
            'familyonly' => $familyonly,
            // A family's home has no line of the day: it says it on its own.
            'unsure' => $familyonly && $cardsfailed ? get_string('family:unsure', 'local_oksigeniaaty') : '',
            'saludo' => [
                'hello' => $name !== '' ? get_string('home:greeting', 'local_oksigeniaaty', $name)
                    : get_string('home:hello', 'local_oksigeniaaty'),
                // A touch on the greeting: «What should we call you?», on the family's page (Oksigenia Family 0.3.48).
                'nameurl' => self::name_page(),
                'namechange' => get_string('family:namechange', 'local_oksigeniaaty'),
                'day' => trim(userdate(time(), get_string('family:saludoday', 'local_oksigeniaaty'))),
            ],
            'childrenheading' => get_string('family:children', 'local_oksigeniaaty'),
            'hasfamily' => $children !== null,
            'children' => $children ?? [],
            'haschildren' => !empty($children),
            'familyaddname' => get_string('family:add', 'local_oksigeniaaty'),
            // Another adult of the household (a partner, a grandparent) joins the same family from a QR on this phone.
            'caninvite' => !empty($children) && method_exists(\local_oksigeniafamily\output\mobile::class, 'mobile_invite_view'),
            'invitename' => get_string('family:invite', 'local_oksigeniaaty'),
            // Where the family gets the centre's notices, while there is somewhere left to connect.
            'channelscard' => $children !== null ? channels::home_card($USER) : null,
            'todayheading' => get_string($familyonly ? 'family:todo' : 'home:today', 'local_oksigeniaaty'),
            'starting' => $starting,
            'joinlabel' => get_string('home:join', 'local_oksigeniaaty'),
            'today' => $today,
            'hastoday' => $starting || $todo || $today || $unread > 0,
            'hasunread' => $unread > 0,
            'unread' => $unread,
            'unreadlabel' => get_string('home:unread', 'local_oksigeniaaty'),
            'messagesname' => get_string('home:messages', 'local_oksigeniaaty'),
            'messagesurl' => (new \moodle_url('/message/index.php'))->out(false),
            'gradingheading' => get_string('home:tograde', 'local_oksigeniaaty'),
            'grading' => $grading,
            'hasgrading' => !empty($grading),
            'eventsheading' => get_string('home:upcoming', 'local_oksigeniaaty'),
            'events' => $upcoming,
            'hasevents' => !empty($upcoming),
            'shortcutsheading' => get_string('home:shortcuts', 'local_oksigeniaaty'),
            'opensoutside' => get_string('home:opensoutside', 'local_oksigeniaaty'),
        ]);
        $data['dayline'] = template::inert(self::day_line(
            $todo,
            $starting,
            $today,
            $unread,
            $grading,
            $events,
            $now,
            $work !== null ? $work['total'] : 0,
            $unsure
        ));
        $data['work'] = $work === null ? null : [
            'heading' => template::inert(get_string('yourwork:heading', 'local_oksigeniaaty')),
            'seeall' => template::inert(get_string('home:seeall', 'local_oksigeniaaty')),
            // The doors' lines of state in whole parts, never cut with «…»; the whole lines are behind «See all».
            'short' => true,
        ] + $work;
        $data['todo'] = $todo;
        $data['cards'] = $shown;
        // The course cards left the home for the tab "My courses"; where the app has no such tab, they come back.
        if (!self::app_has_my_courses()) {
            $courses = self::courses_card();
            if ($courses !== null) {
                array_unshift($data['cards'], $courses);
            }
        }

        // Never through inert(): its braces are the object the template binds. From the children as they were, so that a
        // child's key reaches the page as it is.
        foreach ($children ?? [] as $index => $child) {
            $data['children'][$index]['argsjson'] = json_encode($child['args']);
            unset($data['children'][$index]['args']);
        }

        // The shortcuts the tab bar does not have already, the plugins' tiles and writing to a course.
        $shortcuts = template::inert(self::off_the_tabs(local_oksigeniaaty_get_shortcuts()));
        // A plugin with a door in «Your work» does not have its tile too: one way in, not two.
        $indoors = $work !== null ? array_flip($work['components']) : [];
        foreach ($cards as $card) {
            if ($card['tile'] !== null && !isset($indoors[$card['component']])) {
                $shortcuts[] = $card['tile'];
            }
        }
        if ($familyonly) {
            // A family's own account cannot enter the site's web pages, from the site's shortcuts or from a plugin's tile:
            // only what leads outside it (the school's website) and the pages of the plugins in the app.
            $shortcuts = \local_oksigeniaaty\local\familyaccount::outside_site($shortcuts);
        }
        // Whoever may post in a course's announcements, whatever their role is called.
        if (self::writable_classes(1)) {
            $label = get_string('compose:title', 'local_oksigeniaaty');
            $shortcuts[] = template::inert(['label' => $label, 'icon' => 'fas-pen-to-square']) + [
                'ispage' => true,
                'component' => 'local_oksigeniaaty',
                'method' => 'mobile_compose',
                'pagetitle' => template::inert($label),
                // Never through inert(): its braces are the object the template binds.
                'argsjson' => '{}',
            ];
        }
        $data['shortcuts'] = $shortcuts;
        $data['hasshortcuts'] = !empty($shortcuts);
        $data['since'] = freshness::line($now);

        return [
            'templates' => [
                [
                    'id' => 'main',
                    'html' => $OUTPUT->render_from_template('local_oksigeniaaty/mobile_home', $data),
                ],
            ],
            'javascript' => freshness::JS,
            'otherdata' => ['atydue' => $data['since']['due']],
        ];
    }

    /**
     * The whole of «Your work», behind its «See all» on the home: everything waiting to be sorted out, then each service
     * with its shortcuts.
     *
     * @param array $args The arguments the app sends.
     * @return array The template, javascript and data the app expects.
     */
    public static function mobile_work(array $args): array {
        global $OUTPUT, $USER;

        $failed = false;
        $work = yourwork::for_user((int) $USER->id, $failed);
        $data = template::inert([
            'alertsheading' => get_string('yourwork:alerts', 'local_oksigeniaaty'),
            'servicesheading' => get_string('yourwork:services', 'local_oksigeniaaty'),
            'none' => get_string($failed ? 'yourwork:unsure' : 'yourwork:none', 'local_oksigeniaaty'),
        ]) + [
            'hasdoors' => $work !== null,
            'hasalerts' => $work !== null && $work['hasalerts'],
            'alerts' => $work['alerts'] ?? [],
            'groups' => $work['groups'] ?? [],
            'beyondlabel' => $work['beyondlabel'] ?? '',
            'beyondurl' => $work['beyondurl'] ?? '',
            'doors' => $work['doors'] ?? [],
            'since' => freshness::line(time()),
        ];

        return [
            'templates' => [
                [
                    'id' => 'main',
                    'html' => $OUTPUT->render_from_template('local_oksigeniaaty/mobile_work', $data),
                ],
            ],
            'javascript' => freshness::JS,
            'otherdata' => ['atydue' => $data['since']['due']],
        ];
    }

    /**
     * "Your agenda on your phone": subscribe the phone's calendar app to the user's Moodle calendar, so due dates,
     * classes and events show there and keep up to date on their own.
     *
     * It uses Moodle's own calendar export (the user's private feed), offered as Google Calendar's subscription link,
     * as the standard webcal link that other calendar apps open, and as the plain address for apps that ask for it.
     * Google's link (calendar/r?cid=) is not documented by Google; the plain address is the fallback.
     *
     * @param array $args The arguments the app sends.
     * @return array The template, javascript and data the app expects.
     */
    public static function mobile_calendar(array $args): array {
        global $CFG, $OUTPUT, $USER;

        require_once($CFG->dirroot . '/calendar/lib.php');

        $data = [
            'enabled' => !empty($CFG->enablecalendarexport),
            'intro' => get_string('calendarapp:intro', 'local_oksigeniaaty', format_string(get_site()->shortname)),
        ];
        if ($data['enabled']) {
            $feed = new \moodle_url('/calendar/export_execute.php', [
                'userid' => $USER->id,
                'authtoken' => calendar_get_export_token($USER),
                'preset_what' => 'all',
                'preset_time' => 'recentupcoming',
            ]);
            $address = $feed->out(false);
            $webcal = preg_replace('#^https?://#', 'webcal://', $address);
            $data += [
                'address' => $address,
                'webcalurl' => $webcal,
                'googleurl' => 'https://calendar.google.com/calendar/r?cid=' . rawurlencode($webcal),
            ];
        }
        $data = template::inert($data);

        return [
            'templates' => [
                [
                    'id' => 'main',
                    'html' => $OUTPUT->render_from_template('local_oksigeniaaty/mobile_calendar', $data),
                ],
            ],
            'javascript' => '',
            'otherdata' => [],
        ];
    }

    /**
     * Whether "Where to get your notices" shows on this site.
     *
     * @param array $args The arguments the app sends.
     * @return array What the app expects from an init method.
     */
    public static function channels_init(array $args): array {
        return [
            'templates' => [],
            'javascript' => '',
            'otherdata' => [],
            'disabled' => !channels::available(),
        ];
    }

    /**
     * What the app runs when it starts: a link to a page of an Oksigenia plugin that the app has no screen for, in a
     * notice or in a text, opens inside the app with the session started (app/mobile-links.js). Never in a menu.
     *
     * The paths that plugins want in the phone's browser go before the file, so the app needs nothing new to know them.
     *
     * @param array $args The arguments the app sends.
     * @return array The javascript; the handler itself stays disabled.
     */
    public static function links_init(array $args): array {
        global $CFG;

        $script = (string) file_get_contents($CFG->dirroot . '/local/oksigeniaaty/app/mobile-links.js');
        $paths = json_encode(\local_oksigeniaaty\local\browserpages::paths(), JSON_UNESCAPED_SLASHES);

        return [
            'templates' => [],
            'javascript' => $script === '' ? '' : 'var atyBrowserPaths = ' . $paths . ";\n" . $script,
            'otherdata' => [],
            'disabled' => true,
        ];
    }

    /**
     * "Where to get your notices".
     *
     * @param array $args The arguments the app sends.
     * @return array The template, javascript and data the app expects.
     */
    public static function mobile_channels(array $args): array {
        global $OUTPUT, $USER;

        $component = 'local_oksigeniaaty';
        $data = template::inert([
            'intro' => get_string('channels:intro', $component, format_string(get_site()->shortname)),
            'rows' => channels::for_user($USER),
            'prefsurl' => (new \moodle_url('/message/notificationpreferences.php'))->out(false),
        ], true);

        return [
            'templates' => [
                [
                    'id' => 'main',
                    'html' => $OUTPUT->render_from_template('local_oksigeniaaty/mobile_channels', $data),
                ],
            ],
            'javascript' => '',
            'otherdata' => [],
        ];
    }

    /**
     * "Write to a course": a course, a title and a few words, which go to its announcements.
     *
     * @param array $args The arguments the app sends.
     * @return array The template, javascript and data the app expects.
     */
    public static function mobile_compose(array $args): array {
        global $OUTPUT;

        $classes = self::writable_classes(100);
        $component = 'local_oksigeniaaty';
        $data = template::inert([
            'hasclasses' => !empty($classes),
            'classes' => $classes,
            'intro' => get_string('compose:intro', $component),
            'courselabel' => get_string('compose:course', $component),
            'subjectlabel' => get_string('compose:subject', $component),
            'messagelabel' => get_string('compose:message', $component),
            'publish' => get_string('compose:publish', $component),
            'confirm' => get_string('compose:confirm', $component),
            'sent' => get_string('compose:sent', $component),
            'empty' => get_string('compose:empty', $component),
        ]);

        return [
            'templates' => [
                [
                    'id' => 'main',
                    'html' => $OUTPUT->render_from_template('local_oksigeniaaty/mobile_compose', $data),
                ],
            ],
            'javascript' => '',
            'otherdata' => [
                // With only one course, it is already chosen.
                'forumid' => count($classes) === 1 ? (string) $classes[0]['forumid'] : '',
                'subject' => '',
                'message' => '',
            ],
        ];
    }

    /**
     * A child, for an adult of their family: what comes next, their latest grades if the centre shows them, and what other
     * plugins add. Nothing for anyone else. A child known only by their key in Oksigenia Family (a nursery's youngest,
     * without an account) has no agenda nor grades: only what the plugins add.
     *
     * @param array $args The arguments the app sends: childid, or childkey for a child without an account.
     * @return array The template, javascript and data the app expects.
     */
    public static function mobile_child(array $args): array {
        global $OUTPUT, $USER;

        $component = 'local_oksigeniaaty';
        $childid = (int) ($args['childid'] ?? 0);
        $childkey = $childid > 0 ? '' : trim((string) ($args['childkey'] ?? ''));
        $family = '\local_oksigeniafamily\api';
        if ($childkey !== '') {
            $allowed = method_exists($family, 'is_guardian_of_key') && $family::is_guardian_of_key((int) $USER->id, $childkey);
            $keyless = $allowed ? (self::keyless_children((int) $USER->id)[$childkey] ?? null) : null;
            $allowed = $keyless !== null;
        } else {
            $allowed = class_exists($family) && $family::is_guardian((int) $USER->id, $childid);
        }
        if (!$allowed) {
            throw new \moodle_exception('family:notyours', $component);
        }
        $failed = false;
        if ($childkey !== '') {
            $events = [];
            $grades = [];
            $name = self::keyless_name($keyless);
            $group = trim(format_string((string) ($keyless->group ?? '')));
            // The centre of the adult who looks: the child has no account of their own.
            $brand = \local_oksigeniaaty\local\brand::for_user((int) $USER->id);
            $cards = homecards::for_child_key((int) $USER->id, $childkey, $failed);
        } else {
            $events = get_config($component, 'familyagenda') === '0' ? [] : self::child_events($childid);
            $grades = get_config($component, 'familygrades') ? self::child_grades($childid) : [];
            $user = \core_user::get_user($childid, '*', MUST_EXIST);
            $name = self::child_name($user);
            $group = self::child_group((int) $USER->id, $childid);
            $brand = \local_oksigeniaaty\local\brand::for_user($childid);
            $cards = homecards::for_child((int) $USER->id, $childid, $failed);
        }
        $centre = $brand !== null ? (string) $brand['name'] : format_string(get_site()->fullname);

        // The plugins' blocks (the canteen, the library…), each in the frame of the family's app. What
        // asks for something to do goes to the top, with its own mark.
        $todo = [];
        $blocks = [];
        foreach ($cards as $card) {
            $rows = [];
            foreach ($card['items'] as $item) {
                if ($item['actionlabel'] !== '') {
                    $todo[] = $item;
                } else {
                    $rows[] = $item;
                }
            }
            $block = $card['block'];
            if ($block === null && !$rows) {
                continue;
            }
            $blocks[] = [
                'title' => $block['title'] ?? $card['heading'],
                // The plugin's own icon: its block's, else its tile's or its line's; a shelf is books.
                'icon' => $block['icon'] ?? $card['tile']['icon'] ?? $card['facet']['icon']
                    ?? ($card['hascovers'] ? 'fas-book' : 'fas-shapes'),
                'hashtml' => $block !== null,
                'html' => $block['html'] ?? '',
                'hasshelf' => $block === null && $card['hascovers'],
                // A shelf without a single cover (an older reader's): a spine on each line, its words across.
                'spines' => $block === null && $card['hascovers'] && !array_filter($rows, fn($row) => $row['hascover']),
                'hasrows' => $block === null && !$card['hascovers'],
                'items' => $rows,
                'open' => $block['open'] ?? ($card['seeall'] ?? null),
                'isagenda' => false,
            ];
        }
        // A plugin's own piece first (the canteen's day), then shelves and rows; the agenda goes last.
        usort($blocks, fn(array $a, array $b): int => (int) $b['hashtml'] - (int) $a['hashtml']);
        if ($events) {
            $blocks[] = [
                'title' => template::inert(get_string('family:agenda', $component)),
                'icon' => 'fas-calendar-days',
                'isagenda' => true,
                'week' => template::inert(self::week_strip($events, time())),
                'events' => template::inert(array_slice($events, 0, 4)),
            ];
        }
        $data = template::inert([
            'name' => $name,
            'initial' => \core_text::strtoupper(\core_text::substr($name, 0, 1)),
            'grouping' => implode(', ', array_filter([$group, $centre])),
            'nothing' => get_string('family:nothing', $component),
            'unsure' => $failed ? get_string('family:unsure', $component) : '',
            'todoheading' => get_string('family:todo', $component),
            'gradesheading' => get_string('family:grades', $component),
            'grades' => $grades,
            'hasgrades' => !empty($grades),
        ]);
        // Each of their texts already inert; a block's body is its plugin's own markup.
        $data['todo'] = $todo;
        $data['hastodo'] = !empty($todo);
        $data['blocks'] = $blocks;
        $data['empty'] = !$todo && !$blocks && !$grades && !$failed;
        $data['since'] = freshness::line(time());

        return [
            'templates' => [
                [
                    'id' => 'main',
                    'html' => $OUTPUT->render_from_template('local_oksigeniaaty/mobile_child', $data),
                ],
            ],
            'javascript' => freshness::JS . "\n" . freshness::JS_RETURN,
            'otherdata' => ['atydue' => $data['since']['due']],
        ];
    }

    /**
     * A child's lines of today on the family's home: one for each plugin with something today (its facet), then what
     * comes next in their agenda. Nothing for what has nothing.
     *
     * @param int $adultuserid The adult.
     * @param int $childid The child.
     * @return array Lines: text, icon, urgent, hasmenu, menu and menucolor.
     */
    private static function child_facets(int $adultuserid, int $childid): array {
        $facets = [];
        $failed = false;
        foreach (homecards::for_child($adultuserid, $childid, $failed) as $card) {
            if ($card['facet'] !== null) {
                $facets[] = $card['facet'];
            }
        }
        // What is urgent comes first, in red, whichever plugin it is from.
        usort($facets, fn(array $a, array $b): int => (int) !empty($b['urgent']) - (int) !empty($a['urgent']));
        if (get_config('local_oksigeniaaty', 'familyagenda') !== '0') {
            $next = self::child_events($childid)[0] ?? null;
            if ($next !== null) {
                $facets[] = template::inert([
                    'text' => get_string('family:next', 'local_oksigeniaaty', (object) [
                        'when' => self::day_word((int) ($next['timestamp'] / 1000), time()),
                        'what' => $next['name'],
                    ]),
                    'icon' => 'fas-calendar-days',
                    'urgent' => !empty($next['due']) && $next['timestamp'] / 1000 < time() + DAYSECS,
                    'hasmenu' => false,
                    'menu' => '',
                ]) + ['menucolor' => ''];
            }
        }

        $facets = array_slice($facets, 0, 4);
        // A plugin that failed: what is not said of this child is not nothing.
        if ($failed) {
            $facets[] = template::inert([
                'text' => get_string('family:unsureshort', 'local_oksigeniaaty'),
                'icon' => 'fas-circle-question',
                'urgent' => false,
                'hasmenu' => false,
                'menu' => '',
            ]) + ['menucolor' => ''];
        }

        return $facets;
    }

    /**
     * A day as a family says it: today, tomorrow, «on Thursday» within the week, or its date.
     *
     * @param int $time The time.
     * @param int $now The time it is.
     * @return string
     */
    private static function day_word(int $time, int $now): string {
        $days = (int) round((usergetmidnight($time) - usergetmidnight($now)) / DAYSECS);
        if ($days <= 0) {
            return get_string('family:today', 'local_oksigeniaaty');
        }
        if ($days === 1) {
            return get_string('family:tomorrow', 'local_oksigeniaaty');
        }
        if ($days < 7) {
            return get_string('family:onday', 'local_oksigeniaaty', \core_text::strtolower(userdate($time, '%A')));
        }

        return trim(userdate($time, get_string('strftimedateshort', 'langconfig')));
    }

    /**
     * What a family calls a child: first name and surnames, whatever order the site uses for its lists.
     *
     * @param \stdClass $user The child.
     * @return string
     */
    private static function child_name(\stdClass $user): string {
        $first = trim(format_string($user->firstname));
        $name = trim($first . ' ' . trim(format_string($user->lastname)));

        return $name !== '' ? $name : fullname($user);
    }

    /**
     * A child's group this school year, as the school's data gives it to the family records, if it does.
     *
     * @param int $adultuserid The adult who looks.
     * @param int $childid The child.
     * @return string
     */
    private static function child_group(int $adultuserid, int $childid): string {
        global $DB;

        $group = $DB->get_field_sql(
            "SELECT c.groupname
               FROM {local_oksigeniafamily_child} c
               JOIN {local_oksigeniafamily_adult} a ON a.familyid = c.familyid AND a.userid = :adult AND a.status = :aactive
              WHERE c.userid = :child AND c.status = :cactive AND c.groupname IS NOT NULL",
            ['adult' => $adultuserid, 'aactive' => 'active', 'child' => $childid, 'cactive' => 'active'],
            IGNORE_MULTIPLE
        );

        return trim(format_string((string) $group));
    }

    /**
     * The school week of a child's agenda, as a strip of five days: the days with something have their dot, red when
     * something is due. On a weekend, the week to come.
     *
     * @param array $events From child_events().
     * @param int $now The time it is.
     * @return array Days, each with letter, number, today, has and due.
     */
    private static function week_strip(array $events, int $now): array {
        $letters = explode(',', get_string('family:weekdays', 'local_oksigeniaaty'));
        $day = usergetmidnight($now);
        $weekday = (int) userdate($day, '%u');
        $monday = $weekday >= 6 ? $day + (8 - $weekday) * DAYSECS : $day - ($weekday - 1) * DAYSECS;
        $marks = [];
        foreach ($events as $event) {
            $start = usergetmidnight((int) ($event['timestamp'] / 1000));
            $marks[$start]['has'] = true;
            if (!empty($event['due'])) {
                $marks[$start]['due'] = true;
            }
        }
        $strip = [];
        for ($i = 0; $i < 5; $i++) {
            // Days are counted by midnight, so that a change of summer time does not move them.
            $date = usergetmidnight($monday + $i * DAYSECS + 2 * HOURSECS);
            $strip[] = [
                'letter' => trim($letters[$i] ?? ''),
                'number' => ltrim(userdate($date, '%e')),
                'today' => $date === $day,
                'has' => !empty($marks[$date]['has']),
                'due' => !empty($marks[$date]['due']),
            ];
        }

        return $strip;
    }

    /**
     * The letter's QR, read with the app's own scanner: it fills in the code. Fixed and the same for every site; the app
     * has the scanner from 4.5 on, and only on a phone.
     */
    private const SCAN_JS = <<<'JS'
var self = this;
this.atyCanScan = !!this.CoreQRScanService && this.CoreQRScanService.canScanQR();
this.atyScanCode = function () {
    return self.CoreQRScanService.scanQR().then(function (text) {
        var found = /[#&?]code=([0-9A-Za-z-]+)/.exec(text || '') || /^\s*([0-9A-Za-z-]{4,})\s*$/.exec(text || '');
        if (found) {
            self.CONTENT_OTHERDATA.code = found[1].toUpperCase();
        }
    });
};
JS;

    /**
     * Another child's code, scanned or typed in the app.
     *
     * @param array $args The arguments the app sends.
     * @return array The template, javascript and data the app expects.
     */
    public static function mobile_family_add(array $args): array {
        global $OUTPUT;

        $component = 'local_oksigeniaaty';
        $data = template::inert([
            'intro' => get_string('family:addintro', $component),
            'codelabel' => get_string('family:code', $component),
            'scan' => get_string('family:scan', $component),
            'scanhelp' => get_string('family:scanhelp', $component),
            'typecode' => get_string('family:typecode', $component),
            'typecodeonly' => get_string('family:typecodeonly', $component),
            'codewhere' => get_string('family:codewhere', $component),
            'add' => get_string('family:addbutton', $component),
            'sent' => get_string('family:added', $component),
        ]);

        return [
            'templates' => [
                [
                    'id' => 'main',
                    'html' => $OUTPUT->render_from_template('local_oksigeniaaty/mobile_family_add', $data),
                ],
            ],
            'javascript' => self::SCAN_JS,
            'otherdata' => ['code' => ''],
        ];
    }

    /**
     * The user's children, for an adult of a family; null for anyone who is not one.
     *
     * @return array|null A list of { id, name, label, initial }: the label, the first name, short for a pill.
     */
    private static function children(): ?array {
        global $DB, $USER;

        if (!class_exists(\local_oksigeniafamily\api::class) || !\local_oksigeniafamily\api::is_available()) {
            return null;
        }
        if (!$DB->record_exists('local_oksigeniafamily_adult', ['userid' => $USER->id, 'status' => 'active'])) {
            return null;
        }

        $children = [];
        foreach (\local_oksigeniafamily\api::children_of_user((int) $USER->id) as $childid) {
            $user = \core_user::get_user((int) $childid);
            if ($user && !$user->deleted) {
                // First name and surnames, as a family says it, whatever order the site uses for its lists.
                $first = trim(format_string($user->firstname));
                $name = self::child_name($user);
                $children[] = [
                    'id' => (int) $user->id,
                    'args' => ['childid' => (int) $user->id],
                    'name' => $name,
                    'label' => $first !== '' ? $first : $name,
                    'initial' => \core_text::strtoupper(\core_text::substr(trim($name), 0, 1)),
                    'group' => self::child_group((int) $USER->id, (int) $user->id),
                    'facets' => self::child_facets((int) $USER->id, (int) $user->id),
                ];
                $children[count($children) - 1]['hasfacets'] = !empty($children[count($children) - 1]['facets']);
            }
        }
        // The children known only by their key (a nursery's youngest, without an account), only when a plugin has
        // something of theirs to show: a card with nothing behind it would only puzzle the family.
        foreach (self::keyless_children((int) $USER->id) as $key => $child) {
            $failed = false;
            $cards = homecards::for_child_key((int) $USER->id, (string) $key, $failed);
            if (!$cards) {
                continue;
            }
            $name = self::keyless_name($child);
            $first = trim(format_string((string) $child->firstname));
            $facets = self::card_facets($cards, $failed);
            $children[] = [
                'id' => 0,
                'args' => ['childkey' => (string) $key],
                'name' => $name,
                'label' => $first !== '' ? $first : $name,
                'initial' => \core_text::strtoupper(\core_text::substr(trim($name), 0, 1)),
                'group' => trim(format_string((string) ($child->group ?? ''))),
                'facets' => $facets,
                'hasfacets' => !empty($facets),
            ];
        }
        // Two children with the same first name are told apart by their full names.
        $labels = array_count_values(array_map(fn($child) => \core_text::strtolower($child['label']), $children));
        foreach ($children as $index => $child) {
            if ($labels[\core_text::strtolower($child['label'])] > 1) {
                $children[$index]['label'] = $child['name'];
            }
        }

        return $children;
    }

    /**
     * The children of an adult known only by their key in Oksigenia Family (a nursery's youngest, who have no account),
     * in every open household of theirs, each once.
     *
     * @param int $adultuserid The adult.
     * @return array By key, each with sourcekey, firstname, lastname and group, as Oksigenia Family's household() gives it.
     */
    private static function keyless_children(int $adultuserid): array {
        $family = '\local_oksigeniafamily\api';
        if (!method_exists($family, 'is_guardian_of_key') || !method_exists($family, 'families_of_user')) {
            return [];
        }
        $found = [];
        foreach ($family::families_of_user($adultuserid) as $one) {
            $household = $family::household((int) $one->familyid);
            foreach ($household->children ?? [] as $child) {
                $key = (string) $child->sourcekey;
                if (empty($child->userid) && $key !== '' && !isset($found[$key])) {
                    $found[$key] = $child;
                }
            }
        }

        return $found;
    }

    /**
     * What a family calls a child without an account: the name the school's data gave, or their key if it gave none.
     *
     * @param \stdClass $child As keyless_children() gives it.
     * @return string
     */
    private static function keyless_name(\stdClass $child): string {
        $name = trim(format_string((string) $child->firstname) . ' ' . format_string((string) $child->lastname));

        return $name !== '' ? $name : (string) $child->sourcekey;
    }

    /**
     * A child's lines of today from the plugins' cards: what is urgent first, four at most, and a line that says so when
     * a plugin failed, as child_facets() does for a child with an account.
     *
     * @param array $cards The cards.
     * @param bool $failed Whether a plugin failed.
     * @return array Lines: text, icon, urgent, hasmenu, menu and menucolor.
     */
    private static function card_facets(array $cards, bool $failed): array {
        $facets = [];
        foreach ($cards as $card) {
            if ($card['facet'] !== null) {
                $facets[] = $card['facet'];
            }
        }
        usort($facets, fn(array $a, array $b): int => (int) !empty($b['urgent']) - (int) !empty($a['urgent']));
        $facets = array_slice($facets, 0, 4);
        if ($failed) {
            $facets[] = template::inert([
                'text' => get_string('family:unsureshort', 'local_oksigeniaaty'),
                'icon' => 'fas-circle-question',
                'urgent' => false,
                'hasmenu' => false,
                'menu' => '',
            ]) + ['menucolor' => ''];
        }

        return $facets;
    }

    /**
     * What comes next for a child, in their courses and groups. Not their own calendar entries, which are theirs.
     *
     * @param int $childid The child.
     * @return array A list of { name, timestamp, day, month, time, context }, at most eight.
     */
    private static function child_events(int $childid): array {
        global $CFG;

        require_once($CFG->dirroot . '/calendar/lib.php');

        $courses = enrol_get_users_courses($childid, true, 'id, shortname');
        if (!$courses) {
            return [];
        }
        $groupids = [];
        foreach ($courses as $course) {
            $groupids = array_merge($groupids, array_keys(groups_get_all_groups($course->id, $childid)));
        }

        $now = time();
        // The calendar checks each event against whoever asks, here the adult, who is in none of the child's courses: every
        // activity's date was dropped before the child's own check below. Ask as the child, and give the calendar back.
        $previous = \core_calendar\local\event\container::get_requesting_user();
        \core_calendar\local\event\container::set_requesting_user($childid);
        try {
            $events = calendar_get_legacy_events(
                $now,
                $now + 14 * DAYSECS,
                false,
                $groupids ?: false,
                array_keys($courses),
                true,
                true
            );
        } finally {
            \core_calendar\local\event\container::set_requesting_user($previous);
        }
        \core_collator::asort_objects_by_property($events, 'timestart', \core_collator::SORT_NUMERIC);

        $list = [];
        foreach ($events as $event) {
            // As in the home: the activity's own name, and what the date is next to the course.
            $name = format_string($event->name);
            $labels = isset($courses[$event->courseid]) ? [format_string($courses[$event->courseid]->shortname)] : [];
            if (!empty($event->modulename) && !empty($event->instance)) {
                $instances = get_fast_modinfo($event->courseid, $childid)->get_instances_of($event->modulename);
                if (!isset($instances[$event->instance]) || !$instances[$event->instance]->uservisible) {
                    continue;
                }
                $kind = 'home:event:' . $event->eventtype;
                if (get_string_manager()->string_exists($kind, 'local_oksigeniaaty')) {
                    $name = $instances[$event->instance]->get_formatted_name();
                    $labels[] = get_string($kind, 'local_oksigeniaaty');
                }
            }
            $list[] = [
                'name' => $name,
                'timestamp' => (int) $event->timestart * 1000,
                'day' => ltrim(userdate($event->timestart, '%e')),
                'month' => str_replace('.', '', trim(userdate($event->timestart, '%b'))),
                'time' => (int) $event->timeduration >= DAYSECS ? ''
                    : userdate($event->timestart, get_string('strftimetime', 'langconfig')),
                'context' => implode(', ', $labels),
                // A deadline: red in the week's strip.
                'due' => in_array((string) $event->eventtype, ['due', 'close', 'expectcompletionon'], true),
            ];
            if (count($list) >= 8) {
                break;
            }
        }

        return $list;
    }

    /**
     * A child's latest grades in activities, leaving out whatever a course or its grade book hides from them.
     *
     * @param int $childid The child.
     * @return array A list of { grade, name, context }, at most five.
     */
    private static function child_grades(int $childid): array {
        global $CFG, $DB;

        require_once($CFG->libdir . '/gradelib.php');

        $sql = "SELECT g.id, g.itemid, g.finalgrade, c.shortname
                  FROM {grade_grades} g
                  JOIN {grade_items} i ON i.id = g.itemid
                  JOIN {course} c ON c.id = i.courseid
                 WHERE g.userid = :userid
                   AND g.finalgrade IS NOT NULL
                   AND g.hidden = 0
                   AND i.hidden = 0
                   AND i.itemtype = 'mod'
                   AND c.showgrades = 1
              ORDER BY g.timemodified DESC";

        $list = [];
        foreach ($DB->get_records_sql($sql, ['userid' => $childid], 0, 5) as $row) {
            $item = \grade_item::fetch(['id' => $row->itemid]);
            if ($item) {
                $list[] = [
                    'grade' => grade_format_gradevalue($row->finalgrade, $item),
                    'name' => $item->get_name(),
                    'context' => format_string($row->shortname),
                ];
            }
        }

        return $list;
    }

    /**
     * Where the user may write: the courses whose announcements they may post in. It asks the permission, not the role, so it
     * reaches whoever the centre has allowed.
     *
     * @param int $limit The most courses to look at.
     * @return array A list of { forumid, name }.
     */
    private static function writable_classes(int $limit): array {
        global $DB;

        $courses = get_user_capability_course('mod/forum:addnews', null, true, 'fullname', 'fullname', $limit) ?: [];
        $classes = [];
        foreach ($courses as $course) {
            if ((int) $course->id === (int) SITEID) {
                continue;
            }
            $forum = $DB->get_record('forum', ['course' => $course->id, 'type' => 'news'], 'id', IGNORE_MULTIPLE);
            $cm = $forum ? (get_fast_modinfo($course->id)->get_instances_of('forum')[$forum->id] ?? null) : null;
            if ($cm && $cm->uservisible && has_capability('mod/forum:addnews', $cm->context)) {
                $classes[] = ['forumid' => (int) $forum->id, 'name' => format_string($course->fullname)];
            }
        }

        return $classes;
    }

    /**
     * How many conversations the user has unread; none where the site has messaging off, or off in the app.
     *
     * @return int
     */
    private static function unread(): int {
        global $CFG, $USER;

        $disabled = explode(',', (string) get_config('tool_mobile', 'disabledfeatures'));
        if (empty($CFG->messaging) || in_array('CoreMainMenuDelegate_AddonMessages', $disabled, true)) {
            return 0;
        }

        return (int) \core_message\api::count_unread_conversations($USER);
    }

    /**
     * An agenda in two: what is left of today, and what comes after it.
     *
     * @param array $events From events().
     * @param array $starting The ids of what is starting now, which "Today" shows apart.
     * @return array [today, upcoming], at most five each.
     */
    private static function split_events(array $events, array $starting = []): array {
        $istoday = fn($event) => usergetmidnight((int) ($event['timestamp'] / 1000)) === usergetmidnight(time());
        $today = array_values(array_filter(
            $events,
            fn($event) => $istoday($event) && !in_array($event['id'], $starting, true)
        ));
        $upcoming = array_values(array_filter($events, fn($event) => !$istoday($event)));

        return [array_slice($today, 0, 5), array_slice($upcoming, 0, 5)];
    }

    /**
     * What is about to start and can be joined from the phone: a class in the 30 minutes before it starts, and while it
     * lasts when its end is known. Only what has a way in that can be known: a BigBlueButton room the user can join, or an
     * event whose location is an address (a Zoom, Meet or Teams link put there by whoever made it). Without a known end, it
     * shows until it starts.
     *
     * @param int $now The time it is.
     * @return array A list of { id, name, timestamp, time, context, when, joinurl }, soonest first.
     */
    private static function starting_now(int $now): array {
        global $CFG;

        require_once($CFG->dirroot . '/calendar/lib.php');

        $courses = calendar_get_default_courses();
        [$courseids, $groupids, $userids] = calendar_set_filters($courses);
        // From the start of today: what started earlier and has not ended is still on.
        $events = calendar_get_legacy_events(
            usergetmidnight($now),
            $now + self::SOON,
            $userids,
            $groupids,
            $courseids,
            true,
            true
        );
        \core_collator::asort_objects_by_property($events, 'timestart', \core_collator::SORT_NUMERIC);

        $shortnames = self::shortnames($courses);
        $starting = [];
        foreach ($events as $event) {
            $join = self::join_link($event);
            $start = (int) $event->timestart;
            if ($join === null || $now < $start - self::SOON) {
                continue;
            }
            // While it lasts when its end is known; until it starts when it is not.
            $on = $join['end'] > $start ? $now < $join['end'] : $now <= $start;
            if (!$on) {
                continue;
            }
            $minutes = (int) ceil(($start - $now) / MINSECS);
            $item = self::agenda_item($event, $shortnames);
            $starting[] = [
                'id' => $item['id'],
                'name' => $item['name'],
                'timestamp' => $item['timestamp'],
                'time' => userdate($start, get_string('strftimetime', 'langconfig')),
                'context' => $item['context'],
                'when' => $minutes > 0
                    ? get_string('home:inminutes', 'local_oksigeniaaty', $minutes)
                    : get_string('home:now', 'local_oksigeniaaty'),
                'joinurl' => $join['url'],
            ];
        }

        return $starting;
    }

    /**
     * The way into a live class from its calendar event, or null when there is none that can be known.
     *
     * @param \stdClass $event A legacy calendar event.
     * @return array|null [url, end]: the address to join it and when it ends (0 when that is not known).
     */
    private static function join_link(\stdClass $event): ?array {
        $start = (int) $event->timestart;
        $duration = (int) $event->timeduration;

        // BigBlueButton: its own way in, the one of its page, for whoever may join, in their group.
        if (
            ($event->modulename ?? '') === 'bigbluebuttonbn' && ($event->eventtype ?? '') === 'meeting_start'
            && !empty($event->instance) && class_exists(\mod_bigbluebuttonbn\instance::class)
        ) {
            try {
                $instance = \mod_bigbluebuttonbn\instance::get_from_instanceid((int) $event->instance);
                if ($instance === null || !$instance->get_cm()->uservisible) {
                    return null;
                }
                $group = groups_get_activity_group($instance->get_cm());
                if ($group) {
                    $instance->set_group_id((int) $group);
                }
                if (!$instance->can_join()) {
                    return null;
                }
                return [
                    'url' => $instance->get_join_url()->out(false),
                    'end' => (int) $instance->get_instance_var('closingtime'),
                ];
            } catch (\Throwable $e) {
                debugging('Joining a BigBlueButton room from the home: ' . $e->getMessage(), DEBUG_DEVELOPER);
                return null;
            }
        }

        // Any other event whose location is just an address.
        $location = trim((string) ($event->location ?? ''));
        if (preg_match('#^https?://\S+$#i', $location) && clean_param($location, PARAM_URL) === $location) {
            return ['url' => $location, 'end' => $duration > 0 ? $start + $duration : 0];
        }

        return null;
    }

    /**
     * Whether an account is an adult of a family in Oksigenia Family.
     *
     * @param int $userid The account.
     * @return bool
     */
    private static function is_family_adult(int $userid): bool {
        $family = '\\local_oksigeniafamily\\api';

        return method_exists($family, 'families_of_user') && (bool) $family::families_of_user($userid);
    }

    /**
     * Where an adult of a family says the name they go by, when the family plugin has the page.
     *
     * @return string
     */
    private static function name_page(): string {
        global $CFG;

        $family = '\\local_oksigeniafamily\\api';
        if (!method_exists($family, 'use_name_of_user') || !file_exists($CFG->dirroot . '/local/oksigeniafamily/name.php')) {
            return '';
        }

        return (new \moodle_url('/local/oksigeniafamily/name.php'))->out(false);
    }

    /**
     * The name to greet the user by: the one they go by (in Oksigenia Family, or the account's alternate name), or else
     * the first name; '' when there is none worth saying: an empty one, or a word that stands for a role or a test
     * account ("Student", the site's names of its roles, the username) rather than a person.
     *
     * @param \stdClass $user The user.
     * @return string
     */
    private static function greeting_name(\stdClass $user): string {
        // The name they go by, as Oksigenia Family says it: the one they gave as an adult of a family, or the account's
        // alternate name, which the school may fill for its staff («Mavi»), never a student's. Without Family, not the
        // alternate name: students write anything in it on their profile. Family 0.3.48 took it from any account, so
        // only 0.3.49 (2026120504) and later; Aty works without Family, so it is not a dependency.
        $family = '\local_oksigeniafamily\api';
        $recent = (int) get_config('local_oksigeniafamily', 'version') >= self::FAMILY_NAMES;
        $use = $recent && method_exists($family, 'use_name_of_user') ? $family::use_name_of_user((int) $user->id) : '';
        if ($use !== '') {
            return format_string($use);
        }
        $name = trim(format_string((string) $user->firstname));
        if ($name === '') {
            return '';
        }
        $words = [\core_text::strtolower(trim((string) $user->username))];
        foreach ([current_language(), 'en'] as $lang) {
            $list = get_string_manager()->get_string('home:placeholdernames', 'local_oksigeniaaty', null, $lang);
            $words = array_merge($words, array_map('trim', explode(',', \core_text::strtolower($list))));
        }
        foreach (role_fix_names(get_all_roles(), \context_system::instance(), ROLENAME_ORIGINAL) as $role) {
            $words[] = \core_text::strtolower(trim(strip_tags((string) $role->localname)));
            $words[] = \core_text::strtolower((string) $role->shortname);
        }

        return in_array(\core_text::strtolower($name), $words, true) ? '' : $name;
    }

    /**
     * The line under the greeting: what matters most of the day, in a few words. First what there is to do, then what
     * there is today, then what is waiting for a grade; with nothing, what comes next; and when something could not be asked, that it is not
     * known, never that there is nothing.
     *
     * @param array $todo The rows of other plugins with something to do.
     * @param array $starting What is starting now.
     * @param array $today What is left of today, apart from that.
     * @param int $unread The unread conversations.
     * @param array $grading The assignments waiting for a grade.
     * @param array $events The agenda of the coming days, for what comes next.
     * @param int $now The time it is.
     * @param int $work What is waiting to be sorted out in «Your work».
     * @param bool $unsure Whether something could not be asked, so that there is nothing is not known.
     * @return string
     */
    private static function day_line(
        array $todo,
        array $starting,
        array $today,
        int $unread,
        array $grading,
        array $events,
        int $now,
        int $work = 0,
        bool $unsure = false
    ): string {
        // A title that already ends a sentence (a question, an exclamation) does not take the sentence's full stop.
        $say = fn(string $id, $a = null) => preg_replace(
            '/([?!…])\.$/u',
            '$1',
            get_string('home:day:' . $id, 'local_oksigeniaaty', $a)
        );
        $some = fn(string $id, int $count) => $count === 1 ? $say($id . '1') : $say($id, $count);

        if ($todo) {
            $titles = array_column($todo, 'title');
            if (count($titles) === 1) {
                return $say('todo1', $titles[0]);
            }
            return count($titles) === 2 ? $say('todo', self::listed($titles)) : $say('todomany', count($titles));
        }

        $live = count($starting);
        $due = $close = $other = 0;
        foreach ($today as $event) {
            if ($event['live']) {
                $live++;
            } else if ($event['kind'] === 'due') {
                $due++;
            } else if ($event['kind'] === 'close') {
                $close++;
            } else {
                $other++;
            }
        }
        $parts = [];
        $counts = ['work' => $work, 'live' => $live, 'due' => $due, 'close' => $close, 'event' => $other, 'unread' => $unread];
        foreach ($counts as $id => $count) {
            if ($count > 0) {
                $parts[] = $some($id, $count);
            }
        }
        if ($parts) {
            return $say('today', self::listed($parts));
        }

        $submissions = array_sum(array_column($grading, 'count'));
        if ($submissions > 0) {
            return $some('grading', $submissions);
        }

        if ($unsure) {
            return $say('unsure');
        }

        $tomorrow = usergetmidnight($now) + DAYSECS;
        foreach ($events as $event) {
            $start = (int) ($event['timestamp'] / 1000);
            if ($start >= $tomorrow) {
                return usergetmidnight($start) === $tomorrow
                    ? $say('nexttomorrow')
                    : $say('next', trim(userdate($start, $say('dateformat'))));
            }
        }

        return $say('nothing');
    }

    /**
     * Some texts said as a list: "a, b and c".
     *
     * @param string[] $parts The texts.
     * @return string
     */
    private static function listed(array $parts): string {
        $last = array_pop($parts);
        if (!$parts) {
            return $last;
        }

        return get_string('home:day:and', 'local_oksigeniaaty', (object) ['first' => implode(', ', $parts), 'last' => $last]);
    }

    /**
     * Whether the app shows its tab "My courses" on this site, decided as the app decides it: "My courses" on, that part
     * of the app not turned off, and a block on the site's courses page (Moodle's course overview, which the app draws).
     * A site that took the block away has no list of courses in the app.
     *
     * @return bool
     */
    public static function app_has_my_courses(): bool {
        global $CFG, $DB;

        if (isset($CFG->enablemycourses) && empty($CFG->enablemycourses)) {
            return false;
        }
        $disabled = array_map('trim', explode(',', (string) get_config('tool_mobile', 'disabledfeatures')));
        if (in_array('CoreMainMenuDelegate_CoreCourses', $disabled, true)) {
            return false;
        }

        require_once($CFG->dirroot . '/my/lib.php');
        $page = my_get_page(null, MY_PAGE_PUBLIC, MY_PAGE_COURSES);
        if (!$page) {
            return false;
        }

        return $DB->record_exists_select(
            'block_instances',
            'pagetypepattern = :type AND subpagepattern = :page',
            ['type' => 'my-index', 'page' => (string) $page->id]
        );
    }

    /**
     * The user's courses as a card of the home, for a site where the app has no tab "My courses": each row opens its
     * course in the app, and "See all" the site's page of courses, in the phone's browser.
     *
     * @return array|null The card, as homecards::on_home() leaves one; null without courses.
     */
    private static function courses_card(): ?array {
        $mycourses = enrol_get_my_courses(['id', 'fullname'], 'visible DESC, sortorder ASC');
        unset($mycourses[SITEID]);
        if (!$mycourses) {
            return null;
        }

        $items = [];
        foreach (array_slice($mycourses, 0, self::HOME_COURSES) as $course) {
            $items[] = template::inert([
                'title' => format_string($course->fullname, true, ['context' => \context_course::instance($course->id)]),
                'detail' => '',
                'urgent' => false,
                'hasdate' => false,
                'timestamp' => 0,
                'day' => '',
                'month' => '',
                'hour' => '',
                'hashour' => false,
                'kind' => '',
                'kindlabel' => '',
                'actionlabel' => '',
                'hascount' => false,
                'count' => '',
                'countlabel' => '',
            ]) + [
                'ispage' => false,
                'url' => template::inert((new \moodle_url('/course/view.php', ['id' => $course->id]))->out(false), true),
                'browser' => false,
                'external' => false,
            ];
        }
        $seeall = null;
        if (count($mycourses) > count($items)) {
            $seeall = template::inert(['label' => get_string('home:seeall', 'local_oksigeniaaty')]) + [
                'ispage' => false,
                'url' => template::inert((new \moodle_url('/my/courses.php'))->out(false), true),
                'browser' => true,
                'external' => true,
            ];
        }

        return [
            'heading' => template::inert(get_string('home:mycourses', 'local_oksigeniaaty')),
            'hasitems' => true,
            'items' => $items,
            'tile' => null,
            'seeall' => $seeall,
        ];
    }

    /**
     * The shortcuts without those the app already has in its tab bar: my courses, the calendar, the notices and the
     * messages, unless the site has turned that part of the app off. My courses stays off the shortcuts also where the app
     * has no tab for it: the home lists the courses then.
     *
     * @param array $shortcuts From local_oksigeniaaty_get_shortcuts().
     * @return array
     */
    private static function off_the_tabs(array $shortcuts): array {
        global $CFG;

        $disabled = array_map('trim', explode(',', (string) get_config('tool_mobile', 'disabledfeatures')));
        $tabs = [
            '/my/courses.php' => 'CoreMainMenuDelegate_CoreCourses',
            '/calendar/view.php' => 'CoreMainMenuDelegate_AddonCalendar',
            '/message/output/popup/notifications.php' => 'CoreMainMenuDelegate_AddonNotifications',
        ];
        if (!empty($CFG->messaging)) {
            $tabs['/message/index.php'] = 'CoreMainMenuDelegate_AddonMessages';
        }
        $tabs = array_diff($tabs, $disabled);

        return array_values(array_filter($shortcuts, function (array $shortcut) use ($tabs, $CFG): bool {
            $url = (string) $shortcut['url'];
            if (strpos($url, $CFG->wwwroot . '/') !== 0) {
                return true;
            }
            $path = strtok(substr($url, strlen($CFG->wwwroot)), '?#');

            return !isset($tabs[$path]);
        }));
    }

    /**
     * For teachers: the assignments with submissions waiting for a grade, the one waiting longest first.
     *
     * One query finds the assignments of the user's courses with a submission newer than its grade; Moodle's own count
     * then settles each of them (enrolled students only, and the teacher's group when the activity uses groups), so the
     * numbers match the assignment's grading summary. Only where the user may grade.
     *
     * @return array A list of { name, context, count, countlabel, viewurl }, at most five.
     */
    private static function grading(): array {
        global $CFG, $DB;

        $courses = enrol_get_my_courses(['id', 'shortname']);
        $gradable = [];
        foreach ($courses as $course) {
            if ($course->id != SITEID && has_capability('mod/assign:grade', \context_course::instance($course->id))) {
                $gradable[$course->id] = $course;
            }
        }
        if (empty($gradable)) {
            return [];
        }

        [$insql, $params] = $DB->get_in_or_equal(array_keys($gradable), SQL_PARAMS_NAMED);
        $params['submitted'] = 'submitted';
        $candidates = $DB->get_records_sql(
            "SELECT a.id, a.course, MIN(s.timemodified) AS oldest
               FROM {assign} a
               JOIN {assign_submission} s ON s.assignment = a.id
          LEFT JOIN {assign_grades} g ON g.assignment = s.assignment AND g.userid = s.userid
                                     AND g.attemptnumber = s.attemptnumber
              WHERE a.course $insql
                AND s.latest = 1 AND s.status = :submitted AND s.timemodified IS NOT NULL
                AND (g.id IS NULL OR g.grade IS NULL OR g.grade = -1 OR s.timemodified >= g.timemodified)
           GROUP BY a.id, a.course
           ORDER BY MIN(s.timemodified) ASC",
            $params
        );
        if (empty($candidates)) {
            return [];
        }

        require_once($CFG->dirroot . '/mod/assign/locallib.php');
        $list = [];
        foreach ($candidates as $candidate) {
            $cm = get_fast_modinfo($candidate->course)->get_instances_of('assign')[$candidate->id] ?? null;
            if (!$cm || !$cm->uservisible || !has_capability('mod/assign:grade', $cm->context)) {
                continue;
            }
            $assign = new \assign($cm->context, $cm, $gradable[$candidate->course]);
            $count = (int) $assign->count_submissions_need_grading();
            if ($count < 1) {
                continue;
            }
            $list[] = [
                'name' => format_string($cm->name, true, ['context' => $cm->context]),
                'context' => format_string($gradable[$candidate->course]->shortname),
                'count' => $count,
                'countlabel' => get_string($count === 1 ? 'home:submission' : 'home:submissions', 'local_oksigeniaaty'),
                'viewurl' => (new \moodle_url('/mod/assign/view.php', ['id' => $cm->id]))->out(false),
            ];
            if (count($list) >= 5) {
                break;
            }
        }

        return $list;
    }

    /**
     * The user's upcoming events for the home panel: a short agenda of what is scheduled or due over the next week.
     *
     * Built from the same filters as the site calendar (the user's courses, their groups and their own events), so the
     * app agenda matches what the user sees on the web.
     *
     * @param int $now The time it is.
     * @return array A list of agenda_item()s, soonest first, at most ten.
     */
    private static function events(int $now): array {
        global $CFG;

        require_once($CFG->dirroot . '/calendar/lib.php');

        $courses = calendar_get_default_courses();
        // The calendar's own filters: course ids, group ids and the user id (or false for each when not applicable).
        [$courseids, $groupids, $userids] = calendar_set_filters($courses);

        $events = calendar_get_legacy_events($now, $now + 7 * DAYSECS, $userids, $groupids, $courseids, true, true);
        if (empty($events)) {
            return [];
        }

        // Soonest first, so the agenda reads top to bottom in time.
        \core_collator::asort_objects_by_property($events, 'timestart', \core_collator::SORT_NUMERIC);

        $shortnames = self::shortnames($courses);
        $agenda = [];
        foreach ($events as $event) {
            $agenda[] = self::agenda_item($event, $shortnames);
            if (count($agenda) >= 10) {
                break;
            }
        }

        return $agenda;
    }

    /**
     * A course id to short name map, to label each event with its course.
     *
     * @param array $courses The user's courses.
     * @return array
     */
    private static function shortnames(array $courses): array {
        $shortnames = [];
        foreach ($courses as $course) {
            $shortnames[$course->id] = format_string($course->shortname);
        }

        return $shortnames;
    }

    /**
     * An event of the agenda, ready for the template.
     *
     * @param \stdClass $event A legacy calendar event.
     * @param array $shortnames The courses' short names, by id.
     * @return array { id, name, timestamp, day, month, time, context, viewurl, kind, kindlabel, live }.
     */
    private static function agenda_item(\stdClass $event, array $shortnames): array {
        // All-day events (a day or longer) show just the date; timed ones also show the start time.
        $isallday = (int) $event->timeduration >= DAYSECS;
        $labels = [];
        if (!empty($event->courseid) && $event->courseid != SITEID && isset($shortnames[$event->courseid])) {
            $labels[] = $shortnames[$event->courseid];
        }
        // An activity's dates are named by Moodle like "Assignment is due": show the activity's own name and say what the
        // date is, next to the hour for a deadline ("Due 23:59") and next to the course for the rest ("Customer care ·
        // Opens"). A live room's start is the activity itself.
        $name = format_string($event->name);
        $activity = self::activityname($event);
        $kind = in_array($event->eventtype, ['due', 'close'], true) ? $event->eventtype : '';
        $label = 'home:event:' . $event->eventtype;
        if ($activity !== null && $kind !== '') {
            $name = $activity;
        } else if ($activity !== null && $event->eventtype === 'meeting_start') {
            $name = $activity;
        } else if ($activity !== null && get_string_manager()->string_exists($label, 'local_oksigeniaaty')) {
            $name = $activity;
            $labels[] = get_string($label, 'local_oksigeniaaty');
        }
        if ($activity === null) {
            $kind = '';
        }

        return [
            'id' => (int) $event->id,
            'name' => $name,
            // The app redraws the date and time from this in the phone's own time zone, as its calendar does; the
            // server's text (in the user's Moodle time zone) is only what shows before that.
            'timestamp' => (int) $event->timestart * 1000,
            'day' => ltrim(userdate($event->timestart, '%e')),
            'month' => str_replace('.', '', trim(userdate($event->timestart, '%b'))),
            'time' => $isallday ? '' : userdate($event->timestart, get_string('strftimetime', 'langconfig')),
            'context' => implode(', ', $labels),
            'viewurl' => (new \moodle_url('/calendar/view.php', ['view' => 'day', 'time' => $event->timestart]))->out(false),
            'kind' => $kind,
            'kindlabel' => $kind !== '' ? get_string('home:kind:' . $kind, 'local_oksigeniaaty') : '',
            'live' => self::join_link($event) !== null,
        ];
    }

    /**
     * The name of the activity an event belongs to, or null when it is not an activity's event or the activity is not
     * visible to the user.
     *
     * @param \stdClass $event A legacy calendar event.
     * @return string|null
     */
    private static function activityname(\stdClass $event): ?string {
        if (empty($event->modulename) || empty($event->instance) || empty($event->courseid)) {
            return null;
        }
        try {
            $instances = get_fast_modinfo($event->courseid)->get_instances_of($event->modulename);
        } catch (\moodle_exception $e) {
            return null;
        }
        $cm = $instances[$event->instance] ?? null;

        return $cm && $cm->uservisible ? $cm->get_formatted_name() : null;
    }
}
