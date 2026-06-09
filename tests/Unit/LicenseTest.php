<?php

use PHPUnit\Framework\TestCase;

class LicenseTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['_wp_options'] = [];
    }

    public function test_is_pro_active_returns_false_with_no_option(): void
    {
        $this->assertFalse(Fictbase_License::is_pro_active());
    }

    private function store_signed_data(array $data): void
    {
        // Mirror what validate() does: sign the data before storing.
        $payload = ($data['status'] ?? '') . '|' . ($data['plan'] ?? '') . '|' . ($data['expires_at'] ?? '') . '|' . ($data['last_checked'] ?? '');
        $secret  = defined('AUTH_KEY') ? AUTH_KEY : wp_salt('auth');
        $data['hmac'] = hash_hmac('sha256', $payload, $secret);
        update_option(Fictbase_License::OPTION_DATA, $data);
    }

    public function test_is_pro_active_returns_true_for_active_with_future_expiry(): void
    {
        $this->store_signed_data([
            'status'       => 'active',
            'plan'         => 'pro',
            'expires_at'   => date('Y-m-d H:i:s', strtotime('+1 year')),
            'last_checked' => '',
        ]);

        $this->assertTrue(Fictbase_License::is_pro_active());
    }

    public function test_is_pro_active_returns_false_for_active_with_past_expiry(): void
    {
        $this->store_signed_data([
            'status'       => 'active',
            'plan'         => 'pro',
            'expires_at'   => date('Y-m-d H:i:s', strtotime('-1 day')),
            'last_checked' => '',
        ]);

        $this->assertFalse(Fictbase_License::is_pro_active());
    }

    public function test_is_pro_active_returns_false_for_invalid_status(): void
    {
        $this->store_signed_data([
            'status'       => 'invalid',
            'plan'         => '',
            'expires_at'   => date('Y-m-d H:i:s', strtotime('+1 year')),
            'last_checked' => '',
        ]);

        $this->assertFalse(Fictbase_License::is_pro_active());
    }

    public function test_is_pro_active_returns_false_for_expired_status(): void
    {
        $this->store_signed_data([
            'status'       => 'expired',
            'plan'         => 'pro',
            'expires_at'   => date('Y-m-d H:i:s', strtotime('+1 year')),
            'last_checked' => '',
        ]);

        $this->assertFalse(Fictbase_License::is_pro_active());
    }

    public function test_is_pro_active_returns_true_when_no_expiry_set(): void
    {
        $this->store_signed_data([
            'status'       => 'active',
            'plan'         => 'pro',
            'expires_at'   => '',
            'last_checked' => '',
        ]);

        $this->assertTrue(Fictbase_License::is_pro_active());
    }

    public function test_is_pro_active_returns_false_when_hmac_tampered(): void
    {
        // Simulate a direct DB write without the correct HMAC (nulled plugin attack).
        update_option(Fictbase_License::OPTION_DATA, [
            'status'     => 'active',
            'plan'       => 'pro',
            'expires_at' => '',
            'hmac'       => 'fakehmacdoesnotmatch',
        ]);

        $this->assertFalse(Fictbase_License::is_pro_active());
    }

    public function test_is_pro_active_returns_false_when_hmac_missing(): void
    {
        // Simulate old-format data with no HMAC (pre-HMAC install, or direct DB write).
        update_option(Fictbase_License::OPTION_DATA, [
            'status'     => 'active',
            'plan'       => 'pro',
            'expires_at' => '',
        ]);

        $this->assertFalse(Fictbase_License::is_pro_active());
    }

    public function test_get_data_returns_defaults_when_no_option(): void
    {
        $data = Fictbase_License::get_data();

        $this->assertSame('invalid', $data['status']);
        $this->assertSame('', $data['plan']);
        $this->assertSame('', $data['expires_at']);
    }

    public function test_revoke_clears_license_data(): void
    {
        update_option(Fictbase_License::OPTION_DATA, ['status' => 'active']);

        Fictbase_License::revoke();

        $this->assertFalse(get_option(Fictbase_License::OPTION_DATA, false));
    }

    public function test_validate_with_empty_key_returns_invalid(): void
    {
        $result = Fictbase_License::validate('');

        $this->assertSame('invalid', $result['status']);
        $this->assertArrayHasKey('error', $result);
    }

    public function test_validate_without_api_url_returns_invalid(): void
    {
        // FICTBASE_API_URL is not defined — must return invalid, never grant Pro.
        $result = Fictbase_License::validate('FB-TESTKEY-TESTKEY-TESTKEY');

        $this->assertSame('invalid', $result['status']);
        $this->assertArrayHasKey('error', $result);
        $this->assertFalse(Fictbase_License::is_pro_active());
    }
}
