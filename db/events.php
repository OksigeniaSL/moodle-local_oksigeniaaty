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
 * Event observers for local_oksigeniaaty.
 *
 * @package    local_oksigeniaaty
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    // Boost Union rewrites $CFG->mobilecssurl to its own stylesheet when its settings are saved; reclaim it so the app
    // keeps loading the plugin's stylesheet, which serves that CSS too.
    [
        'eventname' => '\core\event\config_log_created',
        'callback' => '\local_oksigeniaaty\observer::config_log_created',
    ],
    // A deleted account takes its PIN with it.
    [
        'eventname' => '\core\event\user_deleted',
        'callback' => '\local_oksigeniaaty\observer::user_deleted',
    ],
    // An adult who leaves a family takes with them the account the app made for them. Only heard if the family plugin is there.
    [
        'eventname' => '\local_oksigeniafamily\event\adult_removed',
        'callback' => '\local_oksigeniaaty\observer::family_adult_removed',
    ],
    // The account the app made for an adult carries the name they go by, which greets them everywhere.
    [
        'eventname' => '\local_oksigeniafamily\event\adult_updated',
        'callback' => '\local_oksigeniaaty\observer::family_adult_updated',
    ],
    // Two records of one adult became one, with the account of the app: it takes the name of the one that stays. Family
    // merges only when every plugin that hears of an adult who leaves hears of this too.
    [
        'eventname' => '\local_oksigeniafamily\event\adult_merged',
        'callback' => '\local_oksigeniaaty\observer::family_adult_updated',
    ],
    // A notification that reached neither the web's bell nor the app does not light the app's bell (local\bell).
    [
        'eventname' => '\core\event\notification_sent',
        'callback' => '\local_oksigeniaaty\observer::notification_sent',
    ],
];
