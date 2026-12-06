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
 * Upgrade steps for local_oksigeniaaty.
 *
 * @package    local_oksigeniaaty
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Run the local_oksigeniaaty upgrade steps.
 *
 * @param int $oldversion The version we are upgrading from.
 * @return bool
 */
function xmldb_local_oksigeniaaty_upgrade($oldversion): bool {
    global $CFG, $DB;

    require_once($CFG->dirroot . '/local/oksigeniaaty/lib.php');

    if ($oldversion < 2026102500) {
        // The stylesheet now also carries the client's app CSS, so take over mobilecssurl (including from Boost Union)
        // and move the cache key to a content hash.
        local_oksigeniaaty_refresh_appcss();
        upgrade_plugin_savepoint(true, 2026102500, 'local', 'oksigeniaaty');
    }

    if ($oldversion < 2026102505) {
        // The sign-in PIN gets its own table (so the hash is never reachable through the user-preferences web service).
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_oksigeniaaty_pin');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('pinhash', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('fails', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('lockuntil', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN_UNIQUE, ['userid'], 'user', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026102505, 'local', 'oksigeniaaty');
    }

    if ($oldversion < 2026102517) {
        // The home layout and its CSS changed; the version is now in the cache key, so refresh mobilecssurl (after the
        // savepoint, so it picks up the new version) and the app refetches the stylesheet.
        upgrade_plugin_savepoint(true, 2026102517, 'local', 'oksigeniaaty');
        local_oksigeniaaty_refresh_appcss();
    }

    if ($oldversion < 2026102601) {
        // The home gained an upcoming-events agenda with its own CSS; refresh mobilecssurl after the savepoint so the
        // app refetches the stylesheet with the new version in its cache key.
        upgrade_plugin_savepoint(true, 2026102601, 'local', 'oksigeniaaty');
        local_oksigeniaaty_refresh_appcss();
    }

    if ($oldversion < 2026110301) {
        // An account of a family with no e-mail had emailstop on, which also stops the notices to the phone. Its .invalid
        // address is what keeps mail from going out.
        $DB->set_field_select(
            'user',
            'emailstop',
            0,
            "auth = 'webservice' AND emailstop = 1 AND " . $DB->sql_like('username', ':prefix'),
            ['prefix' => 'atyfamily-%']
        );
        upgrade_plugin_savepoint(true, 2026110301, 'local', 'oksigeniaaty');
    }

    if ($oldversion < 2026111101) {
        // H5P content with its action bar hidden plays in the app: done at 2026111401, which keeps what it changes.
        upgrade_plugin_savepoint(true, 2026111101, 'local', 'oksigeniaaty');
    }

    if ($oldversion < 2026111401) {
        // What the H5P setting changes is kept, so that turning it off can undo it. What it changed before is not known.
        $dbman = $DB->get_manager();
        $table = new xmldb_table('local_oksigeniaaty_h5pdl');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('tablename', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null);
        $table->add_field('itemid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_index('tableitem', XMLDB_INDEX_UNIQUE, ['tablename', 'itemid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        // H5P content with its action bar hidden plays in the app: download on, which the web does not show without the
        // bar. The setting is on unless a site turns it off. What it changed before this version was not kept.
        if (\local_oksigeniaaty\local\h5pinapp::enabled()) {
            \local_oksigeniaaty\local\h5pinapp::adopt();
            \local_oksigeniaaty\local\h5pinapp::apply();
        }
        upgrade_plugin_savepoint(true, 2026111401, 'local', 'oksigeniaaty');
    }

    if ($oldversion < 2026111403) {
        // Aty is in the App Store since 14 November 2026: its address comes with the plugin, like Google Play's. A site
        // with it empty had no app to offer on iPhones; one that set its own keeps it.
        if (trim((string) get_config('local_oksigeniaaty', 'iosstoreurl')) === '') {
            set_config('iosstoreurl', 'https://apps.apple.com/app/oksigenia-aty/id6833200207', 'local_oksigeniaaty');
        }
        upgrade_plugin_savepoint(true, 2026111403, 'local', 'oksigeniaaty');
    }

    if ($oldversion < 2026112901) {
        // «Suggestions» and «I don't understand something», from Oksigenia's common kit: their tables.
        $dbman = $DB->get_manager();
        if (!$dbman->table_exists('local_oksigeniaaty_proposal')) {
            $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', 'local_oksigeniaaty_proposal');
        }
        $table = new xmldb_table('local_oksigeniaaty_proposal');
        // Since Marandu 0.76.0, what each mark rounds; since 0.77.0, the piece of a doubt and its answer.
        $fields = [
            new xmldb_field('anchors', XMLDB_TYPE_TEXT, null, null, null, null, null, 'marks'),
            new xmldb_field('piece', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'anchors'),
            new xmldb_field('noteid', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'piece'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        foreach (['local_oksigeniaaty_note', 'local_oksigeniaaty_help'] as $name) {
            if (!$dbman->table_exists($name)) {
                $dbman->install_one_table_from_xmldb_file(__DIR__ . '/install.xml', $name);
            }
        }
        // Since Marandu 0.80.0, the scope of each: a centre of a site that several share (README, «Ámbitos»).
        $scopes = [
            'local_oksigeniaaty_proposal' => 'noteid',
            'local_oksigeniaaty_note' => 'timemissed',
            'local_oksigeniaaty_help' => 'timemodified',
        ];
        foreach ($scopes as $name => $after) {
            $field = new xmldb_field('scope', XMLDB_TYPE_CHAR, '100', null, null, null, null, $after);
            if (!$dbman->field_exists(new xmldb_table($name), $field)) {
                $dbman->add_field(new xmldb_table($name), $field);
            }
        }
        upgrade_plugin_savepoint(true, 2026112901, 'local', 'oksigeniaaty');
    }

    // Since 0.6.12, the app's bell counts only what reached the web's bell or the app: what was already there unread and
    // went only by e-mail is marked as read once (local\bell).
    if ($oldversion < 2026120600) {
        \local_oksigeniaaty\local\bell::tidy();
        upgrade_plugin_savepoint(true, 2026120600, 'local', 'oksigeniaaty');
    }

    // Any release may change the generated CSS: always point mobilecssurl at the new version, so the app and the CDN
    // refetch the stylesheet. (Campus found 0.5.21 left the 0.5.20 URL in place.)
    local_oksigeniaaty_refresh_appcss();

    return true;
}
