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

namespace local_oksigeniaaty\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Web service: a notice of the current user back to unread, «Keep unread» in the app, to keep it for later. Moodle
 * marks a notice as read and has no way back.
 *
 * @package    local_oksigeniaaty
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mark_notice_unread extends external_api {
    /**
     * The notice.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'notificationid' => new external_value(PARAM_INT, 'The notification, one of the current user\'s'),
        ]);
    }

    /**
     * Back to unread.
     *
     * @param int $notificationid The notice.
     * @return array ['done' => bool]
     */
    public static function execute(int $notificationid): array {
        global $USER;

        ['notificationid' => $notificationid] = self::validate_parameters(
            self::execute_parameters(),
            ['notificationid' => $notificationid]
        );
        self::validate_context(\context_system::instance());

        return ['done' => \local_oksigeniaaty\local\notices::unread((int) $USER->id, $notificationid)];
    }

    /**
     * The return description.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'done' => new external_value(PARAM_BOOL, 'Whether it was the user\'s and is unread now'),
        ]);
    }
}
