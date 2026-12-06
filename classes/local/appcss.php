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
 * Generates the remote CSS the app loads (mobilecssurl) from the plugin settings.
 *
 * @package    local_oksigeniaaty
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_oksigeniaaty\local;

/**
 * The brand of a site, turned into the app's CSS variables for light and dark.
 *
 * The variable set matches what the official Moodle app reads and what the design template uses: --primary and its
 * shade, tint and contrast, the RGB forms the app expects, and the header toolbar colours. Ionic's own contrast, shade
 * and tint go with them: the app builds those once for its own blue, and a page that reads them (a pressed button, a
 * checkbox, a plugin's sheet) would otherwise get the blue's. The dark values are derived
 * from the same brand colour so a site is legible in dark mode without a second setting; the design template may refine
 * them per client.
 */
class appcss {
    /**
     * The full CSS sheet for a brand colour.
     *
     * @param string $brandhex The site brand colour, e.g. "#07316b".
     * @return string The CSS, with a :root block for light and a dark block.
     */
    public static function generate(string $brandhex): string {
        $brand = self::parse($brandhex);
        if ($brand === null) {
            // A malformed colour yields no brand variables, but the home layout still ships (it uses var() fallbacks).
            return "/* local_oksigeniaaty: no valid brand colour set. */\n" . self::homecss();
        }

        [$h, $s, $l] = self::torgbhsl($brand);

        // Light: the brand as the primary, with standard shade/tint and a readable contrast.
        $light = [
            'primary' => self::tohex($brand),
            'primary-rgb' => self::rgbcsv($brand),
            'contrast' => self::contrast($brand) === 'light' ? '#ffffff' : '#000000',
            'contrast-rgb' => self::contrast($brand) === 'light' ? '255, 255, 255' : '0, 0, 0',
            'shade' => self::tohex(self::fromhsl($h, $s, max(0.0, $l - 0.08))),
            'tint' => self::tohex(self::fromhsl($h, $s, min(1.0, $l + 0.08))),
            'toolbarbg' => self::tohex($brand),
            'toolbarcolor' => self::contrast($brand) === 'light' ? '#ffffff' : '#000000',
        ];

        // Dark: a lighter, calmer primary that reads on a dark surface, over a deep brand header.
        $darkprimary = self::fromhsl($h, min($s, 0.6), 0.72);
        $darksurface = self::fromhsl($h, min($s, 0.7), 0.14);
        $dark = [
            'primary' => self::tohex($darkprimary),
            'primary-rgb' => self::rgbcsv($darkprimary),
            'contrast' => self::tohex($darksurface),
            'contrast-rgb' => self::rgbcsv($darksurface),
            'shade' => self::tohex(self::fromhsl($h, min($s, 0.6), 0.64)),
            'tint' => self::tohex(self::fromhsl($h, min($s, 0.6), 0.78)),
            'toolbarbg' => self::tohex($darksurface),
            'toolbarcolor' => self::tohex(self::fromhsl($h, 0.3, 0.92)),
        ];

        // Light only: a page canvas with a hint of the brand behind white cards, and links in a shade of the brand that
        // reads on white (the app's own dark theme keeps its canvas, and its selector wins over :root).
        $canvas = self::fromhsl($h, min($s, 0.2), 0.955);
        $surface = ":root {\n"
            . '    --aty-canvas: ' . self::tohex($canvas) . ";\n"
            . "    --ion-background-color: var(--aty-canvas);\n"
            . '    --ion-background-color-rgb: ' . self::rgbcsv($canvas) . ";\n"
            . '    --core-link-color: ' . qrdesign::ink(self::tohex($brand)) . ";\n"
            . "}\n";

        return self::block(':root', $light)
            . self::block(":root.dark,\n:root .dark", $dark)
            . $surface
            . self::homecss()
            . self::screenscss();
    }

    /**
     * The sheet a plugin handler brings to the app: the home's layout, with the brand's colours only inside the home. The
     * official app does not apply the site's mobile CSS but loads this one, and the rest of that app keeps its own look.
     *
     * @param string $brandhex The site brand colour, e.g. "#07316b".
     * @return string The CSS.
     */
    public static function homesheet(string $brandhex): string {
        return self::homevars($brandhex, '.aty-home', ":root.dark .aty-home,\n:root .dark .aty-home") . self::homecss();
    }

    /**
     * Oksigenia Family's own sheet for the app, when the site has it. The app loads a plugin's sheet only with a handler
     * of it that is on for the person, and Family's menu entries are off for a family's adults, who reach its pages (a
     * request for consent) from this home: without this, those pages would have no style of their own.
     *
     * @return string The CSS, or '' without Family.
     */
    public static function family(): string {
        global $CFG;
        $file = $CFG->dirroot . '/local/oksigeniafamily/app/mobile.css';
        return is_readable($file) ? "\n/* Oksigenia Family. */\n" . (string) file_get_contents($file) : '';
    }

    /**
     * The sheet of a user's own brand, on top of the site's: the variables at the root and, because the home's own sheet
     * sets the site's on the home itself, where nothing inherited can beat it, again on the home. There its selectors are
     * more specific than that sheet's, so it does not matter which of the two loads last.
     *
     * @param string $brandhex The brand colour, e.g. "#07316b".
     * @return string The CSS, or '' for a malformed colour.
     */
    public static function usersheet(string $brandhex): string {
        return self::brandvars($brandhex) . self::homevars(
            $brandhex,
            ':root .aty-home.aty-home',
            ":root.dark .aty-home.aty-home,\n:root .dark .aty-home.aty-home"
        );
    }

    /**
     * The brand variables of a colour, set on the home instead of at the root.
     *
     * @param string $brandhex The brand colour, e.g. "#07316b".
     * @param string $light The selector for the light ones.
     * @param string $dark The selector for the dark ones.
     * @return string The CSS, or '' for a malformed colour.
     */
    private static function homevars(string $brandhex, string $light, string $dark): string {
        $vars = self::brandvars($brandhex);
        // Without the light canvas, which would win over the app's dark theme once it is inside the home.
        $canvas = strpos($vars, ":root {\n    --aty-canvas");
        $vars = $canvas === false ? $vars : substr($vars, 0, $canvas);

        return strtr($vars, [":root.dark,\n:root .dark" => $dark, ':root {' => $light . ' {']);
    }

    /**
     * Only the brand variables of a colour (light, dark and the light canvas), with no layout: a user's own brand put on
     * top of the site's sheet, such as a library's in a shared site.
     *
     * @param string $brandhex The brand colour, e.g. "#07316b".
     * @return string The CSS, or '' for a malformed colour.
     */
    public static function brandvars(string $brandhex): string {
        if (self::parse($brandhex) === null) {
            return '';
        }
        $sheet = self::generate($brandhex);

        return substr($sheet, 0, strpos($sheet, self::homecss()));
    }

    /**
     * The static layout of the home tab: the low band of the brand, "Today" with what is about to start and its "Join",
     * the deadlines that say what they are, the plugins' cards with their "See all" and the shortcuts as chips.
     *
     * It is the same for every client and only reads the brand variables above and the app's own (Ionic's and Aty's), so it
     * follows light and dark on its own. Design: the home of 13 November 2026, on the common per-client template.
     *
     * @return string
     */
    private static function homecss(): string {
        return <<<CSS

.aty-home { padding: 12px 16px 24px;
    --aty-card-shadow: 0 1px 2px rgba(0, 0, 0, .06), 0 8px 18px -12px rgba(0, 0, 0, .35); }
:root.dark .aty-home, :root .dark .aty-home { --aty-card-shadow: 0 0 0 1px rgba(255, 255, 255, .08); }
.aty-section { margin: 22px 4px 6px; font-size: 1.02rem; font-weight: 800; line-height: 1.25; color: var(--ion-text-color); }
.aty-agenda { display: flex; flex-direction: column; gap: 8px; }
.aty-event { display: flex; align-items: center; gap: 12px; padding: 12px 14px; border-radius: 14px;
    background: var(--ion-item-background, var(--ion-background-color)); color: var(--ion-text-color);
    text-decoration: none; box-shadow: var(--aty-card-shadow); }
:root.dark .aty-event, :root .dark .aty-event { box-shadow: none; outline: 1px solid rgba(255, 255, 255, .08); }
.aty-event-date { flex: 0 0 auto; display: flex; flex-direction: column; align-items: center; justify-content: center;
    width: 46px; height: 46px; border-radius: 12px; background: rgba(var(--ion-color-primary-rgb), .12);
    color: var(--primary); line-height: 1; }
.aty-event-day { font-size: 1.25rem; font-weight: 800; }
.aty-event-month { margin-top: 2px; font-size: .72rem; font-weight: 700; opacity: .9; }
.aty-calendarapp-intro { margin: 0 0 8px; line-height: 1.45; }
.aty-calendarapp-note { margin: 18px 0 6px; font-size: .85rem; color: var(--ion-color-medium); }
.aty-calendarapp-address { margin: 0; padding: 10px 12px; border-radius: 10px; font-size: .78rem; word-break: break-all;
    user-select: text; -webkit-user-select: text; background: rgba(var(--ion-color-primary-rgb), .08); }
.aty-grading .aty-event-date { width: auto; min-width: 46px; padding: 0 8px; }
button.aty-event { width: 100%; border: 0; font: inherit; text-align: start; }
.aty-urgent .aty-event-date { background: rgba(var(--ion-color-danger-rgb), .14); color: var(--ion-color-danger); }
.aty-event-body { flex: 1 1 auto; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
.aty-event-name { font-weight: 700; line-height: 1.25; }
.aty-event-context { font-size: .8rem; color: var(--ion-color-medium); }
.aty-event-time { flex: 0 0 auto; font-size: .82rem; font-weight: 700; color: var(--ion-color-medium); }

/* The band of the brand: the greeting and the day in a line, the logo small. Low, so that "Today" is on the first screen. */
.aty-franja { display: flex; align-items: center; gap: 12px; margin: 0 0 6px; padding: 12px 14px; border-radius: 16px;
    background: var(--primary); color: var(--primary-contrast); }
.aty-franja-logo { flex: 0 0 auto; display: block; width: auto; height: 30px; }
.aty-franja-texto { min-width: 0; }
.aty-franja-hola { margin: 0; font-size: 1.05rem; font-weight: 800; line-height: 1.2; }
.aty-franja-dia { margin: 2px 0 0; font-size: .85rem; line-height: 1.3; opacity: .9; }
/* In dark the brand does not shout: a tint of it on the dark canvas, a thin line of its colour around, the ink of the
   app. */
:root.dark .aty-franja, :root .dark .aty-franja { background: rgba(var(--ion-color-primary-rgb), .16);
    color: var(--ion-text-color); box-shadow: inset 0 0 0 1px rgba(var(--ion-color-primary-rgb), .4); }
:root.dark .aty-franja-logo, :root .dark .aty-franja-logo { filter: brightness(0) invert(1); opacity: .85; }

/* The children of a family: small pills under the band, one tap each. */
.aty-hijos { display: flex; flex-wrap: wrap; gap: 8px; margin: 10px 0 0; }
.aty-hijo { display: inline-flex; align-items: center; gap: 8px; min-height: 40px; padding: 4px 14px 4px 4px;
    border: 0; border-radius: 999px; background: var(--ion-item-background, var(--ion-background-color));
    color: var(--ion-text-color); font: inherit; font-weight: 700; box-shadow: var(--aty-card-shadow); }
.aty-hijo-inicial { display: grid; place-items: center; width: 32px; height: 32px; border-radius: 50%;
    background: rgba(var(--ion-color-primary-rgb), .14); color: var(--primary); font-weight: 800; }
.aty-hijo-mas { padding-left: 14px; color: var(--primary); }

/* Today: the hour big where the date was (it is today); what is about to start, with "Join". */
.aty-event-hora { flex: 0 0 auto; display: flex; flex-direction: column; align-items: center; justify-content: center;
    min-width: 54px; height: 46px; padding: 0 6px; border-radius: 12px; background: rgba(var(--ion-color-primary-rgb), .12);
    color: var(--primary); line-height: 1; }
.aty-event-hora b { font-size: 1.05rem; font-weight: 800; }
.aty-event-hora small { margin-top: 3px; font-size: .72rem; font-weight: 700; }
.aty-ahora { flex-wrap: wrap; box-shadow: 0 0 0 2px var(--primary), var(--aty-card-shadow); }
:root.dark .aty-ahora, :root .dark .aty-ahora { outline: 2px solid var(--primary); }
.aty-ahora .aty-event-body { flex: 1 1 0; }
.aty-ahora .aty-event-hora { background: var(--primary); color: var(--primary-contrast); }
/* "Join", under the class and as wide as the card: the one thing to do, for a thumb. */
.aty-entrar { flex: 1 1 100%; display: flex; align-items: center; justify-content: center; min-height: 48px;
    border-radius: 999px; background: var(--primary); color: var(--primary-contrast); font-size: 1.05rem; font-weight: 800;
    text-decoration: none; }
/* A deadline of today: its hour where the date was, with what it is under it, in the colour of what is due. */
.aty-hora-plazo { background: rgba(var(--ion-color-danger-rgb), .12); color: var(--ion-color-danger); }

/* A deadline says what it is: "Due" or "Closes", over its hour; a class keeps its bare hour. */
.aty-plazo { flex: 0 0 auto; display: flex; flex-direction: column; align-items: flex-end; line-height: 1.1;
    color: var(--ion-color-medium); }
.aty-plazo small { font-size: .76rem; font-weight: 700; }
.aty-plazo b { font-size: .9rem; font-weight: 800; color: var(--ion-text-color); }

/* A row of another plugin with something to do: its button at hand (sign, answer). */
.aty-hacer { flex: 0 0 auto; display: inline-flex; align-items: center; min-height: 40px; padding: 0 16px;
    border: 2px solid var(--primary); border-radius: 999px; color: var(--primary); font-weight: 800; text-decoration: none; }
button.aty-hacer { background: transparent; font-family: inherit; font-size: inherit; }
.aty-urgent .aty-hacer { border-color: var(--ion-color-danger); color: var(--ion-color-danger); }

/* A card of another plugin: two rows on the home, and its own "See all". */
.aty-seccion-cab { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; margin: 22px 4px 6px; }
.aty-seccion-cab .aty-section { margin: 0; }
.aty-ver { flex: 0 0 auto; color: var(--primary); font-size: .85rem; font-weight: 700; text-decoration: none; }
button.aty-ver { padding: 0; border: 0; background: transparent; font-family: inherit; }

/* What the tab bar does not have: chips, small, in one or two rows. */
.aty-atajos { display: flex; flex-wrap: wrap; gap: 8px; }
.aty-atajo { display: inline-flex; align-items: center; gap: 8px; min-height: 40px; padding: 0 14px 0 10px;
    border-radius: 999px; background: var(--ion-item-background, var(--ion-background-color)); color: var(--ion-text-color);
    font-weight: 700; text-decoration: none; box-shadow: var(--aty-card-shadow); }
button.aty-atajo { border: 0; font-family: inherit; font-size: inherit; }
.aty-atajo .aty-atajo-icono { color: var(--primary); font-size: 18px; }
.aty-atajo .aty-atajo-fuera { color: var(--ion-color-medium); font-size: 12px; }

/* --- «Your work»: what is waiting, then a door into each service (the dashboard block of the Oksigenia plugins) ------ */
/* A logo keeps the colours of its brand, so it sits on a plate that is always light, in light and in dark, as in the
   block. */
.aty-servicio-logo { flex: 0 0 auto; display: grid; place-items: center; width: 46px; height: 46px; border-radius: 12px;
    background: white; box-shadow: inset 0 0 0 1px rgba(0, 0, 0, .06); }
.aty-servicio-logo img { display: block; width: 28px; height: 28px; object-fit: contain; }
/* In dark, an off white: ten white plates weigh too much on the dark canvas, and the logos still read. */
:root.dark .aty-servicio-logo, :root .dark .aty-servicio-logo { background: rgb(222 222 218); box-shadow: none; }
/* Something urgent: a ring in the colour of danger around the whole card, as «now» has one of the brand. */
.aty-aviso.aty-urgent { box-shadow: 0 0 0 2px var(--ion-color-danger), var(--aty-card-shadow); }
:root.dark .aty-aviso.aty-urgent, :root .dark .aty-aviso.aty-urgent { outline: 2px solid var(--ion-color-danger);
    box-shadow: none; }
.aty-agenda + .aty-puertas { margin-top: 8px; }
/* Two doors in a row; an odd last one takes the whole row, so no hole is left. */
.aty-puertas { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
.aty-puerta { display: flex; flex-direction: column; gap: 2px; min-width: 0; padding: 12px; border-radius: 14px;
    background: var(--ion-item-background, var(--ion-background-color)); color: var(--ion-text-color);
    text-decoration: none; box-shadow: var(--aty-card-shadow); }
.aty-puertas > :last-child:nth-child(odd) { grid-column: 1 / -1; }
/* A door and its number: the number is a link of its own, so it sits on the door's corner, beside it in the page. */
.aty-puerta-caja { position: relative; display: flex; min-width: 0; }
.aty-puerta-caja > .aty-puerta { flex: 1 1 auto; }
:root.dark .aty-puerta, :root .dark .aty-puerta { box-shadow: none; outline: 1px solid rgba(255, 255, 255, .08); }
.aty-puerta-cab { display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; margin: 0 0 8px; }
.aty-puerta .aty-servicio-logo { width: 40px; height: 40px; border-radius: 11px; }
.aty-puerta .aty-servicio-logo img { width: 26px; height: 26px; }
/* Something waiting, with a block older than 0.5.0, which counts lines and not things: a dot, as a ring; filled, in the
   colour of danger and bigger, when something is urgent. Not by the colour alone. */
.aty-puerta-punto { flex: 0 0 auto; box-sizing: border-box; width: 14px; height: 14px; margin: 4px;
    border: 3px solid var(--primary); border-radius: 50%; }
:root.dark .aty-puerta-punto, :root .dark .aty-puerta-punto { border-color: var(--ion-text-color); }
.aty-puerta.aty-urgent .aty-puerta-punto, :root.dark .aty-puerta.aty-urgent .aty-puerta-punto,
:root .dark .aty-puerta.aty-urgent .aty-puerta-punto { width: 18px; height: 18px; margin: 2px;
    border-color: var(--ion-color-danger); background: var(--ion-color-danger); }
/* How many things are waiting (the block's 0.5.0): a number in a ring, as the dot; filled, in the colour of danger, when
   something is urgent. On a door's corner it opens the first thing, so it takes a whole finger, beyond what it draws. */
.aty-globito { box-sizing: border-box; display: inline-grid; place-items: center; min-width: 28px; height: 28px;
    padding: 0 8px; border: 2px solid var(--primary); border-radius: 999px;
    background: var(--ion-item-background, var(--ion-background-color)); color: var(--ion-text-color);
    font-size: .85rem; font-weight: 800; font-variant-numeric: tabular-nums; line-height: 1; text-decoration: none; }
:root.dark .aty-globito, :root .dark .aty-globito { border-color: var(--ion-text-color); }
.aty-globito.aty-globito-urgente, :root.dark .aty-globito.aty-globito-urgente, :root .dark .aty-globito.aty-globito-urgente {
    border-color: var(--ion-color-danger); background: var(--ion-color-danger); color: var(--ion-color-danger-contrast, white); }
.aty-puerta-caja > .aty-globito { position: absolute; top: 18px; right: 12px; }
.aty-puerta-caja > .aty-globito::before { content: ""; position: absolute; inset: -8px; }
.aty-puerta-abierta-cab .aty-globito { flex: 0 0 auto; }
/* On a shortcut, smaller, after its name; and a new function of the service, said in words. */
.aty-atajo .aty-globito { min-width: 22px; height: 22px; padding: 0 6px; border-width: 1.5px; font-size: .75rem; }
.aty-nuevo { padding: 2px 7px; border: 1.5px solid currentColor; border-radius: 999px; font-size: .72rem; font-weight: 800;
    line-height: 1.2; }
/* A service that did not answer: nothing and not knowing are not the same. A question mark where the dot goes, a broken
   outline and, in the ink of the text, since when. Not by the colour alone, and no colour of danger: it is not known. */
.aty-duda { flex: 0 0 auto; box-sizing: border-box; display: inline-grid; place-items: center; width: 24px; height: 24px;
    border-radius: 50%; background: var(--ion-text-color); color: var(--ion-item-background, var(--ion-background-color));
    font-size: .88rem; font-weight: 800; line-height: 1; }
.aty-puerta.aty-callado, :root.dark .aty-puerta.aty-callado, :root .dark .aty-puerta.aty-callado,
.aty-aviso.aty-callado, :root.dark .aty-aviso.aty-callado, :root .dark .aty-aviso.aty-callado,
.aty-servicio.aty-callado, :root.dark .aty-servicio.aty-callado, :root .dark .aty-servicio.aty-callado {
    outline: 1.5px dashed var(--ion-color-medium); outline-offset: -1.5px; }
.aty-puerta.aty-callado .aty-puerta-estado { color: var(--ion-text-color); font-weight: 600; }
.aty-puerta-abierta-aviso.aty-callado .aty-duda { margin: 0 8px; }
/* When what is on the screen was made, once it is no longer recent: at the top, above the greeting. Then the line of the day
   and the greeting's date, which say «today», are not shown. Without a connection, nothing to press. */
.aty-desde { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 10px; margin: 0 0 10px; padding: 12px 14px;
    border-radius: 14px; background: var(--ion-item-background, var(--ion-background-color)); box-shadow: var(--aty-card-shadow);
    outline: 1.5px dashed var(--ion-color-medium); outline-offset: -1.5px; }
.aty-desde[hidden] { display: none; }
.aty-desde ion-icon { flex: 0 0 auto; width: 20px; height: 20px; }
.aty-desde-texto { flex: 1 1 12em; min-width: 0; margin: 0; font-weight: 700; line-height: 1.3; }
.aty-desde .aty-desde-otra { display: inline-flex; align-items: center; min-height: 44px; margin-inline-start: auto;
    cursor: pointer; }
:root.core-offline .aty-desde-otra, :root .core-offline .aty-desde-otra { display: none; }
:root.dark .aty-desde-otra, :root .dark .aty-desde-otra { color: var(--ion-text-color); text-decoration: underline; }
.aty-vieja .aty-franja-dia, .aty-vieja > .aty-saludo { display: none; }
.aty-sin-saber { display: flex; align-items: center; gap: 10px; margin: 12px 4px; font-weight: 700; line-height: 1.3; }
/* The line that says how many more are waiting, and opens them. */
.aty-mas .aty-event-name { color: var(--primary); }
:root.dark .aty-mas .aty-event-name, :root .dark .aty-mas .aty-event-name { color: var(--ion-text-color); }
.aty-mas ion-icon { flex: 0 0 auto; width: 18px; height: 18px; color: var(--ion-color-medium); }
.aty-puerta-nombre { font-weight: 800; line-height: 1.2; overflow-wrap: anywhere; }
.aty-puerta-estado { color: var(--ion-color-medium); font-size: .8rem; line-height: 1.3; }
/* The whole panel, behind «See all»: each service a card, its door above and its shortcuts inside it, below. */
.aty-servicios { display: grid; gap: 10px; }
.aty-servicio { overflow: hidden; border-radius: 14px; background: var(--ion-item-background, var(--ion-background-color));
    box-shadow: var(--aty-card-shadow); }
:root.dark .aty-servicio, :root .dark .aty-servicio { box-shadow: none; outline: 1px solid rgba(255, 255, 255, .08); }
.aty-servicio .aty-puerta, :root.dark .aty-servicio .aty-puerta, :root .dark .aty-servicio .aty-puerta {
    border-radius: 0; background: transparent; box-shadow: none; outline: 0; }
.aty-servicio .aty-atajos { margin: 0; padding: 0 12px 12px; }
/* A long name with its number and «New» may take two lines: then a rounded box, not a squashed pill. */
.aty-servicio .aty-atajo { box-sizing: border-box; min-height: 36px; padding: 6px 14px; border-radius: 18px; line-height: 1.25;
    background: rgba(var(--ion-color-primary-rgb), .1); color: var(--primary); box-shadow: none; }
:root.dark .aty-servicio .aty-atajo, :root .dark .aty-servicio .aty-atajo {
    background: rgba(var(--ion-color-primary-rgb), .22); color: var(--ion-text-color); }
.aty-trabajo-nada { margin: 24px 4px; color: var(--ion-color-medium); }

/* The family's app (15 November 2026). */


/* --- The home of a family: one card per child, the door to their file ------------------------------------------- */
.aty-hijos-tarjetas { display: grid; gap: 10px; margin: 12px 0 4px; }
.aty-hijo-tarjeta { display: grid; grid-template-columns: auto 1fr auto; align-items: center; gap: 4px 12px;
    padding: 12px 12px 10px; border-radius: 18px; background: var(--ion-item-background, var(--ion-background-color));
    color: var(--ion-text-color); text-decoration: none; box-shadow: var(--aty-card-shadow); }
.aty-hijo-foto { grid-row: 1; display: grid; place-items: center; width: 48px; height: 48px; overflow: hidden;
    border-radius: 50%; background: rgba(var(--ion-color-primary-rgb), .14); color: var(--primary);
    font-size: 1.15rem; font-weight: 800; }
.aty-hijo-foto img { display: block; width: 100%; height: 100%; object-fit: cover; }
.aty-hijo-quien { min-width: 0; }
.aty-hijo-nombre { display: block; font-size: 1.12rem; font-weight: 800; line-height: 1.2; }
.aty-hijo-grupo { display: block; color: var(--ion-color-medium); font-size: .85rem; }
.aty-hijo-flecha { width: 20px; height: 20px; color: var(--ion-color-medium); }
/* A line for each thing that has something today, in the words of its plugin; nothing for what has nothing. */
.aty-facetas { grid-column: 1 / -1; display: grid; gap: 2px; margin: 8px 0 0; padding: 8px 0 0; list-style: none;
    border-top: 1px solid rgba(var(--ion-color-primary-rgb), .14); }
.aty-faceta { display: grid; grid-template-columns: 28px 1fr; align-items: center; gap: 8px; min-height: 30px;
    font-size: .92rem; line-height: 1.3; }
.aty-faceta-icono { display: grid; place-items: center; width: 28px; height: 28px; border-radius: 9px;
    background: rgba(var(--ion-color-primary-rgb), .16); color: var(--primary); }
.dark .aty-faceta-icono { background: rgba(var(--ion-color-primary-rgb), .22); }
.aty-faceta-icono svg { width: 17px; height: 17px; }
.aty-faceta b { font-weight: 800; }
.aty-faceta-urgente .aty-faceta-icono { background: rgba(var(--ion-color-danger-rgb), .12); color: var(--ion-color-danger); }
.aty-faceta-urgente b { color: var(--ion-color-danger); }
/* The letter of the canteen's menu, in its colour (the plugin sends it): never the colour alone, the letter is there. */
.aty-faceta-menu { display: inline-grid; place-items: center; min-width: 22px; height: 22px; margin-right: 4px;
    padding: 0 5px; border-radius: 6px; background: var(--aty-faceta-color, var(--primary)); color: white;
    font-size: .8rem; font-weight: 800; vertical-align: 1px; }

/* --- A family's greeting: a line, low; what is to do goes right under it, in «To do». ------------------------- */
.aty-saludo { display: flex; flex-wrap: wrap; gap: 2px 10px; margin: 2px 4px 0; color: var(--ion-text-color); font-size: .95rem;
    font-weight: 800; }
.aty-saludo-dia { color: var(--ion-color-medium); font-weight: 600; }
/* The greeting of a family opens «What should we call you?»: the name, with a small pencil, as text and not a button. */
.aty-saludo-nombre { display: inline-flex; align-items: center; gap: 6px; min-height: 44px; color: inherit; text-decoration: none; }
.aty-saludo-nombre ion-icon { width: 13px; height: 13px; color: var(--ion-color-medium); }

/* What asks to do something has its own mark, apart from what only tells: its date filled with the brand, a word over
   the name of what it is («Firma») in the brand's colour, and its button. What only tells has none of them. */
.aty-por-hacer .aty-event-date { background: var(--primary); color: var(--primary-contrast); }
.aty-por-hacer-marca { align-self: flex-start; color: var(--primary); font-size: .82rem; font-weight: 800; line-height: 1.2; }

/* --- The file of a child: their head, what is to do, and the blocks --------------------------------------------- */
.aty-ficha-cab { display: flex; align-items: center; gap: 14px; margin: 4px 2px 14px; }
.aty-ficha-cab .aty-hijo-foto { width: 64px; height: 64px; font-size: 1.5rem; }
.aty-ficha-nombre { margin: 0; font-size: 1.45rem; font-weight: 800; line-height: 1.15; }
.aty-ficha-grupo { margin: 2px 0 0; color: var(--ion-color-medium); font-size: .92rem; }

/* A block of a plugin: its name and, at the foot, the way to all of it. The inside is the plugin's. */
.aty-bloque { margin: 0 0 14px; overflow: hidden; border-radius: 20px;
    background: var(--ion-item-background, var(--ion-background-color)); box-shadow: var(--aty-card-shadow); }
.aty-bloque-cab { display: flex; align-items: center; gap: 10px; padding: 12px 16px 0; color: var(--ion-text-color);
    font-size: 1rem; font-weight: 800; line-height: 1.25; }
/* The icon of each block on a tint of the brand, so that it reads in light and in dark. */
.aty-bloque-cab svg { box-sizing: content-box; width: 16px; height: 16px; padding: 5px; border-radius: 8px;
    background: rgba(var(--ion-color-primary-rgb), .16); color: var(--primary); }
.dark .aty-bloque-cab svg { background: rgba(var(--ion-color-primary-rgb), .24); }
.aty-bloque-cuerpo { padding: 10px 16px 14px; }
.aty-bloque-pie { display: flex; align-items: center; justify-content: space-between; min-height: 48px;
    padding: 0 16px; border-top: 1px solid rgba(var(--ion-color-primary-rgb), .12); color: var(--primary);
    font-weight: 800; text-decoration: none; }
.aty-bloque-pie svg { width: 18px; height: 18px; }

/* --- The library: the books on a shelf, each with until when; a young reader's with its cover and title, an older
   one's as a plain spine, «A book», because what they read is theirs. --------------------------------------------- */
.aty-estante { display: flex; align-items: flex-end; gap: 14px; margin: 2px 0 0; padding: 0 0 10px; list-style: none;
    border-bottom: 3px solid rgba(var(--ion-color-primary-rgb), .22); }
.aty-libro { display: grid; gap: 6px; width: 92px; }
.aty-libro-tapa { position: relative; display: block; width: 92px; height: 128px; overflow: hidden; border-radius: 3px 8px 8px 3px;
    box-shadow: inset 6px 0 0 rgba(0, 0, 0, .14), 0 6px 12px -8px rgba(0, 0, 0, .5); }
.aty-libro-tapa img { display: block; width: 100%; height: 100%; object-fit: cover; }
.aty-libro-lomo { display: block; width: 30px; height: 128px; border-radius: 4px;
    background: linear-gradient(90deg, rgba(var(--ion-color-primary-rgb), .55), rgba(var(--ion-color-primary-rgb), .85));
    box-shadow: inset -4px 0 0 rgba(0, 0, 0, .12); }
.aty-libro-lomo-texto { display: grid; gap: 2px; align-content: end; width: auto; }
.aty-libro-plazo { font-size: .8rem; line-height: 1.25; color: var(--ion-color-medium); }
.aty-libro-plazo b { display: block; color: var(--ion-text-color); font-size: .86rem; }
.aty-libro-urgente .aty-libro-plazo b { color: var(--ion-color-danger); }
/* An older reader's row: the spine and what matters, side by side. */
.aty-libro-fila { display: grid; grid-template-columns: 30px 1fr; align-items: end; gap: 12px; width: auto; }
.aty-libro-fila .aty-libro-lomo { height: 84px; }
.aty-libro-listo .aty-libro-lomo { background: repeating-linear-gradient(135deg, rgba(var(--ion-color-primary-rgb), .75) 0 6px,
    rgba(var(--ion-color-primary-rgb), .45) 6px 12px); }

/* --- The agenda: the week as a strip, then what comes, with its hour or what it is ----------------------------- */
.aty-semana { display: grid; grid-template-columns: repeat(5, 1fr); gap: 6px; margin: 2px 0 12px; padding: 0; list-style: none; }
.aty-dia { display: grid; justify-items: center; gap: 2px; padding: 6px 0 8px; border-radius: 12px; font-size: .74rem;
    font-weight: 700; color: var(--ion-color-medium); }
.aty-dia b { color: var(--ion-text-color); font-size: 1.05rem; font-weight: 800; }
.aty-dia-hoy { background: var(--primary); color: var(--primary-contrast); }
.aty-dia-hoy b { color: var(--primary-contrast); }
.aty-dia-punto { width: 6px; height: 6px; border-radius: 50%; background: transparent; }
.aty-dia-con .aty-dia-punto { background: var(--primary); }
.aty-dia-hoy .aty-dia-punto { background: var(--primary-contrast); }
.aty-dia-plazo .aty-dia-punto { background: var(--ion-color-danger); }
.aty-agenda-hijo { display: grid; gap: 8px; }
.aty-agenda-hijo .aty-event { box-shadow: none; outline: 0; padding: 0; background: transparent; }

/* Aty's own pieces in the family's frame: the icons are the app's (ion-icon), and the foot of a block may be a button. */
.aty-bloque-cab { margin: 0; }
.aty-bloque-cab ion-icon { box-sizing: content-box; width: 16px; height: 16px; padding: 5px; border-radius: 8px;
    background: rgba(var(--ion-color-primary-rgb), .16); color: var(--primary); }
.dark .aty-bloque-cab ion-icon { background: rgba(var(--ion-color-primary-rgb), .24); }
.aty-faceta-icono ion-icon { width: 17px; height: 17px; }
.aty-hijo-flecha { font-size: 18px; }
button.aty-bloque-pie { width: 100%; border: 0; border-top: 1px solid rgba(var(--ion-color-primary-rgb), .12);
    background: transparent; font: inherit; font-weight: 800; text-align: start; }
.aty-bloque-pie ion-icon { width: 18px; height: 18px; }
.aty-hijo-tarjeta { cursor: pointer; }
.aty-ficha-hacer { margin-bottom: 14px; }
/* An older reader's shelf, without covers: a spine on each line and its words across, however many books there are;
   no longer standing on a board, so a thin line between books instead of the one under them. */
.aty-estante-lomos { flex-direction: column; align-items: stretch; gap: 0; padding-bottom: 0; border-bottom: 0; }
.aty-estante-lomos .aty-libro-fila { grid-template-columns: 22px 1fr; align-items: center; padding: 8px 0; }
.aty-estante-lomos .aty-libro-fila + .aty-libro-fila { border-top: 1px solid rgba(var(--ion-color-primary-rgb), .12); }
.aty-estante-lomos .aty-libro-fila .aty-libro-lomo { width: 22px; height: 52px; }
/* Where the centre's notices reach a family: each place on its line, a tick where they already get them and «Connect»
   where they do not yet; the card leaves the home once everything is connected. */
.aty-avisos { margin: 12px 0 4px; padding: 4px 14px 0; border-radius: 18px;
    background: var(--ion-item-background, var(--ion-background-color)); box-shadow: var(--aty-card-shadow); }
.aty-avisos-canal { display: grid; grid-template-columns: auto 1fr auto; align-items: center; gap: 12px; padding: 10px 0; }
.aty-avisos-canal + .aty-avisos-canal { border-top: 1px solid rgba(var(--ion-color-primary-rgb), .12); }
.aty-avisos-icono { display: grid; place-items: center; width: 36px; height: 36px; border-radius: 50%;
    background: rgba(var(--ion-color-primary-rgb), .14); color: var(--primary); }
.aty-avisos-icono ion-icon { width: 18px; height: 18px; }
.aty-avisos-texto { min-width: 0; }
.aty-avisos-texto b { display: block; font-weight: 800; }
.aty-avisos-texto small { display: block; overflow: hidden; color: var(--ion-color-medium); font-size: .85rem;
    text-overflow: ellipsis; white-space: nowrap; }
.aty-avisos-hecho { width: 20px; height: 20px; color: var(--ion-color-success); }
.aty-avisos .aty-bloque-pie { display: flex; align-items: center; justify-content: space-between; padding: 12px 0;
    color: var(--primary); }
/* Rows inside a block are lines of it, not cards of their own: also in dark, whose outline rule weighs more; and also
   in a plugin's own body. */
:root .aty-bloque-cuerpo .aty-event, :root.dark .aty-bloque-cuerpo .aty-event, :root .dark .aty-bloque-cuerpo .aty-event {
    outline: 0; box-shadow: none; border: 0; background: transparent; }

/* «Your work» with one door only: the door opened, with what is waiting inside it (21 November 2026). The list
   and the door said the same thing twice («1 conversation of yours to answer · Chat with families» over «Chat with
   families · 1 of yours to answer»). Its head opens the service; each line opens its own thing. */
.aty-puerta-abierta { overflow: hidden; border-radius: 16px; background: var(--ion-item-background, var(--ion-background-color));
    box-shadow: var(--aty-card-shadow); }
:root.dark .aty-puerta-abierta, :root .dark .aty-puerta-abierta { box-shadow: none; outline: 1px solid rgba(255, 255, 255, .08); }
.aty-puerta-abierta-cab { display: flex; align-items: center; gap: 12px; padding: 12px 14px; color: var(--ion-text-color);
    text-decoration: none; }
.aty-puerta-abierta-cab .aty-servicio-logo { width: 40px; height: 40px; border-radius: 11px; }
.aty-puerta-abierta-cab .aty-servicio-logo img { width: 26px; height: 26px; }
.aty-puerta-abierta-cab .aty-puerta-nombre { flex: 1 1 auto; min-width: 0; font-size: 1.02rem; }
.aty-puerta-abierta ion-icon, .aty-puerta-abierta .aty-flecha { flex: 0 0 auto; width: 18px; height: 18px; color: var(--ion-color-medium); }
.aty-puerta-abierta-avisos { display: flex; flex-direction: column; padding: 0 0 4px; }
.aty-puerta-abierta-aviso { display: flex; align-items: center; gap: 12px; margin: 0 8px; padding: 12px 6px 12px 10px;
    border-top: 1px solid rgba(var(--ion-color-primary-rgb), .12); color: var(--ion-text-color); text-decoration: none;
    font: inherit; text-align: start; background: transparent; border-left: 0; border-right: 0; border-bottom: 0; width: auto; }
/* the dot of a line: a ring, filled in red when urgent, as on the doors */
.aty-puerta-abierta-punto { flex: 0 0 auto; box-sizing: border-box; width: 12px; height: 12px; margin: 0 14px 0 14px;
    border: 2px solid var(--primary); border-radius: 50%; }
:root.dark .aty-puerta-abierta-punto, :root .dark .aty-puerta-abierta-punto { border-color: var(--ion-text-color); }
.aty-puerta-abierta-aviso.aty-urgent .aty-puerta-abierta-punto, :root.dark .aty-puerta-abierta-aviso.aty-urgent .aty-puerta-abierta-punto,
:root .dark .aty-puerta-abierta-aviso.aty-urgent .aty-puerta-abierta-punto { border-color: var(--ion-color-danger);
    background: var(--ion-color-danger); }
.aty-puerta-abierta-aviso .aty-event-name { flex: 1 1 auto; min-width: 0; font-weight: 700; line-height: 1.3; }
.aty-puerta-abierta-aviso.aty-urgent .aty-event-name { color: var(--ion-color-danger); }
.aty-puerta-abierta-aviso.aty-mas .aty-event-name { color: var(--primary); }
/* The classes of what waits (the block's 0.6.0, contract 4): urgent, someone waits for it, to review, and a service that
   did not answer. Each has its colour, for light and for dark, and its mark, never the colour alone. They are the
   block's, the same on every site, as the colour of danger is. */
.aty-nivel-urgent { --aty-n: rgb(180 35 24); --aty-n-on: white; --aty-n-tint: rgba(180, 35, 24, .08); }
.aty-nivel-attend { --aty-n: rgb(30 91 184); --aty-n-on: white; --aty-n-tint: rgba(30, 91, 184, .09); }
.aty-nivel-review { --aty-n: rgb(15 110 76); --aty-n-on: white; --aty-n-tint: rgba(15, 110, 76, .11); }
.aty-nivel-unknown { --aty-n: var(--ion-text-color); --aty-n-on: var(--ion-item-background, var(--ion-background-color));
    --aty-n-tint: rgba(var(--ion-text-color-rgb, 0, 0, 0), .07); }
:root.dark .aty-nivel-urgent, :root .dark .aty-nivel-urgent { --aty-n: rgb(255 143 128); --aty-n-on: rgb(43 12 8);
    --aty-n-tint: rgba(255, 143, 128, .12); }
:root.dark .aty-nivel-attend, :root .dark .aty-nivel-attend { --aty-n: rgb(140 184 255); --aty-n-on: rgb(12 29 59);
    --aty-n-tint: rgba(140, 184, 255, .13); }
:root.dark .aty-nivel-review, :root .dark .aty-nivel-review { --aty-n: rgb(108 214 163); --aty-n-on: rgb(6 42 28);
    --aty-n-tint: rgba(108, 214, 163, .13); }
/* The mark: the four drawings are there, the class shows its own. */
.aty-signo { display: inline-flex; flex: 0 0 auto; color: var(--aty-n, currentColor); }
.aty-signo svg { display: none; width: 18px; height: 18px; overflow: visible; fill: none; stroke: currentColor;
    stroke-width: 1.6; stroke-linecap: round; stroke-linejoin: round; }
.aty-nivel-urgent .aty-signo-urgent, .aty-nivel-attend .aty-signo-attend, .aty-nivel-review .aty-signo-review,
.aty-nivel-unknown .aty-signo-unknown { display: block; }
.aty-signo .aty-signo-disco { fill: currentColor; stroke: none; }
.aty-signo-urgent path { stroke: var(--aty-n-on); stroke-width: 2.1; }
.aty-signo-gota { fill: var(--aty-n-on); stroke: none; }
.aty-signo-attend circle, .aty-signo-review circle { fill: var(--aty-n-tint); }
.aty-signo-review path { stroke-width: 2; }
.aty-signo-unknown circle:first-child { stroke-width: 1.5; stroke-dasharray: 3.2 1.98; }
.aty-signo-punto { fill: currentColor; stroke: none; }
/* A line: the mark before the name of its service; an urgent one also lies on the tint of its colour. */
.aty-nivel-linea { display: flex; align-items: center; gap: 6px; }
.aty-nivel-linea .aty-signo svg { width: 16px; height: 16px; }
.aty-aviso.aty-nivel-urgent { background: linear-gradient(var(--aty-n-tint), var(--aty-n-tint)),
    var(--ion-item-background, var(--ion-background-color)); }
/* «See all», by class, as the block's «To sort out»: the mark, the name and how many lines over each class; its lines
   then need no mark of their own. */
.aty-grupo { display: flex; align-items: center; gap: 8px; margin: 14px 4px 2px; color: var(--aty-n); font-size: 1rem;
    font-weight: 800; line-height: 1.2; }
.aty-grupo:first-child { margin-top: 2px; }
.aty-grupo .aty-signo svg { width: 20px; height: 20px; }
.aty-grupo-cuenta { min-width: 26px; box-sizing: border-box; padding: 2px 8px; border-radius: 999px;
    background: var(--aty-n-tint); color: var(--aty-n); font-size: .8rem; font-variant-numeric: tabular-nums;
    text-align: center; }
.aty-grupos .aty-nivel-linea .aty-signo { display: none; }
/* The bubble of a door or a shortcut, in the colour of its class and with its mark: filled for the urgent and for what
   someone waits for, a soft one for what is to be reviewed. */
.aty-globito.aty-nivel-urgent, :root.dark .aty-globito.aty-nivel-urgent, :root .dark .aty-globito.aty-nivel-urgent,
.aty-globito.aty-nivel-attend, :root.dark .aty-globito.aty-nivel-attend, :root .dark .aty-globito.aty-nivel-attend {
    display: inline-flex; align-items: center; gap: 3px; padding: 0 8px 0 6px; border-color: var(--aty-n);
    background: var(--aty-n); color: var(--aty-n-on); }
.aty-globito.aty-nivel-review, :root.dark .aty-globito.aty-nivel-review, :root .dark .aty-globito.aty-nivel-review {
    display: inline-flex; align-items: center; gap: 3px; padding: 0 8px 0 6px; border-color: var(--aty-n);
    background: var(--aty-n-tint); color: var(--aty-n); }
.aty-globito .aty-signo { color: currentColor; }
.aty-globito .aty-signo svg { width: 13px; height: 13px; stroke-width: 2.2; }
.aty-globito .aty-signo-disco { display: none; }
.aty-globito .aty-signo-urgent path { stroke: currentColor; stroke-width: 2.6; }
.aty-globito .aty-signo-gota { fill: currentColor; }
.aty-globito .aty-signo-attend circle, .aty-globito .aty-signo-review circle { fill: none; }
.aty-atajo .aty-globito .aty-signo svg { width: 11px; height: 11px; }
/* One door open on the home: each line with its mark where the dot was. */
.aty-puerta-abierta-aviso > .aty-signo { margin: 0 10px; }
.aty-puerta-abierta-aviso.aty-nivel-urgent .aty-event-name { color: var(--aty-n); }
:root.dark .aty-puerta-abierta-aviso.aty-mas .aty-event-name, :root .dark .aty-puerta-abierta-aviso.aty-mas .aty-event-name {
    color: var(--ion-text-color); }
.aty-puerta-abierta.aty-urgent { box-shadow: 0 0 0 2px var(--ion-color-danger), var(--aty-card-shadow); }
:root.dark .aty-puerta-abierta.aty-urgent, :root .dark .aty-puerta-abierta.aty-urgent {
    outline: 2px solid var(--ion-color-danger); box-shadow: none; }

/* Another child's code (mobile_family_add): scanning the letter first, big; typing it under, in the letters' own shape. */
.aty-codigo { padding: 18px 16px 24px; }
.aty-codigo-intro { margin: 0 0 16px; font-size: 1.02rem; line-height: 1.45; }
.aty-codigo-escanear { display: flex; box-sizing: border-box; cursor: pointer; align-items: center; gap: 16px; width: 100%; margin: 0; padding: 16px;
    border: 0; border-radius: 18px; background: var(--primary, var(--ion-color-primary)); color: var(--primary-contrast, var(--ion-color-primary-contrast)); font: inherit;
    text-align: start; box-shadow: var(--aty-card-shadow); }
.aty-codigo-carta { flex: 0 0 auto; width: 64px; height: 76px; }
.aty-codigo-carta svg { display: block; width: 100%; height: 100%; }
.aty-codigo-escanear-texto { display: flex; flex-direction: column; gap: 4px; min-width: 0; }
.aty-codigo-escanear-texto b { font-size: 1.1rem; font-weight: 800; line-height: 1.25; }
.aty-codigo-escanear-texto small { font-size: .88rem; line-height: 1.35; opacity: .9; }
.aty-codigo-o { margin: 26px 4px 8px; color: var(--ion-color-medium); font-size: .92rem; font-weight: 700; }
.aty-codigo-campo { --padding-start: 0; --padding-end: 0; --placeholder-color: var(--ion-color-medium);
    --placeholder-opacity: .55; display: block; width: 100%; min-height: 64px; padding: 6px 14px; border-radius: 14px;
    border: 2px solid rgba(var(--ion-color-primary-rgb), .35); background: var(--ion-item-background, var(--ion-background-color));
    font-family: "Roboto Mono", "Noto Sans Mono", ui-monospace, monospace; font-size: 1.7rem; font-weight: 700;
    text-align: center; text-transform: uppercase; }
.aty-codigo-campo.has-focus, .aty-codigo-campo:focus-within { border-color: var(--primary, var(--ion-color-primary)); }
.aty-codigo-donde { margin: 8px 4px 0; color: var(--ion-color-medium); font-size: .85rem; line-height: 1.4; }
.aty-codigo-anadir { margin-top: 18px; }
CSS;
    }

    /**
     * The app's own screens dressed in the brand: notices, the calendar, the course list, the tab bar and dialogs.
     *
     * Same for every client, it only reads the brand variables, so it follows light and dark on its own. It targets the
     * app's stable classes; where a screen's own styles win on specificity, the rule says so with !important.
     *
     * @return string
     */
    private static function screenscss(): string {
        return <<<CSS

:root, :root.dark, :root .dark { --aty-card-shadow: 0 1px 2px rgba(0, 0, 0, .06), 0 8px 18px -12px rgba(0, 0, 0, .35);
    --core-bottom-tabs-color-selected: var(--primary); --core-tab-color-active: var(--primary);
    --addon-calendar-today-border-color: var(--primary); --info: var(--primary);
    --ion-color-info-rgb: var(--ion-color-primary-rgb); --ion-color-info-contrast: var(--primary-contrast);
    --ion-color-info-shade: var(--primary-shade); --ion-color-info-tint: var(--primary-tint); }
:root.dark, :root .dark { --aty-card-shadow: 0 0 0 1px rgba(255, 255, 255, .08); }
ion-header.collapsible-header-collapsed { --core-header-toolbar-background: var(--aty-toolbar) !important;
    --core-header-toolbar-color: var(--aty-toolbar-color) !important; --core-header-buttons-color: var(--aty-toolbar-color) !important; }
:root ion-action-sheet { --background: var(--ion-item-background); }
ion-accordion.core-course-module-list-wrapper { border: 0 !important; background: var(--ion-item-background) !important;
    box-shadow: var(--aty-card-shadow); }
ion-tab-button.tab-selected ion-icon.core-tab-icon { padding: 4px 20px; border-radius: 16px;
    background: rgba(var(--ion-color-primary-rgb), .14); }
ion-item.addon-notification-item { --background: var(--ion-item-background); --inner-border-width: 0; --border-width: 0;
    margin: 10px 14px; border-radius: 16px; box-shadow: var(--aty-card-shadow); }
/* An unread notice: its card in a tint of the brand, and its title in bold. */
ion-item.addon-notification-item:has(ion-note) { --background: rgba(var(--ion-color-primary-rgb), .1); }
:root.dark ion-item.addon-notification-item:has(ion-note), :root .dark ion-item.addon-notification-item:has(ion-note) {
    --background: rgba(var(--ion-color-primary-rgb), .14); }
ion-item.addon-notification-item:has(ion-note) .item-heading { font-weight: 700 !important; }
ion-item.addon-notification-item .core-avatar-extra-img { border-radius: 50%; background: var(--ion-item-background);
    box-shadow: 0 0 0 2px var(--ion-item-background); }
addon-calendar-calendar .addon-calendar-months { width: calc(100% - 24px) !important; margin: 4px 12px 12px;
    padding: 4px 6px 12px !important; border-radius: 20px; background: var(--ion-item-background) !important;
    box-shadow: var(--aty-card-shadow); }
addon-calendar-calendar .addon-calendar-day { min-height: 58px !important; padding: 0 !important; border: 0 !important; }
addon-calendar-calendar .addon-calendar-day.dayblank { background: transparent !important; }
addon-calendar-calendar .addon-calendar-weekday { padding: 12px 0 6px; font-size: .8rem; font-weight: 700;
    color: var(--ion-color-medium); }
addon-calendar-calendar .addon-calendar-day-number span[aria-hidden] { width: 36px !important; height: 36px !important;
    margin: 6px auto 0 !important; border: 0 !important; border-radius: 50% !important; line-height: 36px !important; }
addon-calendar-calendar .addon-calendar-day.hasevents .addon-calendar-day-number span[aria-hidden] {
    background: rgba(var(--ion-color-primary-rgb), .12); color: var(--primary); font-weight: 800 !important; }
addon-calendar-calendar .addon-calendar-day.today .addon-calendar-day-number span[aria-hidden] {
    background: var(--primary); color: var(--primary-contrast); font-weight: 800 !important; }
addon-calendar-calendar .calendar_event_type { background-color: var(--primary) !important; }
addon-calendar-calendar .calendar_event_site { background-color: var(--primary-shade) !important; }
addon-calendar-calendar .calendar_event_user { background-color: var(--ion-color-medium) !important; }
addon-calendar-calendar .addon-calendar-period { font-weight: 800; text-transform: capitalize; }
addon-calendar-calendar .addon-calendar-navigation ion-button { --color: var(--primary); }
addon-calendar-event-card ion-card, ion-card.core-course-list-item, ion-card.core-course-list-card {
    border: 0 !important; border-radius: 18px !important; box-shadow: var(--aty-card-shadow) !important; }
addon-calendar-event-card ion-card ion-item { --background: var(--ion-item-background); }
ion-card.core-course-list-card .item-heading, ion-card.core-course-list-item .item-heading { font-weight: 700 !important; }
:root { --core-progressbar-background: rgba(var(--ion-color-primary-rgb), .16);
    --core-search-box-background: var(--ion-item-background); --ion-searchbar-background: var(--ion-item-background);
    --core-combobox-background: var(--ion-item-background); --core-input-background: var(--ion-item-background); }
page-core-courses-my ion-item.divider { --background: transparent !important; }
page-core-courses-my ion-item.divider h2 { font-weight: 800; }
page-core-courses-my ion-list, ion-card.addon-block-myoverview { --background: transparent; background: transparent !important;
    box-shadow: none !important; }
ion-chip.core-course-category { --background: rgba(var(--ion-color-primary-rgb), .12); --color: var(--primary);
    background: rgba(var(--ion-color-primary-rgb), .12) !important; color: var(--primary) !important; font-weight: 600; }
:root ion-alert.md, :root ion-alert.ios { --background: var(--ion-item-background); }
page-core-login-credentials, page-core-login-forgotten-password, page-core-login-email-signup,
page-core-login-change-password { --core-login-brand: var(--primary) !important;
    --core-login-brand-contrast: var(--primary-contrast) !important; }
CSS;
    }

    /**
     * One CSS block of the app's brand variables.
     *
     * @param string $selector The CSS selector.
     * @param array $v The values (primary, primary-rgb, contrast, contrast-rgb, shade, tint, toolbarbg, toolbarcolor).
     * @return string
     */
    private static function block(string $selector, array $v): string {
        return "$selector {\n"
            . "    --primary: {$v['primary']};\n"
            . "    --ion-color-primary-rgb: {$v['primary-rgb']};\n"
            . "    --primary-contrast: {$v['contrast']};\n"
            . "    --ion-color-primary-contrast-rgb: {$v['contrast-rgb']};\n"
            . "    --primary-shade: {$v['shade']};\n"
            . "    --primary-tint: {$v['tint']};\n"
            . "    --ion-color-primary-contrast: {$v['contrast']};\n"
            . "    --ion-color-primary-shade: {$v['shade']};\n"
            . "    --ion-color-primary-tint: {$v['tint']};\n"
            . "    --core-header-toolbar-background: {$v['toolbarbg']};\n"
            . "    --core-header-toolbar-color: {$v['toolbarcolor']};\n"
            . "    --aty-toolbar: {$v['toolbarbg']};\n"
            . "    --aty-toolbar-color: {$v['toolbarcolor']};\n"
            . "}\n";
    }

    /**
     * Parse a hex colour into [r, g, b], or null if it is not a valid colour.
     *
     * @param string $hex A colour like "#07316b" or "07316b".
     * @return array|null [r, g, b] with each 0-255, or null.
     */
    private static function parse(string $hex): ?array {
        $hex = ltrim(trim($hex), '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        if (strlen($hex) !== 6 || !ctype_xdigit($hex)) {
            return null;
        }
        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    /**
     * [r, g, b] to "#rrggbb".
     *
     * @param array $rgb [r, g, b].
     * @return string
     */
    private static function tohex(array $rgb): string {
        return sprintf('#%02x%02x%02x', self::clamp($rgb[0]), self::clamp($rgb[1]), self::clamp($rgb[2]));
    }

    /**
     * [r, g, b] to "r, g, b".
     *
     * @param array $rgb [r, g, b].
     * @return string
     */
    private static function rgbcsv(array $rgb): string {
        return self::clamp($rgb[0]) . ', ' . self::clamp($rgb[1]) . ', ' . self::clamp($rgb[2]);
    }

    /**
     * Whether a light or a dark contrast colour reads better on this colour (YIQ).
     *
     * @param array $rgb [r, g, b].
     * @return string 'light' when white reads better, 'dark' when black does.
     */
    private static function contrast(array $rgb): string {
        $yiq = ($rgb[0] * 299 + $rgb[1] * 587 + $rgb[2] * 114) / 1000;
        return $yiq >= 140 ? 'dark' : 'light';
    }

    /**
     * [r, g, b] (0-255) to [h (0-1), s (0-1), l (0-1)].
     *
     * @param array $rgb [r, g, b].
     * @return array [h, s, l].
     */
    private static function torgbhsl(array $rgb): array {
        $r = $rgb[0] / 255;
        $g = $rgb[1] / 255;
        $b = $rgb[2] / 255;
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $l = ($max + $min) / 2;
        if ($max === $min) {
            return [0.0, 0.0, $l];
        }
        $d = $max - $min;
        $s = $l > 0.5 ? $d / (2 - $max - $min) : $d / ($max + $min);
        if ($max === $r) {
            $h = ($g - $b) / $d + ($g < $b ? 6 : 0);
        } else if ($max === $g) {
            $h = ($b - $r) / $d + 2;
        } else {
            $h = ($r - $g) / $d + 4;
        }
        return [$h / 6, $s, $l];
    }

    /**
     * [h, s, l] (each 0-1) to [r, g, b] (0-255).
     *
     * @param float $h Hue.
     * @param float $s Saturation.
     * @param float $l Lightness.
     * @return array [r, g, b].
     */
    private static function fromhsl(float $h, float $s, float $l): array {
        if ($s == 0.0) {
            $v = (int) round($l * 255);
            return [$v, $v, $v];
        }
        $q = $l < 0.5 ? $l * (1 + $s) : $l + $s - $l * $s;
        $p = 2 * $l - $q;
        return [
            (int) round(self::huetorgb($p, $q, $h + 1 / 3) * 255),
            (int) round(self::huetorgb($p, $q, $h) * 255),
            (int) round(self::huetorgb($p, $q, $h - 1 / 3) * 255),
        ];
    }

    /**
     * One channel of an HSL-to-RGB conversion.
     *
     * @param float $p Helper p.
     * @param float $q Helper q.
     * @param float $t Hue-shifted value.
     * @return float The channel, 0-1.
     */
    private static function huetorgb(float $p, float $q, float $t): float {
        if ($t < 0) {
            $t += 1;
        }
        if ($t > 1) {
            $t -= 1;
        }
        if ($t < 1 / 6) {
            return $p + ($q - $p) * 6 * $t;
        }
        if ($t < 1 / 2) {
            return $q;
        }
        if ($t < 2 / 3) {
            return $p + ($q - $p) * (2 / 3 - $t) * 6;
        }
        return $p;
    }

    /**
     * Keep a channel inside 0-255.
     *
     * @param int|float $value A channel value.
     * @return int
     */
    private static function clamp($value): int {
        return (int) max(0, min(255, round($value)));
    }
}
