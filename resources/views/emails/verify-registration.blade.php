<!doctype html>
<html lang="ar" dir="rtl">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>تأكيد البريد الإلكتروني — بُنيان</title></head>
<body style="margin:0;background:#100d0c;color:#f4ead5;font-family:Alexandria,Tahoma,Arial,sans-serif;line-height:1.9;direction:rtl;text-align:right">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:32px 16px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:580px;background:#211a17;border-radius:12px;border-top:5px solid #d35400"><tr><td style="padding:32px">
<p style="margin:0;color:#f4ead5;font-size:28px;font-weight:bold">بُنيان</p>
<h1 style="font-size:24px;margin:20px 0 12px">خطوة واحدة لإتمام تسجيلك</h1>
<p>مرحبًا بك في بُنيان،</p>
<p>يرجى تأكيد بريدك الإلكتروني للمتابعة وإتمام طلب التسجيل.</p>
<table role="presentation" cellpadding="0" cellspacing="0" style="margin:28px 0"><tr><td bgcolor="#d35400" style="border-radius:8px"><a href="{{ $verificationUrl }}" style="display:inline-block;padding:12px 28px;color:#100d0c;text-decoration:none;font-size:17px;font-weight:bold">تأكيد البريد الإلكتروني</a></td></tr></table>
<p style="font-size:14px">ينتهي مفعول هذا الرابط في <span dir="ltr">{{ $expiresAt }}</span>. يمكن استخدام الرابط مرة واحدة فقط.</p>
<p style="font-size:14px">إذا لم يعمل الزر، انسخ الرابط التالي والصقه في متصفحك:</p>
<p dir="ltr" style="font-size:13px;overflow-wrap:anywhere;word-break:break-all;text-align:left"><a href="{{ $verificationUrl }}" style="color:#f4c28f">{{ $verificationUrl }}</a></p>
<p style="border-top:1px solid #3a2b25;padding-top:20px;margin-top:28px;font-size:13px;color:#b8a89b">إذا لم تطلب التسجيل، يمكنك تجاهل هذه الرسالة بأمان. لا تشارك رابط التأكيد مع الآخرين.</p>
</td></tr></table>
<p style="font-size:12px;color:#b8a89b">فريق بُنيان · نبني الأثر معًا</p>
</td></tr></table>
</body>
</html>
