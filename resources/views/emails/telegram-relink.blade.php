<!doctype html>
<html lang="ar" dir="rtl">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>إعادة ربط حساب تيليجرام — بُنيان</title></head>
<body style="margin:0;background:#100d0c;color:#f4ead5;font-family:Tahoma,Arial,sans-serif;line-height:1.9;direction:rtl;text-align:right">
<table role="presentation" width="100%"><tr><td align="center" style="padding:32px 16px">
<table role="presentation" width="100%" style="max-width:580px;background:#211a17;border-radius:12px;border-top:5px solid #d35400"><tr><td style="padding:32px">
<p style="font-size:28px;font-weight:bold;margin:0 0 12px">بُنيان</p>
<h1 style="font-size:22px;margin:0 0 16px">رمز إعادة ربط حساب تيليجرام</h1>
<p>مرحبًا {{ $studentName }}،</p>
<p>تم إنشاء رمز خاص لإعادة ربط حسابك في تيليجرام عبر بوت سداد:</p>
<p dir="ltr" style="background:#100d0c;padding:12px 16px;border-radius:8px;overflow-wrap:anywhere;text-align:left;font-family:monospace;font-size:14px;color:#f4c28f">{{ $plainToken }}</p>
@if($botUrl)
<p><a href="{{ $botUrl }}" style="display:inline-block;background:#d35400;color:#ffffff;padding:12px 24px;border-radius:8px;text-decoration:none;font-weight:bold">فتح بوت سداد وإتمام الربط</a></p>
@endif
<p style="font-size:13px;color:#b8a89b">الرمز صالح لمدة 30 دقيقة وللاستخدام مرة واحدة فقط. إذا لم تطلب هذا الإجراء يرجى تجاهل الرسالة.</p>
<p style="color:#b8a89b">فريق بُنيان · نبني الأثر معًا</p>
</td></tr></table>
</td></tr></table>
</body></html>
