<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_oksigeniaaty\local;

/**
 * The notices in two: what asks something, by kind and with where it is done, and the rest; the bell counts the first.
 *
 * @package    local_oksigeniaaty
 * @category   test
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniaaty\local\notices
 */
final class notices_test extends \advanced_testcase {
    /** @var int A clock for the notices, so that their order is known. */
    private int $clock = 1765000000;

    /**
     * A clean catalogue for each test.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        notices::reset();
    }

    /**
     * A notice to a person, as Moodle keeps it; each one a minute after the one before.
     *
     * @param \stdClass $user The person.
     * @param string $kind component/eventtype.
     * @param string $subject Its subject.
     * @param string $url Where it leads.
     * @param bool $read Whether it has been read.
     * @param int|null $time When it came, if not the clock's next minute.
     * @return int Its id.
     */
    private function notice(
        \stdClass $user,
        string $kind,
        string $subject,
        string $url = '',
        bool $read = false,
        ?int $time = null
    ): int {
        global $DB;

        [$component, $eventtype] = explode('/', $kind);
        $this->clock = $time ?? $this->clock + 60;

        return (int) $DB->insert_record('notifications', (object) [
            'useridfrom' => \core_user::NOREPLY_USER, 'useridto' => $user->id, 'subject' => $subject,
            'fullmessage' => $subject, 'fullmessageformat' => FORMAT_PLAIN, 'fullmessagehtml' => '',
            'smallmessage' => $subject, 'component' => $component, 'eventtype' => $eventtype,
            'contexturl' => $url, 'contexturlname' => $url === '' ? '' : 'Go to ' . basename($url),
            'timecreated' => $this->clock, 'timeread' => $read ? $this->clock : null,
        ]);
    }

    /**
     * «Your work» of a canteen with one sending held, for whoever asks, and nothing known of any other plugin.
     *
     * @param string $page Where its line goes.
     */
    private function canteen_holds_one(string $page): void {
        notices::use_work(fn(string $component, int $userid): ?array => $component !== 'local_oksigeniameals' ? null : [[
            'key' => 'local_oksigeniameals',
            'title' => 'Canteen',
            'url' => 'https://www.example.com/moodle/local/oksigeniameals/index.php',
            'alerts' => [
                ['text' => '1 sending waits for your approval before going.', 'url' => $page, 'level' => 'attend',
                    'count' => 1],
                ['text' => '31 families have not had their letter', 'level' => 'attend', 'count' => 31,
                    'url' => 'https://www.example.com/moodle/local/oksigeniameals/answers.php?tab=letters&centreid=1'],
            ],
            'actions' => [
                ['label' => 'Answers of the families', 'url' => 'https://www.example.com/moodle/local/oksigeniameals/answers.php'],
            ],
        ]]);
    }

    /**
     * Which kinds ask: those named, and nothing else.
     */
    public function test_asks(): void {
        $this->assertTrue(notices::asks('local_oksigeniameals', 'sendsheld'));
        $this->assertTrue(notices::asks('local_oksigeniaeguahe', 'proposal'));
        $this->assertTrue(notices::asks('mod_assign', 'assign_overdue'));
        $this->assertTrue(notices::asks('mod_quiz', 'attempt_overdue'));
        $this->assertFalse(notices::asks('local_oksigeniameals', 'familytomorrow'));
        $this->assertFalse(notices::asks('moodle', 'newlogin'));
        $this->assertFalse(notices::asks('local_someoneelse', 'proposal'));
    }

    /**
     * The bell and the groups: only the unread that ask, of the person, one group a kind, the newest first; several
     * of a kind in one place with its words for several, and in several places, with no words for several, with the name
     * of the kind.
     */
    public function test_groups(): void {
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $held = 'https://example.com/local/oksigeniameals/held.php';

        $this->notice($user, 'local_oksigeniameals/sendsheld', 'The order of the 7th waits', $held);
        $this->notice($user, 'local_oksigeniameals/sendsheld', 'The mail to 3B waits', $held, true);
        $this->notice($user, 'local_oksigeniameals/familytomorrow', 'Tomorrow, rice');
        $this->notice($user, 'mod_quiz/attempt_overdue', 'Essay is overdue', 'https://example.com/mod/quiz/view.php?id=1');
        $this->notice($user, 'mod_quiz/attempt_overdue', 'Map is overdue', 'https://example.com/mod/quiz/view.php?id=2');
        $this->notice($other, 'local_oksigeniameals/sendsheld', 'Not this person\'s', $held);
        $newest = $this->notice($user, 'local_oksigeniameals/sendsheld', 'The order of the 14th waits', $held);

        $this->assertSame(4, notices::count((int) $user->id));
        $groups = notices::groups((int) $user->id);
        $this->assertCount(2, $groups);

        [$meals, $quiz] = $groups;
        $this->assertSame('local_oksigeniameals', $meals['component']);
        $this->assertSame(2, $meals['count']);
        $this->assertSame('2 notices of sendings on hold', $meals['headline']);
        $this->assertSame('Dining hall', $meals['service']);
        $this->assertSame($newest, $meals['ids'][0]);
        $this->assertCount(1, $meals['places']);
        $this->assertSame($held, $meals['places'][0]['url']);
        $this->assertSame('Go to held.php', $meals['places'][0]['label']);
        $this->assertSame('The order of the 14th waits', $meals['places'][0]['subject']);
        $this->assertSame(['The order of the 14th waits', 'The order of the 7th waits'], array_column($meals['notices'], 'subject'));

        $this->assertSame('mod_quiz', $quiz['component']);
        $this->assertSame(get_string('messageprovider:attempt_overdue', 'mod_quiz'), $quiz['headline']);
        $this->assertSame(get_string('modulename', 'mod_quiz'), $quiz['service']);
        $this->assertCount(2, $quiz['places']);
        $this->assertSame('Map is overdue', $quiz['places'][0]['subject']);
    }

    /**
     * One alone says itself.
     */
    public function test_one_says_itself(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->notice($user, 'local_oksigeniaeguahe/newfamily', 'The Rivera family wrote', 'https://example.com/f.php?id=1');

        $this->assertSame('The Rivera family wrote', notices::groups((int) $user->id)[0]['headline']);
    }

    /**
     * Nothing that asks: an empty bell and no groups.
     */
    public function test_nothing_asks(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->notice($user, 'moodle/newlogin', 'New sign-in');

        $this->assertSame(0, notices::count((int) $user->id));
        $this->assertSame([], notices::groups((int) $user->id));
    }

    /**
     * The kinds a person has, each with whether it asks and its service.
     */
    public function test_kinds(): void {
        $user = $this->getDataGenerator()->create_user();
        $this->notice($user, 'moodle/newlogin', 'New sign-in');
        $this->notice($user, 'moodle/newlogin', 'New sign-in again');
        $this->notice($user, 'local_oksigeniameals/sendsheld', 'The order waits', '', true);

        $kinds = notices::kinds((int) $user->id);
        usort($kinds, fn($a, $b) => strcmp($a['component'], $b['component']));
        $this->assertCount(2, $kinds);
        $this->assertSame(['local_oksigeniameals', 'sendsheld', true, 'Dining hall'], array_slice(array_values($kinds[0]), 0, 4));
        $this->assertSame(['moodle', 'newlogin', false, 'Your account'], array_slice(array_values($kinds[1]), 0, 4));
        $this->assertSame('', $kinds[1]['logo']);
    }

    /**
     * Back to unread, only one's own.
     */
    public function test_unread(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $id = $this->notice($user, 'local_oksigeniameals/sendsheld', 'The order waits', '', true);

        $this->assertFalse(notices::unread((int) $other->id, $id));
        $this->assertNotNull($DB->get_field('notifications', 'timeread', ['id' => $id]));
        $this->assertTrue(notices::unread((int) $user->id, $id));
        $this->assertNull($DB->get_field('notifications', 'timeread', ['id' => $id]));
        $this->assertSame(1, notices::count((int) $user->id));
    }

    /**
     * What is done elsewhere leaves by itself: the notices whose page the plugin no longer has, older than a while, are
     * read; what still waits says what waits now, and the bell counts that; a notice just come, and a plugin that says
     * nothing, are left as they are.
     */
    public function test_settle(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        $sends = 'https://www.example.com/moodle/local/oksigeniameals/sends.php?centreid=1';
        $answers = 'https://www.example.com/moodle/local/oksigeniameals/answers.php?centreid=1';
        $this->canteen_holds_one('https://www.example.com/moodle/local/oksigeniameals/sends.php?centreid=1#held');

        $held = [
            $this->notice($user, 'local_oksigeniameals/sendsheld', 'The order of the 7th waits', $sends),
            $this->notice($user, 'local_oksigeniameals/sendsheld', 'The order of the 14th waits', $sends),
        ];
        $done = [
            $this->notice($user, 'local_oksigeniameals/familyanswers', '3 answers of families to see to', $answers),
            $this->notice($user, 'local_oksigeniameals/familyanswers', '4 answers of families to see to', $answers),
        ];
        $details = 'https://www.example.com/moodle/local/oksigeniaeguahe/detalles.php?c=1';
        $birthdays = $this->notice($user, 'local_oksigeniaeguahe/detailsready', '2 birthdays wait', $details);
        $fresh = $this->notice(
            $user,
            'local_oksigeniameals/familyanswers',
            '5 answers of families to see to',
            $answers,
            false,
            time() - 60
        );

        $this->assertSame(3, notices::count((int) $user->id));
        foreach ($done as $id) {
            $this->assertNotNull($DB->get_field('notifications', 'timeread', ['id' => $id]));
        }
        foreach (array_merge($held, [$birthdays, $fresh]) as $id) {
            $this->assertNull($DB->get_field('notifications', 'timeread', ['id' => $id]));
        }

        $groups = array_column(notices::groups((int) $user->id), null, 'eventtype');
        $this->assertSame(1, $groups['sendsheld']['count']);
        $this->assertSame('1 sending waits for your approval before going', $groups['sendsheld']['headline']);
        $this->assertSame(array_reverse($held), $groups['sendsheld']['ids']);
        $this->assertSame(1, $groups['familyanswers']['count']);
        $this->assertSame([$fresh], $groups['familyanswers']['ids']);
        $this->assertSame('5 answers of families to see to', $groups['familyanswers']['headline']);
        $this->assertSame(1, $groups['detailsready']['count']);

        // Once nothing is held, the held go too; the one just come waits its while.
        notices::use_work(fn(string $component, int $userid): ?array => $component !== 'local_oksigeniameals' ? null : [[
            'key' => 'local_oksigeniameals', 'title' => 'Canteen', 'url' => 'https://www.example.com/moodle/', 'alerts' => [],
        ]]);
        $this->assertSame(2, notices::count((int) $user->id));
        $this->assertSame(['familyanswers', 'detailsready'], array_column(notices::groups((int) $user->id), 'eventtype'));
        $this->assertSame(1, notices::settle((int) $user->id, time() + notices::YOUNG));
        $this->assertSame(1, notices::count((int) $user->id));
    }

    /**
     * Not knowing is not nothing: a plugin that fails, that gives the person no door, or has no «Your work», closes nothing;
     * nor does a notice with no page.
     */
    public function test_settle_needs_an_answer(): void {
        $user = $this->getDataGenerator()->create_user();
        $sends = 'https://www.example.com/moodle/local/oksigeniameals/sends.php?centreid=1';
        $this->notice($user, 'local_oksigeniameals/sendsheld', 'The order of the 7th waits', $sends);
        $this->notice($user, 'local_oksigeniameals/sendsheld', 'The order of the 14th waits');

        notices::use_work(function (string $component, int $userid): array {
            throw new \moodle_exception('nopermissions');
        });
        $this->assertSame(0, notices::settle((int) $user->id));
        $this->assertDebuggingCalled();
        notices::use_work(fn(string $component, int $userid): array => []);
        $this->assertSame(0, notices::settle((int) $user->id));
        $this->assertSame(2, notices::count((int) $user->id));

        // With a door and nothing in it, the one with a page goes; the one without stays.
        notices::use_work(fn(string $component, int $userid): array => [['key' => $component, 'title' => 'A', 'url' => $sends]]);
        $this->assertSame(1, notices::settle((int) $user->id));
        $this->assertSame(1, notices::count((int) $user->id));
    }

    /**
     * Only the kinds that close by themselves: what asks and has no such line in «Your work» stays.
     */
    public function test_settles(): void {
        $this->assertTrue(notices::settles('local_oksigeniameals', 'sendsheld'));
        $this->assertTrue(notices::settles('local_oksigeniameals', 'familyanswers'));
        $this->assertTrue(notices::settles('local_oksigeniaeguahe', 'detailsready'));
        $this->assertFalse(notices::settles('local_oksigeniameals', 'dayrequest'));
        $this->assertFalse(notices::settles('local_oksigeniafamily', 'consent'));
        $this->assertFalse(notices::settles('moodle', 'newlogin'));
    }

    /**
     * A page is the same with its parameters in another order or an anchor, and another with another parameter.
     */
    public function test_page(): void {
        $base = 'https://www.example.com/moodle/local/oksigeniameals/answers.php';
        $letters = notices::page($base . '?centreid=1&tab=letters');
        $this->assertSame($letters, notices::page($base . '?tab=letters&centreid=1#listas'));
        $this->assertNotSame(notices::page($base . '?centreid=1'), notices::page($base . '?centreid=1&tab=letters'));
        $this->assertSame('', notices::page(''));
        $this->assertSame('', notices::page('  '));
    }

    /**
     * The task's round closes what is done for everyone, and only what is.
     */
    public function test_settle_all(): void {
        global $DB;

        $sends = 'https://www.example.com/moodle/local/oksigeniameals/sends.php?centreid=1';
        $answers = 'https://www.example.com/moodle/local/oksigeniameals/answers.php?centreid=1';
        $one = $this->getDataGenerator()->create_user();
        $two = $this->getDataGenerator()->create_user();
        $this->canteen_holds_one($sends);
        $kept = $this->notice($one, 'local_oksigeniameals/sendsheld', 'The order waits', $sends);
        $this->notice($one, 'local_oksigeniameals/familyanswers', '2 answers of families to see to', $answers);
        $this->notice($two, 'local_oksigeniameals/familyanswers', '1 answer of a family to see to', $answers);
        $this->notice($two, 'local_oksigeniameals/familyanswers', '2 answers of families to see to', $answers, true);

        $this->assertSame(2, notices::settle_all());
        $this->assertSame(0, notices::settle_all());
        $this->assertNull($DB->get_field('notifications', 'timeread', ['id' => $kept]));
        $this->assertSame(0, $DB->count_records_select('notifications', 'eventtype = ? AND timeread IS NULL', ['familyanswers']));
    }
}
