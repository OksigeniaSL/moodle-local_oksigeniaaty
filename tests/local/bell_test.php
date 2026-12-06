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
 * The app's bell counts what reached the web's bell or the app, and nothing that went only by e-mail.
 *
 * @package    local_oksigeniaaty
 * @category   test
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_oksigeniaaty\local\bell
 * @covers     \local_oksigeniaaty\observer
 */
final class bell_test extends \advanced_testcase {
    /** @var string The preference of Moodle's «new sign-in» notice. */
    private const PREF = 'message_provider_moodle_newlogin_enabled';

    /**
     * The web's bell, the mail and the app's way of Moodle, all on.
     */
    protected function setUp(): void {
        global $DB;

        parent::setUp();
        $this->resetAfterTest();
        // Each person chooses, as on a school's site: a fresh Moodle locks the notice to every way.
        foreach (['popup', 'email', 'airnotifier'] as $name) {
            $DB->set_field('message_processors', 'enabled', 1, ['name' => $name]);
            set_config($name . '_provider_moodle_newlogin_locked', 0, 'message');
        }
        // The app's way is ready only with a bridge to send through.
        set_config('airnotifierurl', 'https://push.example.com');
        set_config('airnotifierport', 443);
        set_config('airnotifieraccesskey', 'test');
        set_config('airnotifierappname', 'test');
        set_config('airnotifiermobileappname', 'com.example.app');
        get_message_processors(true, true);
    }

    /**
     * Moodle's «new sign-in» notice to a person, as Moodle leaves it once its ways have run: kept, in the web's bell when
     * it went there, and the event that says it was sent.
     *
     * Not through message_send(): on PostgreSQL the tests run inside a transaction, and Moodle holds the ways and that
     * event until it is committed, so they would never run here.
     *
     * @param \stdClass $user Whom to.
     * @param bool $webbell Whether it went to the web's bell.
     * @return \stdClass The notification as it is kept afterwards.
     */
    private function notice(\stdClass $user, bool $webbell): \stdClass {
        global $DB;

        $id = $DB->insert_record('notifications', (object) [
            'useridfrom' => \core_user::NOREPLY_USER, 'useridto' => $user->id, 'subject' => 'New sign-in',
            'fullmessage' => 'Someone signed in.', 'fullmessageformat' => FORMAT_PLAIN, 'fullmessagehtml' => '',
            'smallmessage' => 'Someone signed in.', 'component' => 'moodle', 'eventtype' => 'newlogin',
            'timecreated' => time(),
        ]);
        if ($webbell) {
            $DB->insert_record('message_popup_notifications', (object) ['notificationid' => $id]);
        }
        \core\event\notification_sent::create_from_ids(\core_user::NOREPLY_USER, (int) $user->id, $id, SITEID)->trigger();

        return $DB->get_record('notifications', ['id' => $id], '*', MUST_EXIST);
    }

    /**
     * Only by e-mail: kept, but read, so it does not light the app's bell.
     */
    public function test_mail_only_is_read(): void {
        $user = $this->getDataGenerator()->create_user();
        set_user_preference(self::PREF, 'email', $user);

        $this->assertNotNull($this->notice($user, false)->timeread);
    }

    /**
     * To the web's bell: unread, as on the web.
     */
    public function test_web_bell_stays_unread(): void {
        $user = $this->getDataGenerator()->create_user();
        set_user_preference(self::PREF, 'email,popup', $user);

        $this->assertNull($this->notice($user, true)->timeread);
    }

    /**
     * To the app: unread. Without the app's way in the site, it went nowhere to be seen, and is read.
     */
    public function test_app_way_counts_only_when_on(): void {
        global $DB;

        $user = $this->getDataGenerator()->create_user();
        set_user_preference(self::PREF, 'email,airnotifier', $user);
        $this->assertTrue(bell::to_app((int) $user->id, 'moodle', 'newlogin'));
        $this->assertNull($this->notice($user, false)->timeread);

        $DB->set_field('message_processors', 'enabled', 0, ['name' => 'airnotifier']);
        get_message_processors(true, true);
        $this->assertFalse(bell::to_app((int) $user->id, 'moodle', 'newlogin'));
        $this->assertNotNull($this->notice($user, false)->timeread);
    }

    /**
     * With no choice of their own, the site's; and what the site locks, whatever they chose.
     */
    public function test_site_default_and_lock(): void {
        $user = $this->getDataGenerator()->create_user();
        set_config(self::PREF, 'email,airnotifier', 'message');
        set_config('airnotifier_provider_moodle_newlogin_locked', 0, 'message');
        $this->assertTrue(bell::to_app((int) $user->id, 'moodle', 'newlogin'));

        set_config(self::PREF, 'email', 'message');
        $this->assertFalse(bell::to_app((int) $user->id, 'moodle', 'newlogin'));

        set_user_preference(self::PREF, 'airnotifier', $user);
        $this->assertTrue(bell::to_app((int) $user->id, 'moodle', 'newlogin'));

        set_config('airnotifier_provider_moodle_newlogin_locked', 1, 'message');
        $this->assertFalse(bell::to_app((int) $user->id, 'moodle', 'newlogin'));
    }

    /**
     * On the first install, what is already there unread and reached no screen is marked as read; nothing else.
     */
    public function test_tidy(): void {
        global $DB;

        $mailonly = $this->getDataGenerator()->create_user();
        $app = $this->getDataGenerator()->create_user();
        set_user_preference(self::PREF, 'email', $mailonly);
        set_user_preference(self::PREF, 'email,airnotifier', $app);
        $row = fn(\stdClass $user) => $DB->insert_record('notifications', (object) [
            'useridfrom' => \core_user::NOREPLY_USER, 'useridto' => $user->id, 'subject' => 'New sign-in',
            'fullmessage' => '', 'fullmessageformat' => FORMAT_PLAIN, 'fullmessagehtml' => '', 'smallmessage' => '',
            'component' => 'moodle', 'eventtype' => 'newlogin', 'timecreated' => time(),
        ]);
        $mail = $row($mailonly);
        $bellid = $row($mailonly);
        $DB->insert_record('message_popup_notifications', (object) ['notificationid' => $bellid]);
        $pushed = $row($app);

        $this->assertSame(1, bell::tidy());
        $this->assertNotNull($DB->get_field('notifications', 'timeread', ['id' => $mail]));
        $this->assertNull($DB->get_field('notifications', 'timeread', ['id' => $bellid]));
        $this->assertNull($DB->get_field('notifications', 'timeread', ['id' => $pushed]));
        $this->assertSame(0, bell::tidy());
    }
}
