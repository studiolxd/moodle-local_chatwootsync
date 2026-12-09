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

namespace local_chatwootsync;

/**
 * Incoming webhook from Chatwoot: records a WhatsApp opt-in or opt-out on the contact.
 *
 * A Chatwoot automation rule ("Send webhook event") posts the conversation to
 * /local/chatwootsync/webhook.php?action=optin|optout&key=SECRET. Chatwoot cannot add headers to those
 * requests, so the shared secret travels in the query string and is compared in constant time.
 *
 * @package    local_chatwootsync
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class webhook {
    /** @var string Action that records an opt-in. */
    public const ACTION_OPTIN = 'optin';

    /** @var string Action that records an opt-out. */
    public const ACTION_OPTOUT = 'optout';

    /** @var int Largest request body accepted, in bytes: a conversation payload is a few kilobytes. */
    public const MAX_BODY_LENGTH = 1048576;

    /** @var int Length of the generated shared secret. */
    private const SECRET_LENGTH = 48;

    /**
     * The shared secret of the webhook, generated on first use.
     *
     * @return string
     */
    public static function get_secret(): string {
        $secret = (string) get_config('local_chatwootsync', 'webhook_secret');
        if ($secret === '') {
            $secret = random_string(self::SECRET_LENGTH);
            set_config('webhook_secret', $secret, 'local_chatwootsync');
        }
        return $secret;
    }

    /**
     * URL to configure in the Chatwoot automation rule for an action.
     *
     * @param string $action One of the ACTION_* constants.
     * @return \moodle_url
     */
    public static function get_url(string $action): \moodle_url {
        return new \moodle_url('/local/chatwootsync/webhook.php', ['action' => $action, 'key' => self::get_secret()]);
    }

    /**
     * Handle one request.
     *
     * @param string $method HTTP method.
     * @param string $action Requested action.
     * @param string $key Shared secret sent by Chatwoot.
     * @param string $body Raw request body.
     * @param chatwoot_client|null $client API client; a new one when null (tests pass their own).
     * @return array [HTTP status, response data]
     */
    public static function handle(
        string $method,
        string $action,
        string $key,
        string $body,
        ?chatwoot_client $client = null
    ): array {
        if (strtoupper($method) !== 'POST') {
            return [405, ['error' => 'method_not_allowed']];
        }
        $secret = (string) get_config('local_chatwootsync', 'webhook_secret');
        if ($secret === '' || !hash_equals($secret, $key)) {
            return [401, ['error' => 'unauthorized']];
        }
        if ($action !== self::ACTION_OPTIN && $action !== self::ACTION_OPTOUT) {
            return [400, ['error' => 'invalid_action']];
        }
        if (strlen($body) > self::MAX_BODY_LENGTH) {
            return [413, ['error' => 'payload_too_large']];
        }
        $data = json_decode($body, true);
        if (!is_array($data)) {
            return [400, ['error' => 'invalid_json']];
        }
        if (!self::is_configured()) {
            return [503, ['error' => 'not_configured']];
        }
        $contactid = self::extract_contact_id($data);
        if ($contactid === null) {
            // Not an error for Chatwoot: there is nothing to retry.
            return [200, ['ok' => true, 'ignored' => 'no_contact_id']];
        }

        try {
            $client = $client ?? new chatwoot_client();
            $client->set_optin_state($contactid, $action === self::ACTION_OPTIN);
        } catch (\Throwable $e) {
            debugging(
                'Chatwoot webhook ' . $action . ' failed for contact ' . $contactid . ': ' . $e->getMessage(),
                DEBUG_DEVELOPER
            );
            return [502, ['error' => 'chatwoot_update_failed']];
        }

        return [200, ['ok' => true, 'action' => $action, 'contact_id' => $contactid]];
    }

    /**
     * Whether an opt-in or opt-out would change anything: at least one label or attribute is chosen in the settings.
     *
     * @return bool
     */
    public static function is_configured(): bool {
        foreach (['label_optin', 'label_optout', 'attr_opt_in', 'attr_opt_in_at', 'attr_opt_out', 'attr_opt_out_at'] as $name) {
            if ((string) get_config('local_chatwootsync', $name) !== '') {
                return true;
            }
        }
        return false;
    }

    /**
     * The contact of the conversation in a Chatwoot webhook payload.
     *
     * @param array $data Decoded payload.
     * @return int|null Contact ID, or null when the payload has none.
     */
    public static function extract_contact_id(array $data): ?int {
        $candidates = [
            $data['meta']['sender']['id'] ?? null,
            $data['contact_inbox']['contact_id'] ?? null,
            $data['conversation']['meta']['sender']['id'] ?? null,
            $data['conversation']['contact_inbox']['contact_id'] ?? null,
        ];
        foreach ($candidates as $candidate) {
            if ((is_int($candidate) || (is_string($candidate) && ctype_digit($candidate))) && (int) $candidate > 0) {
                return (int) $candidate;
            }
        }
        return null;
    }
}
