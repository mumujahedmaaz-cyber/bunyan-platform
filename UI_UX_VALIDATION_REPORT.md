# بنيان — تقرير إعادة بناء الواجهة والتحقق

التاريخ: 23 أكتوبر 2026. الفرع: `codex/arabic-dark-reconstruction`.

## النتيجة والنطاق

تطبيق هوية Contemporary Arabic · Dark Edition وفق BRAND_UI_UX_SPEC.md، مع إعادة تركيب الرئيسية واكتشاف البرامج وصفحة التقديم ومساحة الإدارة ومحرر الأسئلة. بقي Laravel وBlade وVite والتوجيه والصلاحيات والإصدارات التاريخية للنماذج كما هي. لم تُضف مكتبات أو تُنفذ هجرة بيانات أو عملية نشر. التغييرات محلية وقابلة للمراجعة في Git؛ حُفظت نسخة استرداد من الموارد السابقة في مجلد النظام المؤقت باسم bunyan-ui-before-20261022.zip.

التصميم يضع احتياجات المتعلم أولًا: اكتشاف تجربة مناسبة، معرفة حالة التسجيل، ثم تقديم طلب واضح. الإدارة تبدأ بالإجراءات التشغيلية، وتجمع أدوات الدفعة في سياق واحد. الخلفية الفحمية الدافئة والرسم الهندسي الأصلي والخط العربي تعطي هوية مستقلة؛ الأسطح اليومية هادئة للحفاظ على وضوح البيانات.

## النظام البصري المنفذ

| الوظيفة | القيمة |
| --- | --- |
| Canvas | `#100d0c` |
| Surfaces 1 / 2 / 3 | `#171210` / `#211a17` / `#2b211d` |
| Borders | `#3a2b25` |
| Sand / primary text | `#f4ead5` |
| Brown / stone | `#5d4037` / `#9e9e9e` |
| Secondary text | `#b8a89b` |
| Action / hover | `#d35400` / `#e66b1a`، بنص `#100d0c` |
| Accent text | `#edaa78` |
| Focus ring | `#f4c28f` |
| Success text / background / border | `#a8c6a0` / `#1d2a20` / `#415b43` |
| Danger text / background / border | `#f0aaa0` / `#321d1b` / `#70403a` |
| Warning text / background | `#e7b77b` / `#302419` |

Alexandria بأوزان 400–800 للعربية واللاتينية، مع Tahoma/Arial كبدائل. أحجام متدرجة للعناوين والنصوص، وعزل اتجاه الرموز والروابط والحقول التقنية. أيقونات SVG خطية موحدة في مكون Blade مشترك، دون حزمة إضافية. الحواف 6–12px بحسب المكون، والأزرار بارتفاع أدنى 44px والحقول 46px. الانتقالات الصغيرة 160–180ms، وانتقالات البطاقات والقائمة 200–220ms ودخول العناوين 320ms. يعطل prefers-reduced-motion الحركات والتمرير السلس.

المصادر الأساسية: `resources/css/ui.css`، `resources/js/app.js`، `resources/js/schema-editor.js`، `resources/views/components/icon.blade.php`.

## التغييرات في التجربة

- الرئيسية: مقدمة عربية جديدة، رسم هندسي أصلي، ثلاثة مداخل للمسارات، بحث وتصفيات بحسب النوع وإتاحة التسجيل، عداد نتائج وحالة عدم وجود نتائج وإعادة ضبط. الأرقام والمحتوى من المصادر الفعلية.
- التقديم: ملخص برنامج بجوار النموذج على المكتب، تسلسل واضح للتقديم وتأكيد البريد والمراجعة، تجميع حقول أفضل وتكديس على الجوال؛ الحقول الديناميكية والتقييمات محفوظة.
- الإدارة: قائمة RTL مجمعة، حالة نشطة، طي على المكتب، قائمة جوال مع خلفية وإغلاق Escape وحصر التركيز وإعادته. عناوين وسياق واضح لكل مساحة.
- البرامج والدفعات: سجلات بعرض المساحة، إنشاء داخل قسم قابل للفتح، بحث محلي واضح النطاق في سجلات الصفحة الحالية، جداول قابلة للتمرير بلوحة المفاتيح.
- محرر التسجيل: تحرير مرئي للنص والنوع والإلزامية والإرشاد والخيارات والمعرف، إضافة وإزالة أسئلة المسودة، منع تكرار المعرفات، مع الاحتفاظ بوضع JSON المتقدم وبيانات الأسئلة الإضافية. النشر يستخدم عقد الخادم الحالي ويحفظ الإصدارات التاريخية.
- المعسكر: التسليمات والطلاب قبل الصدارة والمنهاج، تنقل داخلي مباشر، حالة فراغ للطلاب، وتمرير الجداول داخل حدود الصفحة.
- التقييمات: حفظ صريح بعد تعديل الحقول بدل إرسال النموذج فور تغيير مربع الاختيار.
- الشهادات: تصحيح خلل سابق كان يعرض `active` كمبطلة، وتفعيل التصفية الفعلية مع إبقاء معاملات التصفية عند التنقل بين الصفحات. لا تغيير لدلالات الإصدار والإبطال.
- الحالات العامة: دخول بتكوين جديد، شهادة سارية وغير موجودة، تأكيد الطلب والرابط المنتهي، وقوالب أخطاء 403/404/419/429/500/503 موحدة.
- النماذج: تسميات وصول للحقول القديمة، أخطاء بجوار الحقول مع aria-invalid، التركيز على أول خطأ، إعلان النجاح والفشل، وحالة إرسال تمنع النقر المتكرر.

## الفحص البصري الفعلي

استخدم المتصفح المدمج على التطبيق المحلي. التقطت صورًا قبل التحرير ثم راجعت النتائج تدريجيًا. المقاسات الأساسية: 1440×1000 و768×1024 و390×844. لا تعني هذه المراجعة أن كل حالة لكل صفحة اختُبرت عند كل مقاس.

| الشاشة | التحقق الفعلي |
| --- | --- |
| الرئيسية `/` | مكتب وجوال؛ المقدمة، البرامج، البحث والتصفية والفراغ وإعادة الضبط، قائمة الجوال ونموذج المشاركة |
| تفاصيل الورشة والتقديم | مكتب وجوال؛ الحقول الديناميكية والتكوين المتجاوب |
| `/verify` و`/verify/sample` | بوابة البحث وشهادة سارية؛ فحص رمز غير موجود والانتقال إلى حالة إعادة المحاولة |
| `/applications/verify/ui-qa-invalid-token` | حالة رابط تحقق غير صالح، عرض لوحي |
| `/admin/login` | مكتب وجوال؛ تسجيل الدخول والخروج الحقيقي، واتجاه الحقول والتركيز |
| `/admin` | مكتب؛ شريط الحالة والمؤشرات، البحث في الجدول وحالة عدم وجود نتائج |
| `/admin/programs` و`/admin/runs` | مكتب؛ فتح إنشاء، تحقق الحقول، إنشاء سجلات تجريبية وحفظها |
| `/admin/runs/3` | مكتب ولوحي؛ نشر أسئلة حقيقية، معرف مكرر مرفوض، التنقل بين المحرر المرئي وJSON |
| `/admin/runs/1/applications` | مكتب؛ الإجابات التاريخية وتصفية طلبات الفرز وحالة الفراغ |
| `/admin/runs/2/bootcamp` | مكتب وجوال؛ التسليمات والطلاب والمنهاج والجلسات وحالات الفراغ |
| `/admin/reviews` | مكتب؛ الحالة الفارغة وأدوات التصفية |
| `/admin/certificates` | مكتب؛ الحالة الصحيحة وتصفية المبطلة إلى صفر نتائج |
| `/admin/inquiries` | مكتب وجوال؛ عرض السجل وحقول المتابعة، التمرير داخل الجدول، القائمة الجانبية |
| مسار غير موجود | صفحة 404 الداكنة مع طرق الرجوع |

تم إصلاح تداخل القائمة مع مساحة الإدارة أثناء التنفيذ، وتصحيح تجاوز أفقي صغير لخلفية المقدمة على الجوال. القياس بعد الإصلاح: scrollWidth=375 عند innerWidth=390 في الرئيسية والمعسكر، و390 في الدخول وطلبات التواصل. الجداول العريضة تتمرر داخل مناطقها.

## الوصول والتباين

قياس WCAG باستخدام معادلة luminance للرموز المحددة:

| الزوج | النسبة |
| --- | --- |
| النص الأساسي / الخلفية | 16.20:1 |
| النص الثانوي / surface-2 | 7.44:1 |
| نص الزر الداكن / البرتقالي | 4.64:1 |
| التركيز / surface-2 | 10.58:1 |
| النجاح / خلفيته | 8.01:1 |
| الخطأ / خلفيته | 8.26:1 |

اختُبرت حالة التركيز، إرسال عناصر بلوحة المفاتيح، Shift+Tab داخل قائمة الإدارة ثم Escape وإعادة التركيز إلى المشغل. جرى التحقق من Alexandria في الأنماط المحسوبة. فحص وحدة تحكم المتصفح في نهاية جولة الإدارة أعاد قائمة خالية من التحذيرات والأخطاء. هذه مراجعة مركزة وليست شهادة امتثال WCAG شاملة.

## الاختبارات والنتائج

- `npm run build`: نجح بعد آخر تعديل. CSS النهائي 88.38kB (18.60kB gzip)، وJavaScript 11.54kB (4.14kB gzip).
- `php artisan view:cache`: نجح.
- `php vendor/bin/pint --dirty --format agent`: passed.
- `git diff --check`: نجح؛ تحذير تحويل CRLF إلى LF غير حاجب.
- `node --test tests/Unit/SchemaEditor.test.mjs`: 4/4 ناجحة؛ حفظ البيانات الإضافية والمعرفات، رفض JSON غير صالح، عدم تغيير الأسئلة الأخرى، وترميز العربية.
- `php vendor/phpunit/phpunit/phpunit tests/Feature/PublicPortalAndMetricsTest.php tests/Feature/AdminDashboardAndFormVersioningTest.php tests/Feature/BootcampAdminAndGraduationTest.php tests/Feature/StaffAuthorizationAndEligibilityTest.php`: الاختبارات الـ25 القائمة نجحت. عند إضافة اختبار الشهادات فشلت بيانات الإعداد أولًا لأن إبطال الشهادة يتطلب سببًا وتاريخًا ومنفذًا؛ أضيفت تلك البيانات ثم أُعيد ملف StaffAuthorizationAndEligibilityTest كاملًا: 5/5 ناجحة، 39 assertions. بذلك اجتازت الاختبارات الـ26 المختلفة المشمولة، مع الاختبار الجديد للحالة والتصفية والفلاتر غير المعروفة.
- اختبارات PHP استخدمت قاعدة الاختبار المعزولة `bunyan_audit_disposable_testing`؛ احتاج تشغيلها إلى صلاحية قراءة اعتماديات PHP خارج قيود التنفيذ الافتراضية. لم يُستخدم اختبار حذف على بيانات التطبيق.

## بيانات التحقق المحلية

أُنشئ برنامج مخفي باسم «اختبار واجهة بنيان — برنامج غير منشور» وslug `ui-qa-oct22` ودفعة مسودة `UI-QA-OCT22` (رقم 3)، ونُشر لها نموذج تجريبي من ثلاثة أسئلة. بقيت هذه البيانات محليًا للمراجعة ولم يُحذف أي سجل. البرامج المنشورة ذات الأسماء التجريبية القديمة بقيت كما هي. لم تُنشر المنصة ولم تُغيّر الأسرار.

## الأدلة المرئية

المجلد: `C:/Users/tftec/.codex/visualizations/2026/10/22/01a1641f-c9ca-71a0-b001-9283ca937909/`.

- قبل: `before-home-desktop.png`، `before-home-mobile.png`، `before-admin-desktop.png`.
- بعد: `after-home-desktop.png`، `after-home-mobile.png`، `after-admin-desktop.png`، `after-schema-tablet.png`، `after-login-desktop.png`، `after-login-mobile.png`.

## الحدود المتبقية

- لم يتحقق تكبير المتصفح الفعلي إلى 200%: اختصار التكبير في المتصفح المدمج لم يغير قياسات viewport/DPR. اختُبر إعادة التدفق بأحجام شاشة مختلفة، لكنه لا يعادل اختبار التكبير الكامل.
- لم تُختبر قارئات شاشة فعلية أو Safari/Firefox أو أجهزة لمس مادية. تقليل الحركة متحقق من تنفيذ CSS/JS، دون تغيير إعداد نظام المستخدم.
- لم تُرسل رسائل اختبار خارجية عبر البريد أو Telegram، ولم تُجرَ قرارات قبول/إبطال على أشخاص حقيقيين. تحمي الاختبارات المعزولة المسارات الأساسية؛ التسليم الخارجي يحتاج بيئة تكامل.
- راجعت حالات الفراغ المتاحة. لم تُملأ جميع الجداول الكبيرة ببيانات مصطنعة، ولم تُستعرض حالة شهادة مبطلة أو تحقق بريد ناجح في المتصفح؛ يغطي الاختبار السلوك، لكنهما غير موثقتين بصريًا هنا. قوالب أخطاء غير 404 جرى تجميعها ولم تُستحث أعطال الخادم لإظهارها.
- بقي تحذير البناء السابق عن حزمة fontaine الاختيارية لتحسين بدائل الخطوط؛ لا يمنع البناء. Alexandria يُحمّل من Google Fonts، لذلك يحتاج الاتصال الخارجي وتوجد خطوط بديلة عند تعذره.
- البحث المضاف إلى الجداول محلي للسجلات الموجودة في الصفحة، ويصرّح بذلك؛ ليس بحثًا شاملًا في قاعدة البيانات.
- قالب Laravel الترحيبي غير المربوط بمسار بقي دون تعديل. الشاشات المربوطة بالتطبيق تستخدم النظام الداكن.

## المراجع

المراجع البحثية المسجلة في UI_UX_BRIEF.md: [Coursera](https://www.coursera.org/professional-certificates)، [Maven](https://maven.com/)، [Linear](https://linear.app/features)، للاستلهام من تنظيم الاكتشاف ومساحة العمل دون نسخ الهوية. توثيق التنفيذ: [Laravel 13 Query Builder](https://laravel.com/framework/docs/13.x/queries) و[Laravel pagination](https://github.com/laravel/docs/blob/13.x/pagination.md). لا توجد دراسة مستخدمين أو بيانات استخدام تثبت تحسنًا كميًا.

## Release preparation follow-up — 2026-10-23

Integrated the supplied `new images` assets as responsive WebP artwork in the hero, catalog introduction and community section. Source JPGs remain untouched; the fourth, closely related stepped composition is retained as an alternative rather than repeating similar illustrations throughout the interface. Runtime files live in public/images (480/960/1440px). Hero bytes: 10,576 / 27,630 / 49,554. Secondary artwork is lazy-loaded and all images have dimensions and decorative empty alt text. Browser inspection confirmed all three images loaded, catalog filters still changed 4 records to 2 workshop records, and the mobile hero selected its 480px source. Desktop 1440px had scrollWidth 1425; mobile 390px had scrollWidth 375, without page overflow. Desktop, mobile and secondary section screenshots were inspected; screenshot evidence includes release-home-desktop.png and release-home-mobile.png in the evidence folder above.

Release validation: full PHP suite 108/108 passed with 860 assertions; JavaScript suite 4/4 passed; Vite build, Blade cache, route cache compilation, Pint and diff whitespace checks passed. npm audit reported zero vulnerabilities and Composer --no-dev audit returned no advisories or abandoned packages. Removed the unused Instrument Sans download from Vite; the final build no longer emits its optional fontaine warning.

Prepared .env.production.example without secrets and added an Ubuntu/Proxmox handoff to README.md: Nginx/FPM, fresh MySQL database, environment, release/rollback procedure, scheduler, custom outbox consumer, mail, backups and launch gates. No production server was accessed or changed. The repository remains a local working tree awaiting review and a release commit. Actual VM/Ubuntu version, domain/DNS/TLS, production mail and automation delivery, fresh database provisioning and backup restore remain launch gates. This is ready for staging deployment preparation, not a claim of a live verified production environment.
