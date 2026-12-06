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
     * @return int Its id.
     */
    private function notice(\stdClass $user, string $kind, string $subject, string $url = '', bool $read = false): int {
        global $DB;

        [$component, $eventtype] = explode('/', $kind);
        $this->clock += 60;

        return (int) $DB->insert_record('notifications', (object) [
            'useridfrom' => \core_user::NOREPLY_USER, 'useridto' => $user->id, 'subject' => $subject,
            'fullmessage' => $subject, 'fullmessageformat' => FORMAT_PLAIN, 'fullmessagehtml' => '',
            'smallmessage' => $subject, 'component' => $component, 'eventtype' => $eventtype,
            'contexturl' => $url, 'contexturlname' => $url === '' ? '' : 'Go to ' . basename($url),
            'timecreated' => $this->clock, 'timeread' => $read ? $this->clock : null,
        ]);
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
}
