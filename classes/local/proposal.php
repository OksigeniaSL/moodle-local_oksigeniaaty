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

namespace local_oksigeniaaty\local;

/**
 * «Suggestions» (Oksigenia's common kit) on the screens where the centre's staff work with the app's tools: the
 * person marks on a picture of what they see what they would change, and the people the site chose hear of it.
 *
 * @package    local_oksigeniaaty
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class proposal {
    /**
     * The button «Suggestions» for a screen, with what it needs loaded on the page: called before the page's header.
     * It is the common kit's own copy (proposals), so it works with or without Oksigenia Marandu on the site. Empty for an
     * account that may not propose.
     *
     * @param string $screen The screen, as this plugin names it (its title).
     * @return string Its HTML, in its own line.
     */
    public static function button(string $screen): string {
        $button = proposals::button('local_oksigeniaaty', $screen);

        return $button === '' ? '' : \html_writer::div($button, 'local-oksigeniaaty-propose');
    }
}
