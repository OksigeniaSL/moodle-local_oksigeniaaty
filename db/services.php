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
 * Web service functions for local_oksigeniaaty.
 *
 * @package    local_oksigeniaaty
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_oksigeniaaty_set_pin' => [
        'classname' => 'local_oksigeniaaty\external\set_pin',
        'methodname' => 'execute',
        'description' => 'Set or change the current user\'s Aty sign-in PIN.',
        'type' => 'write',
        // Only from the app, with its token: never from a web page's JavaScript, which would hand it the app's token.
        'ajax' => false,
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'local_oksigeniaaty_get_user_style' => [
        'classname' => 'local_oksigeniaaty\external\get_user_style',
        'methodname' => 'execute',
        'description' => 'The current user\'s own brand CSS (a library in a shared site), for the Aty app.',
        'type' => 'read',
        'ajax' => true,
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'local_oksigeniaaty_post_to_class' => [
        'classname' => 'local_oksigeniaaty\external\post_to_class',
        'methodname' => 'execute',
        'description' => 'Publish a few plain words in the announcements of a course, for whoever may post there.',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/forum:addnews',
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'local_oksigeniaaty_family_claim' => [
        'classname' => 'local_oksigeniaaty\external\family_claim',
        'methodname' => 'execute',
        'description' => 'Another child\'s code, typed in the app by an adult of a family who is already in.',
        'type' => 'write',
        'ajax' => true,
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'local_oksigeniaaty_renew' => [
        'classname' => 'local_oksigeniaaty\external\renew',
        'methodname' => 'execute',
        'description' => 'Renew the current Aty app token (extend its expiry) without a password.',
        'type' => 'write',
        // Only from the app, with its token: never from a web page's JavaScript, which would hand it the app's token.
        'ajax' => false,
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'local_oksigeniaaty_get_notices' => [
        'classname' => \local_oksigeniaaty\external\get_notices::class,
        'description' => 'The current user\'s notices that ask something, by kind, how many, and every kind with its service.',
        'type' => 'read',
        'ajax' => true,
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'local_oksigeniaaty_mark_notice_unread' => [
        'classname' => \local_oksigeniaaty\external\mark_notice_unread::class,
        'description' => 'A notice of the current user back to unread.',
        'type' => 'write',
        'ajax' => true,
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ],
    'local_oksigeniaaty_proposal_send' => [
        'classname' => \local_oksigeniaaty\external\proposal_send::class,
        'description' => 'A proposal of improvement of a tool, with the picture of its screen.',
        'type' => 'write',
        'capabilities' => 'local/oksigeniaaty:propose',
        'ajax' => true,
        'loginrequired' => true,
    ],
    'local_oksigeniaaty_notes' => [
        'classname' => \local_oksigeniaaty\external\notes::class,
        'description' => '«No entiendo algo»: the notes on the pieces of a page, the help of a piece, and pinning notes.',
        'type' => 'write',
        'capabilities' => 'local/oksigeniaaty:propose',
        'ajax' => true,
        'loginrequired' => true,
    ],
];
