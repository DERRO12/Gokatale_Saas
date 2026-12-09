@php $name = \App\Models\PlatformSetting::read('platform_name'); $wa = preg_replace('/\D/', '', (string) \App\Models\PlatformSetting::read('support_whatsapp', '')); @endphp
<!DOCTYPE html>
<html><body style="margin:0;background:#f6f8f7;font-family:Segoe UI,Arial,sans-serif;color:#13201c">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#f6f8f7;padding:24px 0"><tr><td align="center">
  <table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#fff;border-radius:14px;overflow:hidden;border:1px solid #e3e8e5">
    <tr><td style="background:#0b7a4b;background:linear-gradient(135deg,#064e3b,#0b7a4b 60%,#0d9488);padding:20px 28px;color:#fff;font-size:20px;font-weight:700">{{ $name }}</td></tr>
    <tr><td style="padding:28px;font-size:15px;line-height:1.6">
      <h1 style="font-size:20px;margin:0 0 14px">{{ $subject }}</h1>
      {!! $body !!}
    </td></tr>
    <tr><td style="padding:16px 28px;border-top:1px solid #e3e8e5;font-size:13px;color:#6b7a74">
      Questions? Reply to this email{!! $wa ? ' or <a href="https://wa.me/'.$wa.'" style="color:#0b7a4b">chat with us on WhatsApp</a>' : '' !!}.
    </td></tr>
  </table>
</td></tr></table>
</body></html>
