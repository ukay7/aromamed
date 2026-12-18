<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>{{ $brand['name'] }}</title></head>
<body style="margin:0;padding:0;background:#fcf5f9;font-family:Arial,Helvetica,sans-serif;color:#2e1428;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#fcf5f9;padding:28px 12px;">
    <tr><td align="center">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background:#ffffff;border-radius:14px;border:1px solid #ead2e2;">
            <tr><td style="padding:26px 30px 8px;border-bottom:3px solid #8f2873;">
                <div style="font-family:Georgia,serif;font-size:24px;letter-spacing:2px;text-transform:uppercase;color:#8f2873;">{{ $brand['name'] }}</div>
                @if ($brand['tagline'])<div style="font-family:Georgia,serif;font-size:14px;color:#7d6577;margin:4px 0 14px;">{{ $brand['tagline'] }}</div>@endif
            </td></tr>
            <tr><td style="padding:24px 30px;font-size:15px;line-height:1.6;">@yield('body')</td></tr>
            <tr><td style="padding:16px 30px 24px;font-size:12px;color:#7d6577;border-top:1px solid #f0e2eb;">
                {{ implode(', ', $brand['address']) }}<br>
                @if ($brand['phone']){{ $brand['phone'] }}@endif @if ($brand['email']) · {{ $brand['email'] }}@endif
            </td></tr>
        </table>
    </td></tr>
</table>
</body>
</html>
