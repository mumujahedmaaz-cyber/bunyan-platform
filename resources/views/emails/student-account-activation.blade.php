<!doctype html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>تفعيل حسابك في منصة بنيان</title>
</head>
<body style="margin:0;background:#100d0c;color:#f4ead5;font-family:Tahoma,Arial,sans-serif;line-height:1.9;direction:rtl;text-align:right">
<table role="presentation" width="100%"><tr><td align="center" style="padding:32px 16px">
<table role="presentation" width="100%" style="max-width:580px;background:#211a17;border-radius:12px;border-top:5px solid #d35400"><tr><td style="padding:32px">
    <p style="font-size:26px;font-weight:bold;margin:0 0 12px">منصة بُنيان</p>
    <h1 style="font-size:22px;margin:0 0 16px">أهلاً بك {{ $studentName }}</h1>
    <p>تم تأكيد انضمامك @if($bootcampTitle) إلى <strong>{{ $bootcampTitle }}</strong> @else إلى المعسكر @endif وإنشاء حسابك تلقائياً على منصة بنيان.</p>
    <p>لتفعيل حسابك واختيار كلمة المرور الخاصة بك ومتابعة تقدمك وسلسلة الالتزام وشهاداتك، اضغط على الرابط التالي:</p>
    <p style="margin:24px 0">
        <a href="{{ $activationUrl }}" style="display:inline-block;background:#d35400;color:#ffffff;padding:12px 24px;border-radius:8px;text-decoration:none;font-weight:bold">
            تعيين كلمة المرور والدخول للمنصة
        </a>
    </p>
    <p dir="ltr" style="overflow-wrap:anywhere;text-align:left;font-size:13px;color:#b8a89b">{{ $activationUrl }}</p>
    <p style="font-size:13px;color:#b8a89b">هذا الرابط خاص بك وصالح لمرة واحدة فقط. إذا لم تطلب هذا الإيميل يمكنك تجاهله بأمان.</p>
    <p style="color:#b8a89b;margin-top:24px">فريق بُنيان · نبني الأثر معاً</p>
</td></tr></table>
</td></tr></table>
</body>
</html>
