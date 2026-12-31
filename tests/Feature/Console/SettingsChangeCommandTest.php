<?php

namespace Tests\Feature\Console;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsChangeCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_list_setting_is_stored_with_its_declared_type(): void
    {
        $this->artisan('app:settings:change', [
            'key' => 'trusted_proxies',
            'value' => '["1.1.1.1/32"]',
        ])->assertSuccessful();

        $setting = Setting::where('key', 'trusted_proxies')->first();

        $this->assertNotNull($setting);
        $this->assertSame('array', $setting->type);
        // the model decodes the stored json on read
        $this->assertSame(['1.1.1.1/32'], $setting->value);
    }

    public function test_a_list_setting_rejects_a_value_that_is_not_json(): void
    {
        $this->artisan('app:settings:change', [
            'key' => 'trusted_proxies',
            'value' => '1.1.1.1/32',
        ])->assertFailed();

        $this->assertDatabaseMissing('settings', ['key' => 'trusted_proxies']);
    }

    public function test_a_plain_setting_keeps_the_string_type(): void
    {
        $this->artisan('app:settings:change', [
            'key' => 'cronjob_invoice_reminder',
            'value' => '5',
        ])->assertSuccessful();

        $setting = Setting::where('key', 'cronjob_invoice_reminder')->first();

        $this->assertNotNull($setting);
        // matches what the settings page writes for a defined setting
        $this->assertSame('string', $setting->type);
        $this->assertSame('5', (string) $setting->value);
    }
}
