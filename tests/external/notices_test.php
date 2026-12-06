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

namespace local_oksigeniaaty\external;

use core_external\external_api;

/**
 * The app's two calls on the notices: what asks something and the bell, and a notice back to unread.
 *
 * @package    local_oksigeniaaty
 * @category   test
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniaaty\external\get_notices
 * @covers     \local_oksigeniaaty\external\mark_notice_unread
 */
final class notices_test extends \advanced_testcase {
    /**
     * A notice of the dining hall that waits for the person's approval.
     *
     * @param \stdClass $user The person.
     * @param bool $read Whether it has been read.
     * @return int Its id.
     */
    private function held(\stdClass $user, bool $read = false): int {
        global $DB;

        return (int) $DB->insert_record('notifications', (object) [
            'useridfrom' => \core_user::NOREPLY_USER, 'useridto' => $user->id, 'subject' => 'The order & the mail wait',
            'fullmessage' => 'x', 'fullmessageformat' => FORMAT_PLAIN, 'fullmessagehtml' => '', 'smallmessage' => 'x',
            'component' => 'local_oksigeniameals', 'eventtype' => 'sendsheld',
            'contexturl' => 'https://example.com/held.php', 'contexturlname' => 'See what is held',
            'timecreated' => time(), 'timeread' => $read ? time() : null,
        ]);
    }

    /**
     * The current user's: the bell alone, and everything.
     */
    public function test_get_notices(): void {
        $this->resetAfterTest();
        \local_oksigeniaaty\local\notices::reset();
        $user = $this->getDataGenerator()->create_user();
        $this->held($user);
        $this->held($this->getDataGenerator()->create_user());
        $this->setUser($user);

        $bell = external_api::clean_returnvalue(get_notices::execute_returns(), get_notices::execute(true));
        $this->assertSame(['count' => 1, 'groups' => [], 'kinds' => []], $bell);

        $all = external_api::clean_returnvalue(get_notices::execute_returns(), get_notices::execute());
        $this->assertSame(1, $all['count']);
        $this->assertCount(1, $all['groups']);
        $this->assertSame('The order &amp; the mail wait', $all['groups'][0]['headline']);
        $this->assertSame('See what is held', $all['groups'][0]['places'][0]['label']);
        $this->assertCount(1, $all['kinds']);
        $this->assertTrue($all['kinds'][0]['asks']);
    }

    /**
     * Back to unread: one's own, and not another's.
     */
    public function test_mark_notice_unread(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $mine = $this->held($user, true);
        $theirs = $this->held($this->getDataGenerator()->create_user(), true);
        $this->setUser($user);

        $done = external_api::clean_returnvalue(mark_notice_unread::execute_returns(), mark_notice_unread::execute($mine));
        $this->assertTrue($done['done']);
        $done = external_api::clean_returnvalue(mark_notice_unread::execute_returns(), mark_notice_unread::execute($theirs));
        $this->assertFalse($done['done']);
    }
}
