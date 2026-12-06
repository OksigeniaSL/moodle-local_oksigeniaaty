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
 * The bell of the app counts what the bell of the web counts and what went to the phone, nothing else.
 *
 * Moodle keeps every notification, also those a person gets only by e-mail (or only by WhatsApp or Telegram, through
 * Oksigenia Marandu). The web's bell lists only those that went to it, but the app lists them all and counts them all as
 * unread. A school's administrator had 68 unread in the app and 39 on the web: 27 of the others were the mails of
 * Moodle's «new sign-in to your account», which are read in the mail (6 December 2026). So a notification that reached
 * neither the web's bell nor the app's notices is marked as read when it is sent, as Moodle itself does when a person
 * turned off every way: it stays in the list of the app, but it does not light the bell.
 *
 * @package    local_oksigeniaaty
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class bell {
    /**
     * A notification has been sent: if it reached no screen, it is marked as read.
     *
     * @param int $notificationid The notification.
     * @return bool Whether it was marked.
     */
    public static function sent(int $notificationid): bool {
        global $DB;

        $notification = $DB->get_record(
            'notifications',
            ['id' => $notificationid],
            'id, useridfrom, useridto, component, eventtype, timeread'
        );
        if (!$notification || $notification->timeread !== null) {
            return false;
        }
        if ($DB->record_exists('message_popup_notifications', ['notificationid' => $notificationid])) {
            return false;
        }
        if (self::to_app((int) $notification->useridto, (string) $notification->component, (string) $notification->eventtype)) {
            return false;
        }
        \core_message\api::mark_notification_as_read($notification);

        return true;
    }

    /**
     * Mark as read what is already there unread and reached no screen, as sent() would have: for the first install.
     *
     * Whether it reached the web's bell is known for each one; whether it went to the app is told by the preferences of
     * today, once for each person and kind.
     *
     * @return int How many were marked.
     */
    public static function tidy(): int {
        global $DB;

        $groups = $DB->get_records_sql(
            "SELECT " . $DB->sql_concat_join("'|'", ['n.useridto', 'n.component', 'n.eventtype']) . " AS k,
                    n.useridto, n.component, n.eventtype, COUNT(1) AS c
               FROM {notifications} n
          LEFT JOIN {message_popup_notifications} p ON p.notificationid = n.id
              WHERE n.timeread IS NULL AND p.id IS NULL
           GROUP BY n.useridto, n.component, n.eventtype"
        );
        $marked = 0;
        $now = time();
        foreach ($groups as $group) {
            if (self::to_app((int) $group->useridto, (string) $group->component, (string) $group->eventtype)) {
                continue;
            }
            $ids = $DB->get_fieldset_sql(
                "SELECT n.id
                   FROM {notifications} n
              LEFT JOIN {message_popup_notifications} p ON p.notificationid = n.id
                  WHERE n.useridto = :userid AND n.component = :component AND n.eventtype = :eventtype
                        AND n.timeread IS NULL AND p.id IS NULL",
                ['userid' => $group->useridto, 'component' => $group->component, 'eventtype' => $group->eventtype]
            );
            foreach (array_chunk($ids, 500) as $chunk) {
                [$in, $params] = $DB->get_in_or_equal($chunk, SQL_PARAMS_NAMED);
                $DB->set_field_select('notifications', 'timeread', $now, "id $in", $params);
                $marked += count($chunk);
            }
        }

        return $marked;
    }

    /**
     * Whether notifications of a kind go to a person's app: the app's way of Moodle is on in the site and on for them in
     * that kind, by their own choice or, when they made none or the site locks it, by the site's.
     *
     * @param int $userid The person.
     * @param string $component Who sends them: 'moodle' for Moodle's own.
     * @param string $eventtype The kind.
     * @return bool
     */
    public static function to_app(int $userid, string $component, string $eventtype): bool {
        $processors = get_message_processors(true);
        if (empty($processors['airnotifier'])) {
            return false;
        }
        $base = $component . '_' . $eventtype;
        $defaults = get_message_output_default_preferences();
        $enabled = 'message_provider_' . $base . '_enabled';
        $site = explode(',', (string) ($defaults->{$enabled} ?? ''));
        if (!empty($defaults->{'airnotifier_provider_' . $base . '_locked'})) {
            return in_array('airnotifier', $site, true);
        }
        $own = get_user_preferences($enabled, null, $userid);
        $chosen = $own ? explode(',', (string) $own) : $site;

        return in_array('airnotifier', $chosen, true);
    }
}
