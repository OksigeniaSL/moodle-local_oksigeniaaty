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

namespace local_oksigeniaaty;

/**
 * Event observers for local_oksigeniaaty.
 *
 * @package    local_oksigeniaaty
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class observer {
    /**
     * Keep the app's remote CSS pointing at this plugin when the client CSS or mobilecssurl changes.
     *
     * Boost Union points $CFG->mobilecssurl at its own styles.php when its settings are saved; this points it back at
     * the plugin, whose stylesheet serves that CSS too, and refreshes the cache version when the Boost Union app CSS
     * box changes. Reclaiming writes the same value once things settle, so it does not loop.
     *
     * @param \core\event\config_log_created $event The config change event.
     * @return void
     */
    public static function config_log_created(\core\event\config_log_created $event): void {
        global $CFG;

        $other = $event->get_data()['other'] ?? [];
        $name = (string) ($other['name'] ?? '');
        $plugin = (string) ($other['plugin'] ?? '');

        $relevant = ($name === 'mobilecssurl' && ($plugin === '' || $plugin === 'core'))
            || ($plugin === 'theme_boost_union' && $name === 'mobilescss');
        if (!$relevant) {
            return;
        }

        require_once($CFG->dirroot . '/local/oksigeniaaty/lib.php');
        local_oksigeniaaty_refresh_appcss();
    }

    /**
     * A notification has been sent: if it went only by e-mail or another way that is not a screen, it does not light the
     * app's bell (local\bell). Never in the way of the sending.
     *
     * @param \core\event\notification_sent $event The event.
     * @return void
     */
    public static function notification_sent(\core\event\notification_sent $event): void {
        try {
            \local_oksigeniaaty\local\bell::sent((int) $event->objectid);
        } catch (\Throwable $e) {
            debugging('Aty: the bell could not look at a notification: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * An adult has left their family: the account the app made for them goes too. A real account of the site stays.
     *
     * @param \core\event\base $event The family plugin's event.
     * @return void
     */
    public static function family_adult_removed(\core\event\base $event): void {
        if ($event->relateduserid) {
            \local_oksigeniaaty\local\familyaccount::remove((int) $event->relateduserid);
        }
    }

    /**
     * An adult of a family changed: the account the app made for them takes the name they go by (Oksigenia Family 0.3.48
     * and later), so that every notice of the site greets them by it.
     *
     * @param \core\event\base $event The event.
     * @return void
     */
    public static function family_adult_updated(\core\event\base $event): void {
        \local_oksigeniaaty\local\familyaccount::rename((int) $event->objectid);
    }

    /**
     * A deleted account: its PIN goes too, as nobody can sign in with it any more.
     *
     * @param \core\event\user_deleted $event The event.
     * @return void
     */
    public static function user_deleted(\core\event\user_deleted $event): void {
        \local_oksigeniaaty\local\pin::delete((int) $event->objectid);
    }
}
