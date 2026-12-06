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
 * Tests for «Your work» on the app's home.
 *
 * @package    local_oksigeniaaty
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_oksigeniaaty\local\yourwork
 */
#[\PHPUnit\Framework\Attributes\CoversClass(yourwork::class)]
final class yourwork_test extends \advanced_testcase {
    /**
     * A board as the block builds it: doors in the site's order, the alerts the urgent first.
     *
     * @param int $now The time it is.
     * @return array
     */
    private function board(int $now): array {
        return [
            'doors' => [
                ['component' => 'local_canteen', 'title' => 'Canteen', 'url' => 'https://example.org/canteen/',
                    'status' => '312 menus today', 'icon' => 'https://example.org/canteen.svg', 'alertcount' => 2,
                    'urgent' => true, 'actions' => [['label' => 'Menu of the day', 'url' => '/local/canteen/today.php']]],
                ['component' => 'local_inbox', 'title' => 'Families {{ x }}', 'url' => '/local/inbox/',
                    'status' => '', 'icon' => 'javascript:alert(1)', 'alertcount' => 1, 'urgent' => false, 'actions' => []],
                ['component' => 'local_broken', 'title' => 'No way in', 'url' => 'javascript:alert(1)'],
                ['component' => 'local_library', 'title' => 'Library · Library of the school',
                    'url' => 'https://example.org/library/', 'alertcount' => 0, 'actions' => []],
                ['component' => 'local_screens', 'title' => 'Screens', 'url' => 'https://example.org/screens/',
                    'status' => 'One screen without signal · 12 screens on · 3 groups · next notice at 8:00',
                    'alertcount' => 1, 'urgent' => true, 'actions' => []],
            ],
            'alerts' => [
                ['text' => '4 pupils without a menu', 'url' => 'https://example.org/canteen/missing', 'urgent' => true,
                    'due' => $now + 600, 'service' => 'Canteen', 'serviceicon' => 'https://example.org/canteen.svg'],
                ['text' => 'Ana is waiting for an answer', 'url' => '/local/inbox/conversation.php?id=7', 'urgent' => false,
                    'service' => 'Families', 'serviceicon' => ''],
                ['text' => 'Notes to review.', 'url' => 'https://example.org/canteen/notes', 'urgent' => false,
                    'due' => $now + 3 * DAYSECS, 'service' => 'Canteen', 'serviceicon' => 'https://example.org/canteen.svg'],
                ['text' => 'A line that leads nowhere', 'url' => 'ftp://example.org/', 'urgent' => false],
                ['text' => 'One more', 'url' => 'https://example.org/canteen/more', 'urgent' => false, 'service' => 'Canteen'],
                ['text' => 'A screen gives no sign.', 'url' => 'https://example.org/screens/', 'urgent' => true,
                    'service' => 'Screens'],
            ],
        ];
    }

    /**
     * Without the block, no «Your work»: it is the site's choice of having the panel.
     */
    public function test_without_the_block(): void {
        $this->resetAfterTest();
        if (class_exists('\block_oksigeniatembiapo\local\board')) {
            $this->markTestSkipped('The block is installed here.');
        }
        $user = $this->getDataGenerator()->create_user();

        $this->assertNull(yourwork::for_user((int) $user->id));
    }

    /**
     * The doors and the alerts as the app takes them: the doors with something urgent first, then with something waiting,
     * then the rest; every text inert, every address whole and of the web; on the home every urgent alert and the others
     * up to three, with «See all» for the rest.
     */
    public function test_shape(): void {
        global $CFG;
        $this->resetAfterTest();
        $work = yourwork::shape($this->board(time()));

        $titles = ['Canteen', 'Screens', 'Families ｛｛ x ｝｝', 'Library of the school'];
        $this->assertSame($titles, array_column($work['doors'], 'title'));
        $this->assertSame(['local_canteen', 'local_screens', 'local_inbox', 'local_library'], $work['components']);
        [$canteen, $screens, $inbox, $library] = $work['doors'];
        $this->assertSame('One screen without signal, 12 screens on', $screens['statusshort']);
        $this->assertSame('312 menus today', $canteen['statusshort']);
        $this->assertSame($CFG->wwwroot . '/local/inbox/', $inbox['url']);
        $this->assertSame('', $inbox['icon']);
        $this->assertTrue($canteen['urgent']);
        // A dot, not the count of lines: «4 pupils without a menu» is one line and four things.
        $this->assertTrue($canteen['hasalerts']);
        $this->assertSame('Something urgent to sort out', $canteen['alertlabel']);
        $this->assertSame('Something to sort out', $inbox['alertlabel']);
        $this->assertTrue($canteen['dot']);
        $this->assertFalse($canteen['hasbadge']);
        $menu = ['label' => 'Menu of the day', 'countshown' => '', 'countlabel' => '',
            'url' => $CFG->wwwroot . '/local/canteen/today.php',
            'browser' => false, 'count' => 0, 'hascount' => false, 'level' => 'attend', 'isnew' => false];
        $this->assertSame([$menu], $canteen['actions']);
        $this->assertFalse($library['hasalerts']);

        $texts = ['4 pupils without a menu', 'Ana is waiting for an answer', 'Notes to review', 'One more',
            'A screen gives no sign'];
        $this->assertSame($texts, array_column($work['alerts'], 'text'));
        $shown = ['4 pupils without a menu', 'A screen gives no sign', 'Ana is waiting for an answer'];
        $this->assertSame($shown, array_column($work['shown'], 'text'));
        $this->assertTrue($work['hasmore']);
        $this->assertSame(5, $work['total']);
        $this->assertSame('', $work['beyondlabel']);
        [$missing, $ana] = $work['alerts'];
        $this->assertTrue($missing['urgent']);
        $this->assertSame('Canteen', $missing['service']);
        $this->assertSame('https://example.org/canteen.svg', $missing['icon']);
        // When it is due only orders the list, as in the block.
        $this->assertArrayNotHasKey('due', $missing);
        $this->assertSame($CFG->wwwroot . '/local/inbox/conversation.php?id=7', $ana['url']);
    }

    /**
     * The block's 0.5.0 (contract 3): how many things wait, and not how many lines. A door has a number, the sum of what its
     * lines count, which opens the first of them; a shortcut, what waits behind it and whether it is new; the lines of the
     * home and the line of the day count things too. A service that did not answer counts nothing.
     */
    public function test_counts(): void {
        global $CFG;
        $this->resetAfterTest();
        $board = $this->board(time());
        $board['doors'][0] += ['badge' => 7, 'badgeurl' => 'https://example.org/canteen/missing'];
        $board['doors'][0]['actions'][] = ['label' => 'Requests', 'url' => '/local/canteen/requests.php', 'count' => 3,
            'isnew' => true];
        $board['doors'][1] += ['badge' => 154, 'badgelabel' => '99+', 'badgeurl' => 'javascript:alert(1)'];
        $board['doors'][4] += ['badge' => 1, 'badgelabel' => '1', 'badgeurl' => 'https://example.org/screens/',
            'badgetitle' => '1 to sort out; the first: A screen gives no sign.'];
        $board['doors'][3] += ['badge' => 0, 'badgeurl' => 'https://example.org/library/'];
        $board['alerts'][0]['count'] = 4;
        $board['alerts'][1]['count'] = 54;
        $board['alerts'][4]['count'] = 2;
        $board['alerts'][2]['count'] = 0;
        $board['alerts'][] = ['text' => 'Since 8:02 it does not answer. What it had may still be waiting.',
            'url' => 'https://example.org/screens/', 'unknown' => true, 'count' => 9, 'service' => 'Screens'];
        $work = yourwork::shape($board);

        [$canteen, $screens, $inbox, $library] = $work['doors'];
        $this->assertTrue($canteen['hasbadge']);
        $this->assertSame(7, $canteen['badge']);
        $this->assertSame('7', $canteen['badgeshown']);
        $this->assertSame('7 to sort out in Canteen, something urgent', $canteen['badgelinklabel']);
        $this->assertFalse($canteen['dot']);
        $this->assertSame('7 to sort out in Canteen, something urgent', $canteen['badgelabel']);
        $this->assertSame(['url' => 'https://example.org/canteen/missing', 'browser' => false], $canteen['badgeto']);
        [$today, $requests] = $canteen['actions'];
        $this->assertFalse($today['hascount']);
        $this->assertSame(3, $requests['count']);
        $this->assertTrue($requests['hascount']);
        $this->assertSame('3 to sort out', $requests['countlabel']);
        $this->assertTrue($requests['isnew']);
        // A number whose address leads nowhere opens nothing of its own: the door does. Past 99, the bubble says it as the
        // block does; whole, to screen readers.
        $this->assertSame(154, $inbox['badge']);
        $this->assertSame('99+', $inbox['badgeshown']);
        $this->assertNull($inbox['badgeto']);
        $this->assertSame('154 to sort out in Families ｛｛ x ｝｝', $inbox['badgelabel']);
        // The number that opens the first thing says which it is, and that it is urgent.
        $this->assertSame('Urgent: 1 to sort out; the first: A screen gives no sign.', $screens['badgelinklabel']);
        $this->assertFalse($screens['dot']);
        // Nothing waiting, nothing drawn.
        $this->assertFalse($library['hasbadge']);
        $this->assertFalse($library['dot']);

        // Lines: 4 + 54 + 0 + 2 + 1 things known (a line that says 0 adds nothing); the one that did not answer, nothing.
        $this->assertSame(61, $work['total']);
        $this->assertSame([4, 54, 0, 2, 1, 0], array_column($work['alerts'], 'count'));
        // On the home, the two urgent and the one that did not answer; the rest, in «See all», with no line that only counts.
        $this->assertTrue($work['hasmore']);
        $this->assertArrayNotHasKey('morelabel', $work);
        // Lines that count nothing of their own still say that something waits.
        $zero = $board;
        $zero['alerts'] = array_map(fn(array $alert): array => ['count' => 0] + $alert, $board['alerts']);
        $this->assertSame(5, yourwork::shape($zero)['total']);
        $this->assertSame($CFG->wwwroot . '/local/inbox/conversation.php?id=7', $work['alerts'][1]['url']);
    }

    /**
     * Past what «See all» shows, a line leads to the whole list on the web, and says where, not how many.
     */
    public function test_counts_beyond(): void {
        $this->resetAfterTest();
        $board = $this->board(time());
        $board['alerts'] = array_map(fn(int $i): array => ['text' => 'Waiting ' . $i, 'url' => 'https://example.org/' . $i,
            'urgent' => false, 'count' => 10, 'service' => 'Canteen'], range(1, yourwork::ALL_ALERTS + 2));
        $work = yourwork::shape($board);

        $this->assertSame(10 * (yourwork::ALL_ALERTS + 2), $work['total']);
        $this->assertSame('The whole list, on the web', $work['beyondlabel']);
    }

    /**
     * A name that says twice what its logo says keeps its second part; a line of state on the home, whole parts only.
     */
    public function test_name_and_short(): void {
        $this->assertSame('Library of the school', yourwork::name('Library · Library of the school'));
        $this->assertSame('Canteen, North', yourwork::name('Canteen · North'));
        $this->assertSame('Library', yourwork::name('Library'));
        $long = 'A first part that is longer than two lines of a half door';
        $this->assertSame($long, yourwork::short($long . ' · and more'));
        $this->assertSame('', yourwork::short(''));
    }

    /**
     * A hard limit: on the home, six urgent at most and a line with how many more, marked when urgent ones are among them;
     * in «See all», fifty, and a line to the rest on the web.
     */
    public function test_limits(): void {
        global $CFG;
        $this->resetAfterTest();
        $board = $this->board(time());
        $alert = fn(int $i, bool $urgent): array => ['text' => ($urgent ? 'Urgent ' : 'Waiting ') . $i,
            'url' => 'https://example.org/canteen/' . $i, 'urgent' => $urgent, 'service' => 'Canteen'];
        $board['alerts'] = array_merge(
            array_map(fn(int $i): array => $alert($i, true), range(1, 8)),
            array_map(fn(int $i): array => $alert($i, false), range(1, 60))
        );
        $work = yourwork::shape($board);

        $this->assertSame(68, $work['total']);
        $this->assertSame(array_map(fn(int $i): string => 'Urgent ' . $i, range(1, 6)), array_column($work['shown'], 'text'));
        $this->assertCount(yourwork::ALL_ALERTS, $work['alerts']);
        $this->assertSame('The whole list, on the web', $work['beyondlabel']);
        $this->assertSame($CFG->wwwroot . '/my/', $work['beyondurl']);

        // Two urgent: both, and one more to make three.
        $board['alerts'] = array_merge([$alert(1, true), $alert(2, true)], [$alert(1, false), $alert(2, false)]);
        $work = yourwork::shape($board);
        $this->assertSame(['Urgent 1', 'Urgent 2', 'Waiting 1'], array_column($work['shown'], 'text'));
    }

    /**
     * A service that did not answer: its door after those with something urgent, its line always on the home, even with six
     * urgent, and whole; it counts as nothing known. An old block, which says nothing of it, changes nothing.
     */
    public function test_a_service_that_did_not_answer(): void {
        global $OUTPUT;
        $this->resetAfterTest();
        $board = $this->board(time());
        $says = 'No answer since 9:12. There may be something to sort out: go in and check.';
        $board['doors'][3]['silent'] = true;
        $board['doors'][3]['status'] = 'No answer since 9:12';
        $silent = ['text' => $says, 'url' => 'https://example.org/library/', 'level' => 'unknown', 'urgent' => false,
            'unknown' => true, 'service' => 'Library · Library of the school'];
        $work = yourwork::shape(['doors' => $board['doors'], 'alerts' => array_merge($board['alerts'], [$silent])]);

        $titles = ['Canteen', 'Screens', 'Library of the school', 'Families ｛｛ x ｝｝'];
        $this->assertSame($titles, array_column($work['doors'], 'title'));
        $library = $work['doors'][2];
        $this->assertTrue($library['silent']);
        $this->assertFalse($library['hasalerts']);
        $this->assertSame('', $library['alertlabel']);
        $this->assertSame('It is not known whether there is something to sort out', $library['silentlabel']);
        $this->assertSame('No answer since 9:12', $library['statusshort']);
        $this->assertFalse($work['doors'][0]['silent']);
        $this->assertTrue($work['unsure']);
        $this->assertSame(5, $work['total']);
        $this->assertSame(['4 pupils without a menu', 'A screen gives no sign', $says], array_column($work['shown'], 'text'));

        // Even with more urgent ones than the home or «See all» show.
        $many = array_map(fn(int $i): array => ['text' => 'Urgent ' . $i, 'url' => 'https://example.org/' . $i,
            'urgent' => true], range(1, 60));
        $full = yourwork::shape(['doors' => $board['doors'], 'alerts' => array_merge($many, [$silent])]);
        $this->assertCount(yourwork::HOME_URGENT + 1, $full['shown']);
        $this->assertSame($says, end($full['shown'])['text']);
        $this->assertCount(yourwork::ALL_ALERTS + 1, $full['alerts']);
        $this->assertSame($says, end($full['alerts'])['text']);
        $this->assertSame('The whole list, on the web', $full['beyondlabel']);

        $home = $OUTPUT->render_from_template('local_oksigeniaaty/mobile_home', [
            'work' => ['heading' => 'Your work', 'seeall' => 'See all', 'short' => true] + $work,
        ]);
        $this->assertSame(1, substr_count($home, 'class="aty-puerta aty-callado"'));
        $this->assertSame(1, substr_count($home, 'class="aty-event aty-aviso aty-nivel-unknown aty-callado"'));
        $this->assertStringContainsString('role="img" aria-label="It is not known whether', $home);

        // Only that service: its door opens, with its line inside it.
        $one = yourwork::shape(['doors' => [$board['doors'][3]], 'alerts' => [$silent]]);
        $this->assertTrue($one['single']);
        $this->assertSame(0, $one['total']);
        $html = $OUTPUT->render_from_template('local_oksigeniaaty/mobile_home_work', [
            'work' => ['heading' => 'Your work', 'seeall' => 'See all'] + $one,
        ]);
        $this->assertStringContainsString('class="aty-puerta-abierta-aviso aty-nivel-unknown aty-callado"', $html);
        $this->assertStringNotContainsString('aty-puerta-abierta-punto', $html);

        $this->assertFalse(yourwork::shape($this->board(time()))['unsure']);
    }

    /**
     * «See all» only when the panel has more than the home: here, two alerts and no shortcuts. Without doors, nothing.
     */
    public function test_see_all_and_nothing(): void {
        $this->resetAfterTest();
        $now = time();
        $board = $this->board($now);
        $board['alerts'] = array_slice($board['alerts'], 0, 2);
        $board['doors'][0]['actions'] = [];

        $this->assertFalse(yourwork::shape($board)['hasmore']);
        $this->assertNull(yourwork::shape(['doors' => [], 'alerts' => $board['alerts']]));
        $this->assertNull(yourwork::shape(['doors' => [['title' => 'No address']]]));
    }

    /**
     * With a single door that has something waiting, the home opens it with its alerts inside (single); with two doors,
     * or a single one with nothing waiting, it does not.
     */
    public function test_single_door(): void {
        $this->resetAfterTest();
        $board = $this->board(time());
        $inbox = $board['doors'][1];
        $alert = $board['alerts'][1];

        $this->assertTrue(yourwork::shape(['doors' => [$inbox], 'alerts' => [$alert]])['single']);
        $this->assertFalse(yourwork::shape(['doors' => [$inbox], 'alerts' => []])['single']);
        $this->assertFalse(yourwork::shape(['doors' => [$inbox, $board['doors'][0]], 'alerts' => [$alert]])['single']);
    }

    /**
     * What the app receives: the alerts that open in its own window, the doors, and «See all» opening the whole panel.
     */
    public function test_templates(): void {
        global $OUTPUT;
        $this->resetAfterTest();
        $now = time();
        $work = yourwork::shape($this->board($now));

        $home = $OUTPUT->render_from_template('local_oksigeniaaty/mobile_home', [
            'work' => ['heading' => 'Your work', 'seeall' => 'See all', 'short' => true] + $work,
        ]);
        $this->assertStringContainsString('method="mobile_work"', $home);
        $this->assertStringContainsString('class="aty-event aty-aviso aty-nivel-urgent aty-urgent"', $home);
        $this->assertStringContainsString('inApp="true"', $home);
        $this->assertStringContainsString('class="aty-puerta aty-urgent"', $home);
        // The door's dot says what it means; an urgent line says so to screen readers, not only with its colour.
        $dot = '<span class="aty-puerta-punto" role="img" aria-label="Something urgent to sort out">';
        $this->assertStringContainsString($dot, $home);
        $this->assertStringNotContainsString('aty-puerta-avisos', $home);
        $this->assertStringContainsString('<span class="sr-only">Urgent: </span>4 pupils without a menu', $home);
        $this->assertStringNotContainsString('<span class="sr-only">Urgent: </span>Ana', $home);
        // The rest, in «See all», with no line that only says how many more.
        $this->assertStringNotContainsString('more to sort out', $home);
        $this->assertSame(1, substr_count($home, 'method="mobile_work"'));
        $this->assertStringNotContainsString('One more', $home);
        $this->assertStringContainsString('12 screens on', $home);
        $this->assertStringNotContainsString('3 groups', $home);

        $page = $OUTPUT->render_from_template('local_oksigeniaaty/mobile_work', [
            'hasdoors' => true, 'hasalerts' => true, 'groups' => $work['groups'], 'doors' => $work['doors'],
            'alertsheading' => 'To sort out', 'servicesheading' => 'Your services',
        ]);
        $this->assertStringContainsString('One more', $page);
        $this->assertStringContainsString('3 groups', $page);
        $this->assertStringContainsString('Menu of the day', $page);
        // Staff pages of the web, signed in, never through a plugin's handler of links: Ayvurenda's took «Catalogue» to the
        // reader's page of the library (seen on the Pixel, 20 November 2026).
        $this->assertStringContainsString('capture="false" inApp="true"', $home);
        $this->assertStringContainsString('capture="false" inApp="true"', $page);
        $this->assertStringNotContainsString('capture="true"', $page);

        $this->assertStringNotContainsString('on the web', $page);
        $beyond = $OUTPUT->render_from_template('local_oksigeniaaty/mobile_work', [
            'hasdoors' => true, 'hasalerts' => true, 'groups' => $work['groups'], 'doors' => [],
            'beyondlabel' => 'The whole list, on the web', 'beyondurl' => 'https://example.org/my/',
        ]);
        $this->assertStringContainsString('href="https://example.org/my/" capture="false" inApp="true"', $beyond);

        // With the block's 0.5.0: the number on the door's corner, a link of its own to the first thing; the shortcut, what
        // waits behind it and whether it is new.
        $board = $this->board($now);
        $board['doors'][0] += ['badge' => 7, 'badgeurl' => 'https://example.org/canteen/missing'];
        $board['doors'][0]['actions'][0] += ['count' => 3, 'isnew' => true];
        $board['doors'][1] += ['badge' => 54, 'badgeurl' => ''];
        $board['doors'][0]['actions'][0] += ['countlabel' => '3'];
        $counted = yourwork::shape($board);
        $home = $OUTPUT->render_from_template('local_oksigeniaaty/mobile_home', [
            'work' => ['heading' => 'Your work', 'seeall' => 'See all', 'short' => true] + $counted,
        ]);
        $link = '<a class="aty-globito aty-globito-enlace aty-nivel-urgent aty-globito-urgente" core-link ' .
            'href="https://example.org/canteen/missing" capture="false" inApp="true" ' .
            'aria-label="7 to sort out in Canteen, something urgent"><span class="aty-signo" aria-hidden="true">';
        $this->assertStringContainsString($link, $home);
        $this->assertMatchesRegularExpression('#</svg></span>\s*7</a>#', $home);
        $this->assertStringContainsString(
            '<span class="aty-globito aty-nivel-attend" role="img" aria-label="54 to sort out in Families',
            $home
        );
        $page = $OUTPUT->render_from_template('local_oksigeniaaty/mobile_work', [
            'hasdoors' => true, 'hasalerts' => false, 'alerts' => [], 'doors' => $counted['doors'],
            'servicesheading' => 'Your services',
        ]);
        $this->assertStringContainsString('<span class="aty-nuevo">New</span>', $page);
        $this->assertStringContainsString('<span aria-hidden="true">3</span><span class="sr-only">3 to sort out</span>', $page);
        // One door, opened: its number in its head.
        $single = $OUTPUT->render_from_template('local_oksigeniaaty/mobile_home', [
            'work' => ['heading' => 'Your work', 'seeall' => 'See all', 'short' => true]
                + yourwork::shape(['doors' => [$board['doors'][0]], 'alerts' => [$board['alerts'][0]]]),
        ]);
        $this->assertStringContainsString('aty-puerta-abierta', $single);
        $this->assertStringContainsString('aria-label="7 to sort out in Canteen, something urgent"><span class="aty-signo"', $single);
        $this->assertMatchesRegularExpression('#</svg></span>\s*7</span>#', $single);

        $none = $OUTPUT->render_from_template('local_oksigeniaaty/mobile_work', ['hasdoors' => false, 'none' => 'Nothing.']);
        $this->assertStringContainsString('Nothing.', $none);
    }

    /**
     * The classes of the block's 0.6.0 (contract 4): each line, door and shortcut keeps its own, «today» is what someone
     * waits for, and «See all» goes by class, in the block's order, with the name and the lines of each. An older block
     * still gets urgent or waiting.
     */
    public function test_levels(): void {
        global $OUTPUT;
        $this->resetAfterTest();

        $board = $this->board(time());
        $board['alerts'] = [
            ['text' => 'Two courses without a menu', 'url' => 'https://example.org/1', 'level' => 'urgent', 'urgent' => true,
                'count' => 2],
            ['text' => 'Eight books late', 'url' => 'https://example.org/2', 'level' => 'attend', 'count' => 8],
            ['text' => 'Five books without a cover', 'url' => 'https://example.org/3', 'level' => 'review', 'count' => 5],
            ['text' => 'Families to answer today', 'url' => 'https://example.org/4', 'level' => 'today', 'count' => 1],
            ['text' => 'An old block\'s line', 'url' => 'https://example.org/5', 'count' => 1],
        ];
        $board['doors'][0]['level'] = 'review';
        $board['doors'][0]['actions'][0] += ['count' => 5, 'level' => 'review'];
        $work = yourwork::shape($board);

        $this->assertSame(['urgent', 'attend', 'review', 'attend', 'attend'], array_column($work['alerts'], 'level'));
        $this->assertSame('To review', $work['alerts'][2]['levellabel']);
        $this->assertSame('review', $work['doors'][array_search('Canteen', array_column($work['doors'], 'title'))]['level']);
        $groups = array_map(
            fn(array $group): string => $group['level'] . ':' . $group['label'] . ':' . $group['linecount'],
            $work['groups']
        );
        $this->assertSame(['urgent:Urgent:1', 'attend:To attend to:3', 'review:To review:1'], $groups);

        $page = $OUTPUT->render_from_template('local_oksigeniaaty/mobile_work', [
            'hasdoors' => true, 'hasalerts' => true, 'groups' => $work['groups'], 'doors' => $work['doors'],
            'alertsheading' => 'To sort out', 'servicesheading' => 'Your services',
        ]);
        $this->assertStringContainsString('<h3 class="aty-grupo aty-nivel-review"><span class="aty-signo"', $page);
        $this->assertStringContainsString(
            '<span class="aty-grupo-nombre">To attend to</span><span class="aty-grupo-cuenta">3</span>',
            $page
        );
        $this->assertStringContainsString('<span class="sr-only">To review: </span>Five books without a cover', $page);
        $this->assertStringContainsString('<span class="aty-globito aty-nivel-review"><span class="aty-signo"', $page);
    }
}
