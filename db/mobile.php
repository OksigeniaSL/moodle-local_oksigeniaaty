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
 * Mobile app support: the per-site home tab of Oksigenia Aty.
 *
 * The handler adds a home tab to the main menu (CoreMainMenuHomeDelegate). It renders a server template, so the home of
 * each site changes from its settings without a new app build, and it works in the official Moodle app too.
 *
 * @package    local_oksigeniaaty
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/oksigeniaaty/lib.php');

$addons = [
    'local_oksigeniaaty' => [
        'handlers' => [
            'home' => [
                'delegate' => 'CoreMainMenuHomeDelegate',
                'method' => 'mobile_home',
                // Above the app's own home tabs (Dashboard 1200, Site home up to 1300) so the app opens on the Aty home,
                // not the stock Moodle dashboard. The Moodle tabs are also hidden per site via disabled features
                // (CoreCoursesDashboard, CoreSiteHomeDashboard); this keeps ours first even where they are not.
                'priority' => 1400,
                'displaydata' => [
                    'title' => 'home:tab',
                    'icon' => 'home',
                ],
                // The official app does not apply the site's mobile CSS, but it does load a plugin's: the home's layout
                // and colours, scoped to it, so it reads well in both apps. Not the look of the rest of the app.
                'styles' => [
                    'url' => $CFG->wwwroot . '/local/oksigeniaaty/styles_home.php',
                    'version' => crc32(local_oksigeniaaty_appcss_version()),
                ],
            ],
            // "Your agenda on your phone": subscribe a calendar app to the user's Moodle calendar. In the user menu only.
            // "Where to get your notices": only where the site has a messaging channel to offer.
            'channels' => [
                'delegate' => 'CoreUserDelegate',
                'init' => 'channels_init',
                'method' => 'mobile_channels',
                'displayinusermenu' => 'only',
                'restricttocurrentuser' => true,
                'displaydata' => [
                    'title' => 'channels:title',
                    'icon' => 'fas-bell',
                ],
            ],
            // Never in a menu: its init only teaches the app to open the pages of Oksigenia plugins inside it, with the
            // session started, from a notice or a text (app/mobile-links.js).
            'links' => [
                'delegate' => 'CoreMainMenuDelegate',
                'init' => 'links_init',
                'method' => 'links_init',
                'displaydata' => [
                    'title' => 'pluginname',
                    'icon' => 'fas-link',
                ],
                'priority' => 0,
            ],
            'calendar' => [
                'delegate' => 'CoreUserDelegate',
                'method' => 'mobile_calendar',
                'displayinusermenu' => 'only',
                'restricttocurrentuser' => true,
                'displaydata' => [
                    'title' => 'calendarapp:title',
                    'icon' => 'fas-calendar-plus',
                ],
            ],
        ],
        'lang' => [
            ['home:tab', 'local_oksigeniaaty'],
            ['calendarapp:title', 'local_oksigeniaaty'],
            ['channels:title', 'local_oksigeniaaty'],
            ['pluginname', 'local_oksigeniaaty'],
        ],
    ],
];
