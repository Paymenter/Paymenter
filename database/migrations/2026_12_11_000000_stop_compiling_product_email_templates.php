<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const OLD = 'Illuminate\View\Compilers\BladeCompiler::render($service->product->email_template,';

    private const NEW = 'App\Support\Placeholders::fill($service->product->email_template,';

    /**
     * Existing installs keep their seeded template, so swap the call in place to leave other edits alone.
     */
    public function up(): void
    {
        $this->swap(self::OLD, self::NEW);
    }

    public function down(): void
    {
        $this->swap(self::NEW, self::OLD);
    }

    private function swap(string $from, string $to): void
    {
        $template = DB::table('notification_templates')->where('key', 'new_server_created')->first();

        if ($template && str_contains($template->body, $from)) {
            DB::table('notification_templates')->where('id', $template->id)->update([
                'body' => str_replace($from, $to, $template->body),
            ]);
        }
    }
};
