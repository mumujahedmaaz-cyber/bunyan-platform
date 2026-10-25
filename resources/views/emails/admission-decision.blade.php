<!doctype html>
<html lang="ar" dir="rtl">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>نتيجة طلبك — بُنيان</title></head>
<body style="margin:0;background:#100d0c;color:#f4ead5;font-family:Tahoma,Arial,sans-serif;line-height:1.9;direction:rtl;text-align:right">
<table role="presentation" width="100%"><tr><td align="center" style="padding:32px 16px">
<table role="presentation" width="100%" style="max-width:580px;background:#211a17;border-radius:12px;border-top:5px solid #d35400"><tr><td style="padding:32px">
<p style="font-size:28px;font-weight:bold">بُنيان</p>
<h1 style="font-size:24px">{{ $title }}</h1>
<p>{{ $decision }}</p>
@if($url)
<p><a href="{{ $url }}" style="color:#f4c28f">متابعة القبول والدخول</a></p>
<p dir="ltr" style="overflow-wrap:anywhere;text-align:left">{{ $url }}</p>
<p>هذا الرابط خاص بك، يرجى عدم مشاركته.</p>
@endif
@if($onboardingToken)
<p>رمز ربط حسابك بتيليجرام عبر بوت سداد:</p>
<p dir="ltr" style="overflow-wrap:anywhere;text-align:left">{{ $onboardingToken }}</p>
<p>احتفظ به لاستخدامه في خطوة الربط، ولا تشاركه مع الآخرين.</p>
@endif
@if($expiresAt)
<p>تنتهي صلاحية الرابط أو الرمز في <bdi>{{ $expiresAt }}</bdi>.</p>
@endif
<p style="color:#b8a89b">فريق بُنيان · نبني الأثر معًا</p>
</td></tr></table>
</td></tr></table>
</body></html>
