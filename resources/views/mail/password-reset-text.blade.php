{{-- Plain text: nothing here is HTML, so nothing is escaped (an & in the link must stay an &). --}}
{!! __('site.auth.mail_reset_subject', ['brand' => __('site.brand')]) !!}

{!! $name !== '' ? __('site.auth.mail_reset_hello', ['name' => $name]) : __('site.auth.mail_reset_hello_anyone') !!}

{!! __('site.auth.mail_reset_body') !!}

{!! $url !!}

{!! __('site.auth.mail_reset_expires', ['minutes' => $minutes]) !!} {!! __('site.auth.mail_reset_ignore') !!}
