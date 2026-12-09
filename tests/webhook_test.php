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

#[\PHPUnit\Framework\Attributes\CoversClass(\local_chatwootsync\webhook::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\local_chatwootsync\chatwoot_client::class)]
/**
 * Unit tests for the Chatwoot webhook.
 *
 * @package    local_chatwootsync
 * @copyright  2026 Studio LXD <hello@studiolxd.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers \local_chatwootsync\webhook
 * @covers \local_chatwootsync\chatwoot_client
 */
final class webhook_test extends \advanced_testcase {
    /** @var string Shared secret used by the tests. */
    private const SECRET = 'test-secret-0123456789';

    /** @var string A conversation payload as Chatwoot sends it, reduced to what the webhook reads. */
    private const PAYLOAD = '{"id":7,"meta":{"sender":{"id":42,"name":"Ana"}},"contact_inbox":{"contact_id":42}}';

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        set_config('webhook_secret', self::SECRET, 'local_chatwootsync');
        set_config('chatwoot_baseurl', 'https://chat.example.com', 'local_chatwootsync');
        set_config('chatwoot_account_id', 1, 'local_chatwootsync');
        set_config('chatwoot_token', 'token', 'local_chatwootsync');
        set_config('label_optin', 'wa_optin', 'local_chatwootsync');
        set_config('label_optout', 'wa_optout', 'local_chatwootsync');
    }

    /**
     * A client that records what the webhook asks for instead of calling Chatwoot.
     *
     * @param \Throwable|null $failure Exception to throw instead of recording.
     * @return chatwoot_client
     */
    private function get_recording_client(?\Throwable $failure = null): chatwoot_client {
        return new class ($failure) extends chatwoot_client {
            /** @var array Calls received: [contactid, optin]. */
            public array $calls = [];

            /**
             * Constructor.
             *
             * @param \Throwable|null $failure Exception to throw instead of recording.
             */
            public function __construct(
                /** @var \Throwable|null Exception to throw instead of recording. */
                private ?\Throwable $failure
            ) {
            }

            #[\Override]
            public function set_optin_state(int $contactid, bool $optin): void {
                if ($this->failure) {
                    throw $this->failure;
                }
                $this->calls[] = [$contactid, $optin];
            }
        };
    }

    public function test_secret_is_generated_once(): void {
        unset_config('webhook_secret', 'local_chatwootsync');
        $secret = webhook::get_secret();
        $this->assertSame(48, strlen($secret));
        $this->assertSame($secret, webhook::get_secret());
        $this->assertSame($secret, get_config('local_chatwootsync', 'webhook_secret'));
        $this->assertStringContainsString('key=' . $secret, webhook::get_url(webhook::ACTION_OPTOUT)->out(false));
    }

    public function test_optin_and_optout_reach_the_client(): void {
        $client = $this->get_recording_client();
        [$status, $response] = webhook::handle('POST', webhook::ACTION_OPTIN, self::SECRET, self::PAYLOAD, $client);
        $this->assertSame(200, $status);
        $this->assertSame(['ok' => true, 'action' => 'optin', 'contact_id' => 42], $response);

        [$status] = webhook::handle('POST', webhook::ACTION_OPTOUT, self::SECRET, self::PAYLOAD, $client);
        $this->assertSame(200, $status);
        $this->assertSame([[42, true], [42, false]], $client->calls);
    }

    /**
     * Requests that must be rejected before touching Chatwoot.
     *
     * @return array
     */
    public static function rejected_provider(): array {
        return [
            'GET' => ['GET', 'optin', self::SECRET, self::PAYLOAD, 405],
            'wrong secret' => ['POST', 'optin', 'nope', self::PAYLOAD, 401],
            'no secret' => ['POST', 'optin', '', self::PAYLOAD, 401],
            'unknown action' => ['POST', 'delete', self::SECRET, self::PAYLOAD, 400],
            'not JSON' => ['POST', 'optout', self::SECRET, 'hello', 400],
            'too large' => ['POST', 'optout', self::SECRET, str_repeat(' ', webhook::MAX_BODY_LENGTH + 1), 413],
        ];
    }

    /**
     * Requests rejected before reaching Chatwoot.
     *
     * @param string $method HTTP method.
     * @param string $action Action.
     * @param string $key Secret sent.
     * @param string $body Body.
     * @param int $expected Expected status.
     * @dataProvider rejected_provider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('rejected_provider')]
    public function test_rejected_requests(string $method, string $action, string $key, string $body, int $expected): void {
        $client = $this->get_recording_client();
        [$status] = webhook::handle($method, $action, $key, $body, $client);
        $this->assertSame($expected, $status);
        $this->assertSame([], $client->calls);
    }

    public function test_empty_configured_secret_rejects_everything(): void {
        set_config('webhook_secret', '', 'local_chatwootsync');
        $client = $this->get_recording_client();
        [$status] = webhook::handle('POST', 'optin', '', self::PAYLOAD, $client);
        $this->assertSame(401, $status);
        $this->assertSame([], $client->calls);
    }

    public function test_nothing_to_record_is_reported(): void {
        unset_config('label_optin', 'local_chatwootsync');
        unset_config('label_optout', 'local_chatwootsync');
        $client = $this->get_recording_client();
        [$status, $response] = webhook::handle('POST', 'optin', self::SECRET, self::PAYLOAD, $client);
        $this->assertSame(503, $status);
        $this->assertSame(['error' => 'not_configured'], $response);
        $this->assertSame([], $client->calls);
    }

    public function test_payload_without_contact_is_ignored(): void {
        $client = $this->get_recording_client();
        [$status, $response] = webhook::handle('POST', 'optin', self::SECRET, '{"event":"conversation_created"}', $client);
        $this->assertSame(200, $status);
        $this->assertSame('no_contact_id', $response['ignored']);
        $this->assertSame([], $client->calls);
    }

    public function test_chatwoot_failure_is_reported(): void {
        $client = $this->get_recording_client(new \moodle_exception('chatwoot_api_error', 'local_chatwootsync'));
        [$status, $response] = webhook::handle('POST', 'optout', self::SECRET, self::PAYLOAD, $client);
        $this->assertDebuggingCalled();
        $this->assertSame(502, $status);
        $this->assertSame(['error' => 'chatwoot_update_failed'], $response);
    }

    /**
     * Payload shapes and the contact they carry.
     *
     * @return array
     */
    public static function contact_provider(): array {
        return [
            'conversation sender' => [['meta' => ['sender' => ['id' => 5]]], 5],
            'contact inbox, as string' => [['contact_inbox' => ['contact_id' => '6']], 6],
            'nested conversation' => [['conversation' => ['meta' => ['sender' => ['id' => 7]]]], 7],
            'zero' => [['meta' => ['sender' => ['id' => 0]]], null],
            'negative' => [['meta' => ['sender' => ['id' => -3]]], null],
            'not a number' => [['meta' => ['sender' => ['id' => '7; DROP']]], null],
            'nothing' => [[], null],
        ];
    }

    /**
     * The contact is read from the payload shapes Chatwoot sends, and nothing else.
     *
     * @param array $data Payload.
     * @param int|null $expected Contact ID.
     * @dataProvider contact_provider
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('contact_provider')]
    public function test_extract_contact_id(array $data, ?int $expected): void {
        $this->assertSame($expected, webhook::extract_contact_id($data));
    }

    public function test_optin_attributes_follow_the_settings(): void {
        $this->assertSame([], chatwoot_client::optin_attributes(true));

        set_config('attr_opt_in', 'whatsapp_opt_in', 'local_chatwootsync');
        set_config('attr_opt_in_at', 'whatsapp_opt_in_at', 'local_chatwootsync');
        set_config('attr_opt_out', 'whatsapp_opt_out', 'local_chatwootsync');
        set_config('attr_opt_out_at', 'whatsapp_opt_out_at', 'local_chatwootsync');

        $optout = chatwoot_client::optin_attributes(false);
        $this->assertFalse($optout['whatsapp_opt_in']);
        $this->assertNull($optout['whatsapp_opt_in_at']);
        $this->assertTrue($optout['whatsapp_opt_out']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T/', $optout['whatsapp_opt_out_at']);

        $optin = chatwoot_client::optin_attributes(true);
        $this->assertTrue($optin['whatsapp_opt_in']);
        $this->assertNull($optin['whatsapp_opt_out_at']);
    }

    public function test_set_optin_state_against_mocked_api(): void {
        set_config('label_optin', 'wa_optin', 'local_chatwootsync');
        set_config('label_optout', 'wa_optout', 'local_chatwootsync');
        set_config('attr_opt_out', 'whatsapp_opt_out', 'local_chatwootsync');
        // Mocked responses are served last in, first out: PUT attributes, POST labels, GET labels.
        \curl::mock_response('{"payload":{"id":42}}');
        \curl::mock_response('{"payload":["wa_optout","vip"]}');
        \curl::mock_response('{"payload":["wa_optin","vip"]}');

        (new chatwoot_client())->set_optin_state(42, false);
        $this->expectNotToPerformAssertions();
    }

    public function test_unreadable_labels_never_wipe_them(): void {
        set_config('label_optin', 'wa_optin', 'local_chatwootsync');
        set_config('label_optout', 'wa_optout', 'local_chatwootsync');
        \curl::mock_response('<html>Bad gateway</html>');

        $this->expectException(\moodle_exception::class);
        (new chatwoot_client())->set_optin_state(42, false);
    }
}
