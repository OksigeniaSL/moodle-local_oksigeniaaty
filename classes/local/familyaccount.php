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
 * The account an adult of a family uses in the app, for those who have none in Moodle.
 *
 * It uses the webservice authentication, which never signs in on the web, and is born when the adult opens the app, not when
 * they claim a code. It goes with them: when they leave the family, it is deleted. Only an account made here can be entered
 * with a link: a real account of the site never is, since holding a child's code says nothing about that person.
 *
 * @package    local_oksigeniaaty
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class familyaccount {
    /** @var string How the username of these accounts starts. */
    private const PREFIX = 'atyfamily-';

    /** @var int How long the link that the claim page shows works, in days. */
    private const LINK_DAYS = 30;

    /**
     * Whether an account is one made here.
     *
     * @param \stdClass $user The account, with auth and username.
     * @return bool
     */
    public static function is_own(\stdClass $user): bool {
        return $user->auth === 'webservice' && str_starts_with((string) $user->username, self::PREFIX);
    }

    /**
     * Whether this site offers the app to families: the centre has said so, which also turned on the web service
     * authentication these accounts use. Without it, Moodle refuses them, and nothing outside an administrator's hand turns it on.
     *
     * @return bool
     */
    public static function available(): bool {
        global $CFG;

        return class_exists(\local_oksigeniafamily\api::class) && \local_oksigeniafamily\api::is_available()
            && get_config('local_oksigeniaaty', 'familyapp') && is_enabled_auth('webservice')
            && !empty($CFG->enablewebservices) && !empty($CFG->enablemobilewebservice)
            && get_config('tool_mobile', 'forcedurlscheme') === 'oksigeniaaty'
            && (int) get_config('tool_mobile', 'typeoflogin') <= 1;
    }

    /**
     * The address that takes an adult into the app. It says who in a way only this site can read, and it makes nothing yet.
     *
     * @param int $adultid The adult of the family.
     * @return string
     */
    public static function link(int $adultid): string {
        $plain = $adultid . ':' . (time() + self::LINK_DAYS * DAYSECS);
        $sealed = rtrim(strtr(base64_encode(\core\encryption::encrypt($plain)), '+/', '-_'), '=');

        return (new \moodle_url('/local/oksigeniaaty/family.php', ['k' => $sealed]))->out(false);
    }

    /**
     * Who a link is for.
     *
     * @param string $sealed What link() put in the address.
     * @return int|null The adult, or null if it is not valid or has expired.
     */
    public static function read(string $sealed): ?int {
        try {
            $plain = \core\encryption::decrypt(base64_decode(strtr($sealed, '-_', '+/')));
        } catch (\Throwable $e) {
            return null;
        }
        if (!preg_match('/^(\d+):(\d+)$/', $plain, $parts) || (int) $parts[2] < time()) {
            return null;
        }

        return (int) $parts[1];
    }

    /**
     * Whether an account made here is already in the app: it has a valid token of the mobile service.
     *
     * @param int $userid The account.
     * @return bool
     */
    public static function in_app(int $userid): bool {
        global $DB;

        $servicename = defined('MOODLE_OFFICIAL_MOBILE_SERVICE') ? MOODLE_OFFICIAL_MOBILE_SERVICE : 'moodle_mobile_app';
        $serviceid = $DB->get_field('external_services', 'id', ['shortname' => $servicename]);
        if (!$serviceid) {
            return false;
        }

        return $DB->record_exists_select(
            'external_tokens',
            'userid = :userid AND externalserviceid = :serviceid AND (validuntil = 0 OR validuntil > :now)',
            ['userid' => $userid, 'serviceid' => $serviceid, 'now' => time()]
        );
    }

    /**
     * The account of an adult, made now if they have none. Null when they should not get one this way: they are no longer in a
     * family, or they have a real account of the site, which they sign in to as always.
     *
     * @param int $adultid The adult.
     * @return int|null The account's user id.
     */
    public static function ensure(int $adultid): ?int {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/user/lib.php');

        $adult = $DB->get_record('local_oksigeniafamily_adult', ['id' => $adultid, 'status' => 'active']);
        if (!$adult || !\local_oksigeniafamily\api::children_of_adult($adultid)) {
            return null;
        }
        if ($adult->userid) {
            $user = \core_user::get_user((int) $adult->userid);
            return $user && !$user->deleted && self::is_own($user) ? (int) $user->id : null;
        }

        $suffix = strtolower(random_string(20));
        $email = (string) $adult->email;
        // An address that is already another account's (a teacher who joined their child's family with the school's
        // address) stays with that account: two accounts with one address break «Forgotten your password?» for both.
        $taken = 'LOWER(email) = LOWER(:email) AND deleted = 0';
        if ($email !== '' && $DB->record_exists_select('user', $taken, ['email' => $email])) {
            $email = '';
        }
        $record = (object) [
            'auth' => 'webservice',
            'username' => self::PREFIX . $suffix,
            'password' => AUTH_PASSWORD_NOT_CACHED,
            'confirmed' => 1,
            'mnethostid' => $CFG->mnet_localhost_id,
            // The name they go by, or the first name of the school's data (Oksigenia Family 0.3.48 and later).
            'firstname' => self::call_name($adult),
            // Moodle sends an account with no surname or no address to fill in its profile, which this one cannot do.
            'lastname' => (string) $adult->lastname !== ''
                ? (string) $adult->lastname
                : get_string('family:nosurname', 'local_oksigeniaaty'),
            // Moodle sends no mail to a .invalid domain. Not with emailstop, which would stop the notices to the phone as well.
            'email' => validate_email($email) ? $email : self::PREFIX . $suffix . '@invalid.invalid',
        ];
        // Moodle 5.3 moved it; 4.5 only has the function.
        $userid = method_exists(\core_user::class, 'create_user')
            ? \core_user::create_user($record, false, false)
            : user_create_user($record, false, false);
        \local_oksigeniafamily\api::set_adult_user($adultid, (int) $userid);

        return (int) $userid;
    }

    /**
     * What the account made here calls an adult: the name they go by, as Oksigenia Family says it, or the first name.
     *
     * @param \stdClass $adult The adult record.
     * @return string
     */
    private static function call_name(\stdClass $adult): string {
        $family = '\local_oksigeniafamily\api';
        $name = method_exists($family, 'call_name') ? $family::call_name($adult) : trim((string) $adult->firstname);

        return \core_text::substr($name, 0, 100);
    }

    /**
     * The account made here for an adult takes the name they go by, when it changed. A real account of the site is
     * never touched: its person names it. Nor is one that two adults with different names share (two parents with one
     * e-mail, four in the aula on 5 December 2026): renaming it for one would rename it for the other.
     *
     * @param int $adultid The adult.
     * @return bool Whether it changed.
     */
    public static function rename(int $adultid): bool {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/user/lib.php');

        $adult = $DB->get_record('local_oksigeniafamily_adult', ['id' => $adultid]);
        $user = $adult && $adult->userid ? \core_user::get_user((int) $adult->userid) : null;
        if (!$user || !empty($user->deleted) || !self::is_own($user)) {
            return false;
        }
        $name = self::call_name($adult);
        if ($name === '' || $name === (string) $user->firstname) {
            return false;
        }
        // The same person in two households has the same name in both (name.php gives it to all their records).
        $sharing = $DB->get_records('local_oksigeniafamily_adult', ['userid' => (int) $user->id, 'status' => 'active']);
        foreach ($sharing as $other) {
            if ((int) $other->id !== $adultid && self::call_name($other) !== $name) {
                return false;
            }
        }
        // Moodle 5.3 moved it, and warns on the old function; 4.5 only has the function.
        $changes = (object) ['id' => (int) $user->id, 'firstname' => $name];
        if (method_exists(\core_user::class, 'update_user')) {
            \core_user::update_user($changes, false, true);
        } else {
            user_update_user($changes, false, true);
        }

        return true;
    }

    /**
     * An adult is in the app with the account made here: they have come in, so the other plugins may write to them. Those
     * the school's data brings are quiet in Oksigenia Family until they join or the school welcomes them, and quiet ones
     * get no notice, although they see their children. Only being in counts: not the link sent, which somebody may never
     * use, nor the link opened, which a mail scanner opens too.
     *
     * @param \stdClass $user The account, with auth and username.
     * @return void
     */
    public static function came_in(\stdClass $user): void {
        global $DB;

        $family = '\local_oksigeniafamily\api';
        if (!self::is_own($user) || !class_exists($family) || !method_exists($family, 'wake_adult')) {
            return;
        }
        $quiet = ['userid' => (int) $user->id, 'status' => 'active', 'quiet' => 1];
        foreach ($DB->get_records('local_oksigeniafamily_adult', $quiet, 'id', 'id') as $adult) {
            $family::wake_adult((int) $adult->id);
        }
    }

    /**
     * An adult has left their family: their account goes too, if it is one made here and no other adult of the family
     * records still has it (the same person in a second household, or the record another one of theirs went into).
     *
     * @param int $userid The account.
     * @return void
     */
    public static function remove(int $userid): void {
        global $DB;

        $user = \core_user::get_user($userid);
        if (!$user || $user->deleted || !self::is_own($user)) {
            return;
        }
        $table = 'local_oksigeniafamily_adult';
        if ($DB->get_manager()->table_exists($table) && $DB->record_exists($table, ['userid' => $userid, 'status' => 'active'])) {
            return;
        }
        delete_user($user);
    }

    /**
     * The ways in of the home that an account made here may take: what leads outside the site (the school's website) and
     * the pages of the plugins in the app. Not the site's web pages, whether a shortcut of the site or a plugin's tile.
     *
     * @param array[] $links Shortcuts and tiles: url, or ispage for a page in the app.
     * @return array[] Those it may take, in their order.
     */
    public static function outside_site(array $links): array {
        global $CFG;

        $site = $CFG->wwwroot . '/';

        return array_values(array_filter($links, function (array $link) use ($CFG, $site): bool {
            if (!empty($link['ispage'])) {
                return true;
            }
            $url = (string) ($link['url'] ?? '');
            return $url !== '' && strpos($url, $site) !== 0 && $url !== $CFG->wwwroot;
        }));
    }
}
