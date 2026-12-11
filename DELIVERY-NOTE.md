# تسليم: معرض المكوّنات (كريمة، migrations 2026_12_11_50)

1. فكّوا الزيب على جذر المشروع (كله ملفات جديدة ما عدا `docs/status.md` اللي بيتعدّل بسكربت).
2. `apply-components-gallery.ps1`: فحص للقراءة بس، بيتأكد إن الملفات وصلت وبيقول لو `bootstrap/app.php` لسه مسجّلش الراوتس.
3. `apply-components-gallery-status.ps1`: بيحدّث سطر كريمة في `docs/status.md` (لازم يطابق مرة واحدة وإلا بيوقف من غير ما يكتب).
4. سجّلوا في `bootstrap/app.php`: `web: [__DIR__.'/../routes/web.php', __DIR__.'/../routes/components.php'],`
5. شغّلوا `php vendor\bin\phpunit --filter=ComponentsGallery` ثم الباقي. **الاختبارات ما اتشغّلتش عندي.**
6. افتحوا `/components` كأدمن وجرّبوا زر اتجاه العرض (RTL/LTR) وفلتر الأولوية وإعادة فتح الـmodal.

التفاصيل ومطابقة الملفات واللي اتشال: `docs/handoff/components.md`.
