# تسليم نهائي: الملفات والتغطية

> سجل تاريخي للّقطة الأصلية، مش تعليمات للنسخة الحالية. راجع [حالة المشروع](../status.md) قبل الاعتماد على تفاصيله.

| الملف | النوع | بيتغطى بـ |
|---|---|---|
| `apply-nour-final.ps1` | سكريبت تعديل 16 تعديل على `docs/qa/qa-signoff.md` و`archive/qa-incomplete-triage.md` و`docs/handoff/qa.md` (idempotent، `-DryRun`، بيشتغل سواء اتطبّق `apply-nour-update.ps1` أو لا) | محاكاة Python من الحالتين مرتين (مش PowerShell فعلي). مفيش اختبار phpunit: ده دوكس بس |
| `apply-nour-final-status.ps1` | صف نور في `docs/status.md` | نفس الشيء |
| الدوكس اللي بتتعدّل | الأرقام الرسمية: Tests 1325، Assertions 8824، Incomplete 42، Risky 0 (تشغيل 20:48 EET) | `PermissionMatrixTest` + `OpenDecisionsTest` + `UploadLimitsTest` بيدّوا الـ42 |

وقفت عند: التعديلات كلها مكتوبة ومحاكاة. **الناقص:** تشغيل `-DryRun` على PowerShell عندكم، وتأكيد من أمل إن الـ39 خلية هي المتبقية (الحساب 39+2+1=42 مني).
