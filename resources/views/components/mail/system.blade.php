<x-mail.layout>
<p>Hi,</p>

{!! Illuminate\View\Compilers\BladeCompiler::render($body, $data) !!}

<small>This is an automated message sent from {{ config('app.name') }}</small>
</x-mail.layout>
