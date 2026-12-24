<?php

namespace Tests\Feature;

use App\Mail\Mail;
use App\Models\NotificationTemplate;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProductEmailTemplateTest extends TestCase
{
    use RefreshDatabase;

    private function renderActivationMail(string $emailTemplate, array $data = []): string
    {
        $product = $this->createProduct(['email_template' => $emailTemplate]);
        $service = Service::factory()->create([
            'user_id' => User::factory()->create()->id,
            'plan_id' => $product->plan->id,
            'product_id' => $product->product->id,
            'status' => Service::STATUS_ACTIVE,
        ]);

        $template = NotificationTemplate::where('key', 'new_server_created')->firstOrFail();

        return (new Mail($template, array_merge($data, ['service' => $service])))->render();
    }

    public function test_placeholders_are_filled(): void
    {
        $html = $this->renderActivationMail('Product {{ $service->product->name }}, login {{ $username }}', ['username' => 'alice']);

        $this->assertStringContainsString('Product Test Product, login alice', $html);
    }

    public function test_blade_and_php_in_the_snippet_are_not_executed(): void
    {
        $html = $this->renderActivationMail(
            "{{ str_repeat('Z', 12) }}\n\n@php echo str_repeat('Q', 12); @endphp\n\n{!! str_repeat('R', 12) !!}"
        );

        $this->assertStringNotContainsString(str_repeat('Z', 12), $html);
        $this->assertStringNotContainsString(str_repeat('Q', 12), $html);
        $this->assertStringNotContainsString(str_repeat('R', 12), $html);
    }

    public function test_hidden_attributes_and_html_are_not_output(): void
    {
        $html = $this->renderActivationMail('Hash: {{ $service->user->password }} Note: {{ $note }}', ['note' => '<b>bold</b>']);

        $this->assertStringContainsString('Hash:', $html);
        $this->assertStringNotContainsString('$2y$', $html);
        $this->assertStringNotContainsString('<b>bold</b>', $html);
    }

    public function test_migration_updates_a_previously_seeded_template(): void
    {
        $template = NotificationTemplate::where('key', 'new_server_created')->firstOrFail();
        $old = str_replace('App\Support\Placeholders::fill(', 'Illuminate\View\Compilers\BladeCompiler::render(', $template->body);
        DB::table('notification_templates')->where('id', $template->id)->update(['body' => "Edited by admin\n" . $old]);

        $migration = require database_path('migrations/2026_12_11_000000_stop_compiling_product_email_templates.php');
        $migration->up();

        $body = DB::table('notification_templates')->where('id', $template->id)->value('body');
        $this->assertStringStartsWith('Edited by admin', $body);
        $this->assertStringNotContainsString('BladeCompiler', $body);
        $this->assertStringContainsString('App\Support\Placeholders::fill($service->product->email_template,', $body);
    }
}
