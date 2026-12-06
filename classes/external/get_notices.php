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
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use local_oksigeniaaty\local\notices;

/**
 * Web service: the notices of the current user in two, for the Aty app. What asks something, by kind, with where it is
 * done; how many those are, which is the bell; and every kind the person has, with its service and whether it asks.
 *
 * @package    local_oksigeniaaty
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_notices extends external_api {
    /**
     * Only whether the bell is all that is wanted: it is always the current user.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'countonly' => new external_value(PARAM_BOOL, 'Only how many ask something, for the bell', VALUE_DEFAULT, false),
        ]);
    }

    /**
     * The notices that ask something, how many, and the kinds.
     *
     * @param bool $countonly Only how many.
     * @return array
     */
    public static function execute(bool $countonly = false): array {
        global $USER;

        ['countonly' => $countonly] = self::validate_parameters(self::execute_parameters(), ['countonly' => $countonly]);
        $context = \context_system::instance();
        self::validate_context($context);

        $userid = (int) $USER->id;
        if ($countonly) {
            return ['count' => notices::count($userid), 'groups' => [], 'kinds' => []];
        }
        $groups = notices::groups($userid);
        foreach ($groups as &$group) {
            $group['headline'] = \core_external\util::format_string($group['headline'], $context);
            foreach ($group['places'] as &$place) {
                $place['label'] = \core_external\util::format_string($place['label'], $context);
            }
            unset($place);
        }
        unset($group);

        return [
            'count' => notices::count($userid),
            'groups' => $groups,
            'kinds' => notices::kinds($userid),
        ];
    }

    /**
     * The return description.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        $notice = new external_single_structure([
            'id' => new external_value(PARAM_INT, 'The notification'),
            'subject' => new external_value(PARAM_RAW, 'Its subject'),
            'timecreated' => new external_value(PARAM_INT, 'When it was sent'),
        ]);
        $place = new external_single_structure([
            'url' => new external_value(PARAM_RAW, 'Where it is done, or empty'),
            'label' => new external_value(PARAM_TEXT, 'The words of the link, or empty'),
            'subject' => new external_value(PARAM_RAW, 'The subject of the newest notice of this place'),
            'timecreated' => new external_value(PARAM_INT, 'When the newest was sent'),
            'ids' => new external_multiple_structure(new external_value(PARAM_INT, 'A notification')),
        ]);

        return new external_single_structure([
            'count' => new external_value(PARAM_INT, 'How many unread notices ask something: the bell'),
            'groups' => new external_multiple_structure(new external_single_structure([
                'component' => new external_value(PARAM_COMPONENT, 'The component that sent them'),
                'eventtype' => new external_value(PARAM_ALPHANUMEXT, 'Their kind'),
                'service' => new external_value(PARAM_TEXT, 'The short name of their service'),
                'logo' => new external_value(PARAM_RAW, 'The plugin\'s logo, or empty'),
                'headline' => new external_value(PARAM_TEXT, 'What they are, in one line'),
                'count' => new external_value(PARAM_INT, 'How many'),
                'timecreated' => new external_value(PARAM_INT, 'When the newest was sent'),
                'ids' => new external_multiple_structure(new external_value(PARAM_INT, 'A notification')),
                'places' => new external_multiple_structure($place, 'Where they are done, the newest first'),
                'notices' => new external_multiple_structure($notice, 'Each of them, the newest first'),
            ]), 'What asks something, a group for each kind, the newest first'),
            'kinds' => new external_multiple_structure(new external_single_structure([
                'component' => new external_value(PARAM_COMPONENT, 'The component'),
                'eventtype' => new external_value(PARAM_ALPHANUMEXT, 'The kind'),
                'asks' => new external_value(PARAM_BOOL, 'Whether it asks something'),
                'service' => new external_value(PARAM_TEXT, 'The short name of its service'),
                'logo' => new external_value(PARAM_RAW, 'The plugin\'s logo, or empty'),
            ]), 'Every kind of notice the person has'),
        ]);
    }
}
