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
 * Endpoint of the Chatwoot webhook: opt-in or opt-out of WhatsApp communications.
 *
 * Configure it in a Chatwoot automation rule ("Send webhook event"); the URLs, secret included, are on the
 * settings page of the plugin.
 *
 * @package    local_chatwootsync
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:ignore moodle.Files.RequireLogin.Missing -- Called by Chatwoot, authenticated by the shared secret.
define('NO_MOODLE_COOKIES', true);
define('NO_DEBUG_DISPLAY', true);

// Under a development symlink __DIR__ is the real path, outside Moodle: fall back to the web root.
require((is_file(__DIR__ . '/../../config.php') || empty($_SERVER['DOCUMENT_ROOT']))
    ? __DIR__ . '/../../config.php'
    : rtrim($_SERVER['DOCUMENT_ROOT'], '/') . '/config.php');

$action = optional_param('action', '', PARAM_ALPHA);
$key = optional_param('key', '', PARAM_RAW_TRIMMED);
$body = (string) file_get_contents('php://input', false, null, 0, \local_chatwootsync\webhook::MAX_BODY_LENGTH + 1);

[$status, $response] = \local_chatwootsync\webhook::handle($_SERVER['REQUEST_METHOD'] ?? '', $action, $key, $body);

http_response_code($status);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode($response);
