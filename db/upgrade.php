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

/**
 * Upgrade steps of local_chatwootsync.
 *
 * @package    local_chatwootsync
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade local_chatwootsync.
 *
 * @param int $oldversion Version installed before this upgrade.
 * @return bool
 */
function xmldb_local_chatwootsync_upgrade($oldversion) {
    if ($oldversion < 2026120900) {
        // Shared secret of the new Chatwoot webhook (opt-in / opt-out).
        \local_chatwootsync\webhook::get_secret();
        upgrade_plugin_savepoint(true, 2026120900, 'local', 'chatwootsync');
    }
    return true;
}
