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
 * What the Moodle app (and Aty) runs when it starts: a link to a page of an Oksigenia plugin for which the app has no
 * screen of its own opens inside the app, in its own browser and with the session started, as the doors of the home do.
 * That is the button of a notice, which did nothing, and a link in its text, which left for the phone's browser, where
 * the site asked to sign in again (6 December 2026).
 *
 * - A page a plugin wants in the phone's browser (`_oksigeniaaty_browser_pages()`) still goes there: the server puts
 *   their paths before this file, in `atyBrowserPaths`.
 * - The button of an e-mail (`go.php?to=…`) is opened as the page it leads to, so that page's own handler gets it.
 * - The pages that sign in to the app or lead to it are left alone.
 * - Any other handler for the same page wins: this one has the lowest priority.
 *
 * @copyright  2026 Oksigenia SL <dev@oksigenia.cc>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
const that = this;
const browserPaths = typeof atyBrowserPaths !== 'undefined' && Array.isArray(atyBrowserPaths) ? atyBrowserPaths : [];

// The app hands the address relative to the site, from its root: «/local/oksigeniaeguahe/detalles.php?w=3».
const oksigeniaPage = /^\/(?:local|blocks|mod|report|message\/output|mod\/assign\/submission)\/oksigenia[a-z0-9_]*(?:[/?#]|$)/;
const notHere = /^\/local\/oksigeniaaty\/(?:open|launch|token|bar|family|forgotpin)\.php/;
const mailButton = /^\/local\/oksigeniaaty\/go\.php/;

/**
 * The path of an address relative to the site, without its query or its fragment.
 *
 * @param {string} url
 * @returns {string}
 */
const pathOf = (url) => url.replace(/[?#].*$/, '');

/**
 * Whether a page is one a plugin wants in the phone's browser: that page, or one in that folder.
 *
 * @param {string} url
 * @returns {boolean}
 */
const inBrowser = (url) => {
    const path = pathOf(url);
    return browserPaths.some((given) => path === given || (given.endsWith('/') && path.startsWith(given)));
};

/**
 * An address relative to the site, made whole again with the site's, which may live in a folder.
 *
 * @param {object} site
 * @param {string} url
 * @returns {string}
 */
const whole = (site, url) => /^https?:\/\//i.test(url) ? url : site.getURL().replace(/\/+$/, '') + '/' + url.replace(/^\/+/, '');

class AtyOksigeniaPageLinks extends that.CoreContentLinksHandlerBase {
    constructor() {
        super();
        this.name = 'local_oksigeniaaty_pages';
        this.pattern = oksigeniaPage;
        this.priority = -1;
    }

    handles(url) {
        return oksigeniaPage.test(url) && !notHere.test(url);
    }

    getActions(siteIds, url, params) {
        return [{
            action: async(siteId) => {
                const site = await that.CoreSitesProvider.getSite(siteId);

                if (mailButton.test(url)) {
                    const to = params && typeof params.to === 'string' ? params.to : '';
                    if (to !== '' && !mailButton.test(to.replace(/^https?:\/\/[^/]+/i, ''))) {
                        const target = whole(site, to);
                        if (site.containsUrl(target)) {
                            const handled = await that.CoreContentLinksHelperProvider.handleLink(target);
                            if (!handled) {
                                await site.openInAppWithAutoLogin(target);
                            }
                            return;
                        }
                    }
                }

                if (inBrowser(url)) {
                    await site.openInBrowserWithAutoLogin(whole(site, url));
                    return;
                }

                await site.openInAppWithAutoLogin(whole(site, url));
            },
        }];
    }
}

that.CoreContentLinksDelegate.registerHandler(new AtyOksigeniaPageLinks());
