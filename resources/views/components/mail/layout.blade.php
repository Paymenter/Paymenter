{!! Illuminate\View\Compilers\BladeCompiler::render(config('settings.mail_header', null)) !!}
{!! Str::markdown($slot, ['allow_unsafe_links' => false]) !!}
{!! Illuminate\View\Compilers\BladeCompiler::render(config('settings.mail_footer', null)) !!}
