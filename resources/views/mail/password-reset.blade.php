<div style="font-family:system-ui,sans-serif;font-size:15px;line-height:1.5;color:#171A2E">
    <h2 style="margin:0 0 12px">{{ __('site.auth.mail_reset_subject', ['brand' => __('site.brand')]) }}</h2>
    <p style="margin:0 0 12px">{{ $name !== '' ? __('site.auth.mail_reset_hello', ['name' => $name]) : __('site.auth.mail_reset_hello_anyone') }}</p>
    <p style="margin:0 0 16px">{{ __('site.auth.mail_reset_body') }}</p>
    <p style="margin:0 0 16px"><a href="{{ $url }}" style="display:inline-block;padding:10px 18px;background:#2F7D5B;color:#fff;border-radius:10px;font-weight:700;text-decoration:none">{{ __('site.auth.mail_reset_button') }}</a></p>
    <p style="margin:0 0 12px;color:#4A4F6A">{{ __('site.auth.mail_reset_expires', ['minutes' => $minutes]) }} {{ __('site.auth.mail_reset_ignore') }}</p>
    <p style="margin:0;font-size:13px;color:#4A4F6A">{{ __('site.auth.mail_reset_link') }}<br><a href="{{ $url }}" style="word-break:break-all">{{ $url }}</a></p>
</div>
