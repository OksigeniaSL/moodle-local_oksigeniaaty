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
 * Privacy provider.
 *
 * @package    local_oksigeniaaty
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_oksigeniaaty\privacy;

use context;
use context_user;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_oksigeniaaty\local\loginkey;
use local_oksigeniaaty\local\mfagate;
use local_oksigeniaaty\local\notes;
use local_oksigeniaaty\local\pin;
use local_oksigeniaaty\local\proposals;

/**
 * The plugin keeps the one-time sign-in keys it issues, the app PIN and, from «Suggestions», what a person proposed and
 * the notes and helps they pinned or answered. All of it goes with the user's own context.
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /** @var string[] The user key scripts of this plugin: the sign-in links, and the short launch keys of the app's sign-in. */
    private const KEYSCRIPTS = [loginkey::SCRIPT, loginkey::ISSUED_SCRIPT, loginkey::RESET_SCRIPT, mfagate::SCRIPT];

    /**
     * Describe the personal data the plugin stores.
     *
     * @param collection $collection The collection to add to.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_oksigeniaaty_pin', [
            'userid' => 'privacy:metadata:pin:userid',
            'pinhash' => 'privacy:metadata:pin:pinhash',
            'fails' => 'privacy:metadata:pin:fails',
            'lockuntil' => 'privacy:metadata:pin:lockuntil',
            'timemodified' => 'privacy:metadata:pin:timemodified',
        ], 'privacy:metadata:pin');

        $collection->add_database_table('user_private_key', [
            'userid' => 'privacy:metadata:loginkey:userid',
            'validuntil' => 'privacy:metadata:loginkey:validuntil',
            'timecreated' => 'privacy:metadata:loginkey:timecreated',
        ], 'privacy:metadata:loginkey');

        $collection->add_database_table(proposals::TABLE, [
            'userid' => 'privacy:metadata:proposal:userid',
            'body' => 'privacy:metadata:proposal:body',
            'pageurl' => 'privacy:metadata:proposal:pageurl',
            'doneby' => 'privacy:metadata:proposal:doneby',
            'browser' => 'privacy:metadata:proposal:browser',
            'anchors' => 'privacy:metadata:proposal:anchors',
            'timecreated' => 'privacy:metadata:proposal:timecreated',
        ], 'privacy:metadata:proposal');
        $collection->add_database_table(notes::TABLE, [
            'userid' => 'privacy:metadata:note:userid',
            'body' => 'privacy:metadata:note:body',
            'questions' => 'privacy:metadata:note:questions',
        ], 'privacy:metadata:note');
        $collection->add_database_table(notes::HELP, [
            'userid' => 'privacy:metadata:help:userid',
            'body' => 'privacy:metadata:help:body',
        ], 'privacy:metadata:help');
        $collection->add_external_location_link('proposalreceiver', [
            'body' => 'privacy:metadata:proposalreceiver:body',
            'pageurl' => 'privacy:metadata:proposalreceiver:pageurl',
            'browser' => 'privacy:metadata:proposalreceiver:browser',
            'image' => 'privacy:metadata:proposalreceiver:image',
        ], 'privacy:metadata:proposalreceiver');

        return $collection;
    }

    /**
     * The contexts (the user's own) that hold data for a user.
     *
     * @param int $userid The user id.
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        global $DB;

        $contextlist = new contextlist();
        $haspin = $DB->record_exists('local_oksigeniaaty_pin', ['userid' => $userid]);
        [$insql, $params] = $DB->get_in_or_equal(self::KEYSCRIPTS);
        $params[] = $userid;
        $haskey = $DB->record_exists_select('user_private_key', "script $insql AND userid = ?", $params);
        if ($haspin || $haskey || self::has_suggestions($userid)) {
            $contextlist->add_user_context($userid);
        }

        return $contextlist;
    }

    /**
     * The users who have data in a context.
     *
     * @param userlist $userlist The userlist, already scoped to one context.
     * @return void
     */
    public static function get_users_in_context(userlist $userlist): void {
        global $DB;

        $context = $userlist->get_context();
        if (!$context instanceof context_user) {
            return;
        }

        $userid = $context->instanceid;
        $haspin = $DB->record_exists('local_oksigeniaaty_pin', ['userid' => $userid]);
        [$insql, $params] = $DB->get_in_or_equal(self::KEYSCRIPTS);
        $params[] = $userid;
        $haskey = $DB->record_exists_select('user_private_key', "script $insql AND userid = ?", $params);
        if ($haspin || $haskey || self::has_suggestions($userid)) {
            $userlist->add_user($userid);
        }
    }

    /**
     * Export a user's data (never the PIN hash nor the key value, which are secrets).
     *
     * @param approved_contextlist $contextlist The approved contexts to export.
     * @return void
     */
    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;

        $user = $contextlist->get_user();
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof context_user || $context->instanceid != $user->id) {
                continue;
            }

            $pinrecord = $DB->get_record('local_oksigeniaaty_pin', ['userid' => $user->id]);
            if ($pinrecord) {
                writer::with_context($context)->export_data(
                    [get_string('privacy:metadata:pin', 'local_oksigeniaaty')],
                    (object) [
                        'pinset' => transform::yesno(true),
                        'lockuntil' => $pinrecord->lockuntil ? transform::datetime($pinrecord->lockuntil) : '-',
                        'timemodified' => transform::datetime($pinrecord->timemodified),
                    ]
                );
            }

            [$insql, $params] = $DB->get_in_or_equal(self::KEYSCRIPTS);
            $params[] = $user->id;
            $keys = $DB->get_records_select('user_private_key', "script $insql AND userid = ?", $params);
            if ($keys) {
                $rows = [];
                foreach ($keys as $key) {
                    $rows[] = (object) [
                        'validuntil' => $key->validuntil ? transform::datetime($key->validuntil) : '-',
                        'timecreated' => transform::datetime($key->timecreated),
                    ];
                }
                writer::with_context($context)->export_data(
                    [get_string('privacy:metadata:loginkey', 'local_oksigeniaaty')],
                    (object) ['keys' => $rows]
                );
            }

            $proposals = array_values(array_map(fn($one) => [
                'screen' => (string) $one->screen,
                'url' => (string) $one->pageurl,
                'text' => $one->body,
                'status' => $one->status,
                'time' => transform::datetime($one->timecreated),
            ], $DB->get_records(proposals::TABLE, ['userid' => $user->id], 'id')));
            $notes = array_values(array_map(fn($one) => [
                'piece' => (string) $one->label,
                'text' => $one->body,
                'time' => transform::datetime($one->timecreated),
            ], $DB->get_records(notes::TABLE, ['userid' => $user->id], 'id')));
            if ($proposals || $notes) {
                writer::with_context($context)->export_data(
                    [get_string('privacy:metadata:proposal', 'local_oksigeniaaty')],
                    (object) ['proposals' => $proposals, 'notes' => $notes]
                );
            }
        }
    }

    /**
     * Delete all plugin data in a context.
     *
     * @param context $context The context.
     * @return void
     */
    public static function delete_data_for_all_users_in_context(context $context): void {
        if ($context instanceof context_user) {
            self::purge($context->instanceid);
        }
    }

    /**
     * Delete a user's data in the approved contexts.
     *
     * @param approved_contextlist $contextlist The approved contexts.
     * @return void
     */
    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        $user = $contextlist->get_user();
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof context_user && $context->instanceid == $user->id) {
                self::purge($user->id);
            }
        }
    }

    /**
     * Delete data for several users in a context.
     *
     * @param approved_userlist $userlist The approved users, scoped to one context.
     * @return void
     */
    public static function delete_data_for_users(approved_userlist $userlist): void {
        $context = $userlist->get_context();
        if (!$context instanceof context_user) {
            return;
        }

        foreach ($userlist->get_userids() as $userid) {
            if ($userid == $context->instanceid) {
                self::purge($userid);
            }
        }
    }

    /**
     * Remove every trace of a user: their PIN and their sign-in keys.
     *
     * @param int $userid The user id.
     * @return void
     */
    protected static function purge(int $userid): void {
        global $DB;

        pin::delete($userid);
        [$insql, $params] = $DB->get_in_or_equal(self::KEYSCRIPTS);
        $params[] = $userid;
        $DB->delete_records_select('user_private_key', "script $insql AND userid = ?", $params);

        // Their suggestions go, with their pictures; those they closed stay, without who closed them.
        foreach ($DB->get_fieldset_select(proposals::TABLE, 'id', 'userid = ?', [$userid]) as $proposalid) {
            get_file_storage()->delete_area_files(
                \context_system::instance()->id,
                'local_oksigeniaaty',
                proposals::AREA,
                (int) $proposalid
            );
        }
        $DB->delete_records(proposals::TABLE, ['userid' => $userid]);
        $DB->set_field(proposals::TABLE, 'doneby', null, ['doneby' => $userid]);
        // The notes they pinned or answered stay for the centre, without who; their questions leave the notes.
        $DB->set_field(notes::TABLE, 'userid', null, ['userid' => $userid]);
        $DB->set_field(notes::HELP, 'userid', null, ['userid' => $userid]);
        foreach ($DB->get_records_select(notes::TABLE, 'questions IS NOT NULL') as $note) {
            $questions = (array) json_decode((string) $note->questions, true);
            $kept = array_values(array_filter($questions, fn($q) => (int) ($q['userid'] ?? 0) !== $userid));
            if (count($kept) !== count($questions)) {
                $DB->set_field(notes::TABLE, 'questions', json_encode($kept, JSON_UNESCAPED_UNICODE), ['id' => $note->id]);
            }
        }
    }

    /**
     * Whether a person has something in «Suggestions»: what they proposed or closed, or a note or help they pinned.
     *
     * @param int $userid The user id.
     * @return bool
     */
    private static function has_suggestions(int $userid): bool {
        global $DB;

        return $DB->record_exists_select(proposals::TABLE, 'userid = ? OR doneby = ?', [$userid, $userid])
            || $DB->record_exists(notes::TABLE, ['userid' => $userid])
            || $DB->record_exists(notes::HELP, ['userid' => $userid])
            || $DB->record_exists_select(notes::TABLE, $DB->sql_like('questions', '?'), ['%"userid":' . $userid . '%']);
    }
}
