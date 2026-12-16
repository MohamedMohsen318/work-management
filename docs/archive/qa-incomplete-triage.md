> **أرشيف · 16 ديسمبر 2026.** الملف ده بيوصف حالة قديمة (تصنيف الاختبارات الـincomplete قبل ما نطاق التذاكر يتبني). ما تعتمدش عليه. الحالة الحالية: `docs/status.md`.

# فرز الـ139 incomplete

> **تحديث 12 ديسمبر 2026 (سلمى، توثيق بس، commit d0591b9). Tests: 1349, Failures: 0, Incomplete: 41, Risky: 0** (أرقام الفريق؛ ما اتشغّلش أي أمر عندي). عدد الـassertions مش واصلني فمش مكتوب.
>
> - **D-2 مبني:** `/register` ورا `RegisterController` اتشالوا والمسار بيرجّع 404. اختبار D-2 في `OpenDecisionsTest` بقى حقيقي (`test_self_registration_is_refused_and_creates_no_account`) ومعاه `InviteOnlyRegistrationTest`، فمبقاش incomplete. مفيش `markTestIncomplete` فاضل في `OpenDecisionsTest`.
> - **الـ41 incomplete (تفصيل مستنتج، مش من خرج التشغيل):** الـ42 اللي كانت في 11 ديسمبر ناقص اختبار D-2 = 41، يعني 39 خلية صلاحيات تذاكر (T-01 إلى T-04) + اختبارين رفع للتذاكر (`UploadLimitsTest`، وده مؤكد من الكود). تأكيد الأسماء من `php vendor\bin\phpunit --display-incomplete`: **pending**.
> - **نطاق التذاكر لسه ناقص:** `Ticket::visibleTo` مش موجود (ما اتكتبش ولا اتعمله commit)، وأمل بتبنيه دلوقتي مع T-01 إلى T-04. خلايا التذاكر بتخضر لوحدها لما يتسلّم، ومحدش يقفلها قبل كده.
> - **Risky: 0** (اتقفل من 11 ديسمبر).
> - باقي الملف هو الفرز الأصلي على snapshot 0812 (139 incomplete، تاريخي)، إلا السطور اللي عليها علامة (12 ديسمبر).

إعداد: نور · 11 ديسمبر 2026 · على snapshot 0812 (Laravel 12.77.0؛ 1280 اختبار، 7347 assertion، 0 فشل، 139 incomplete، 1 risky).
**ما اتشغّلش عندي أي اختبار.** الأرقام من تشغيل الفريق، والتصنيف من قراءة الكود وحساب الجدول.

## 1) الخلاصة
| | العدد | الحكم |
|---|---|---|
| خلايا الماتريكس (`PermissionMatrixTest`) | **133** | placeholder متعمّد **وفجوة حقيقية**: السلوك المستهدف (T-01..T-06) لسه ما اتبناش. بتخضر لوحدها لما صاحبها يسلّم |
| `OpenDecisionsTest` | 4 | **3 قديمة (اتقفلت)** + 1 حقيقية (D-2) |
| `UploadLimitsTest` | 2 | **حقيقية للتذاكر**، والمهام اتقفلت |
| **الإجمالي** | **139** | |

تأكيد الحساب: بحسب `PermissionActions` فيه 125 خلية إجراء بتختلف فيها النتيجة المستهدفة عن اليوم، + 8 خلايا تصدير = 133. يعني **ولا خلية اتحوّلت لـpass من ساعة ما اتكتب الجدول: مفيش بند من T-01..T-06 اتسلّم.**

التعريفات: **placeholder متعمّد** = علامة كتبتها أنا قصدًا لحد تسليم مسمّى. **فجوة حقيقية** = السلوك ناقص في المنتج والخطر قائم. **قديم** = العلامة ما بقتش صحيحة ولازم تتشال.

بعد `apply-nour.ps1` اتشالت 3 placeholders قديمة وخلية واحدة غلطانة عندي (القسم 4). الأرقام الحالية في التحديث أعلاه.

## 2) الماتريكس: 133 خلية حسب صاحب المنطقة
| صاحب | خلايا | الإجراءات (عدد الخلايا) | البنود |
|---|---|---|---|
| **أمل** (تذاكر) | 39 | `tickets.show` 2، `update` 2، `destroy` 2، `status` 2، `resolve` 2، `share` 3، `unshare` 3، `follow` 3، `unfollow` 3، `comments.store` 2، `reminders.store` 2، `attachments.store` 2، `links.store` 2، `comments.destroy` 2، `attachments.download` 3، `attachments.destroy` 2، `links.destroy` 2 | T-01، T-02، T-03، T-04 |
| **آية** (مهام) | 52 | `tasks.index` 2، `show` 4، `update` 4، `destroy` 4، `update.sprint` 6، `complete` 4، `comments.store` 4، `reminders.store` 4، `checklist.store` 4، `attachments.store` 4، `links.store` 4، `checklist.update` 4، `checklist.destroy` 4 | T-01، T-02، T-06 |
| **سهير** (سبرنتات/Backlog) | 28 | `backlog.index` 2، `sprints.index` 2، `show` 4، `edit` 4، `update` 4، `activate` 4، `complete` 4، `cancel` 4 | T-01، T-02 |
| **منة** (تقارير) | 14 | `reports.tickets/tasks/sprints` 6 + تصدير التذاكر 7 + 1 (انظر 4) | T-02، T-05 |
| **المجموع** | **133** | | |

> ملحوظة: 125 + 8 = 133 قبل تعديلي. بعده الماتريكس 132 (خلية واحدة اتشالت من التصدير).

**الخطورة:** ده مش "تنظيف". خلايا T-01 هي نفسها S-01 (High): أي مسجّل (و`/register` كان لسه مفتوح وقتها، واتقفل بعد كده في D-2) بيقرا كل التذاكر والمهام والمرفقات. الأولوية: T-01 تذاكر ومهام وسبرنتات، ثم T-02 (العميل)، ثم T-05/T-06.
**حاجة تانية:** T-04 (العميل ما يتابعش بنفسه) و T-03 (مدير المشروع يشارك الرابط) فيهم خلايا قليلة بس بيغيّروا سلوك واجهة.

## 3) الملفات اللي فيها `markTestIncomplete` مباشرة
| الاختبار | الحكم | صاحب | الإجراء |
|---|---|---|---|
| `OpenDecisionsTest::test_task_status_follows_a_transition_map` | **قديم**. `TaskStatus::allowedTransitions` موجودة ومفروضة في `TaskService::applyStatus` وفيه `TaskStatusTransitionsTest` | آية | اتشال في `apply-nour.ps1` (S-09 اتقفل) |
| `OpenDecisionsTest::test_reports_are_restricted_by_role` | **قديم**. قرار D-3 اتاخد، والمغطّي له خلايا `reports.*` وتصدير الماتريكس (T-05) | منة | اتشال |
| `OpenDecisionsTest::test_the_csv_export_does_not_turn_titles_into_formulas` | **قديم**. S-04 اتصلّح (`Services\Reports\CsvRow`) وفيه `Reports/CsvFormulaTest` | منة | اتشال |
| `OpenDecisionsTest::test_a_self_registered_account_has_limited_reach` | **اتقفل (12 ديسمبر).** D-2 مبني والاختبار اتبدّل بـ`test_self_registration_is_refused_and_creates_no_account` (حقيقي: `/register` بيرجّع 404 ومفيش حساب بيتعمل) | المشرف / بسمة | اتشال من الـincomplete |
| `UploadLimitsTest::test_the_total_number_of_files_on_one_item_is_capped` | **فجوة حقيقية للتذاكر**. المهام عندها `TaskAttachmentGuard` (10 ملفات و50MB مجموع) | أمل | فضل، والرسالة بقت "التذاكر بس" |
| `UploadLimitsTest::test_the_whole_request_has_a_size_ceiling` | **فجوة حقيقية للتذاكر** (10×50MB تعدّي). المهام مغطّاة بسقف الـ50MB | أمل | فضل، والرسالة بقت "التذاكر بس" |

القرار المطلوب من أمل للتذاكر: نفس قاعدة المهام (10 ملفات و50MB مجموع لكل تذكرة) أو قاعدة تانية، وبعدها أحوّل الاختبارين لحقيقيين.

## 4) عيب لقيته في اختباري (اتصلّح)
1. **اختبار التصدير كان بيخفي routes.** كان بيلف على كل routes التصدير جوه اختبار واحد لكل دور، و`markTestIncomplete` بيرمي استثناء، فأول route incomplete كان بيوقف الباقي. يعني route تقرير الإنجاز ما اتفحصش أبدًا لغير المديرين، وأي فشل فيه كان هيفضل مستخبي. الإصلاح: بجمّع الـincomplete وأبلّغ عنهم في الآخر، وأي فشل لسه بيوقف فورًا.
2. **تقرير الإنجاز شخصي** (`UserPolicy::viewAchievement`: صاحبه أو الأدمن). الجدول كان بيفترض إنه للمديرين، فمدير المشروع كان بيطلع incomplete غلط. دلوقتي هدفه "الأدمن وصاحب التقرير (assignee في الاختبار) يعدّوا، الباقي 403" واليوم والهدف زي بعض.
3. **اللي يتوقع:** لأن الاختبار بقى بيفحص route الإنجاز لكل الأدوار لأول مرة، ممكن يطلع **fail جديد حقيقي** (مثلاً الـassignee ما يستلمش 200 على PDF). لو حصل ابعتوه بالملف والسطر: ده اكتشاف مش خطأ في التسليم.

## 5) الـrisky (1 اختبار): اتقفل
**`ComponentsGalleryConventionsTest::test_every_snippet_compiles_to_valid_php` اتصلّح (كريمة، متطبّق وأخضر): بيأكد عدد الـsnippets بالظبط مقابل `Catalog::KEYS`، وإن مفيش ناتج فاضي، ومفيش وسم component ولا Blade directive فاضل بعد الترجمة، و`token_get_all` لسه بيتفسّر. تشغيل 20:48: Risky: 0.** النص القديم تحت للتاريخ:

**ما قدرتش أحدده.** فحصت ملفات `tests/**` بحثًا عن دوال من غير أي assertion فلقيت صفر، فالمرجّح إنه اختبار بيسيب error handler أو output buffer، أو بيطبع. محتاج اسمه من تشغيلكم:
```
php vendor\bin\phpunit --display-phpunit-deprecations --display-warnings --display-incomplete --display-skipped 2>&1 | findstr /i "risky"
```
أو `php vendor\bin\phpunit --fail-on-risky` ويقول الاسم. ابعتوه وأحدد المسؤول.

## 6) مش incomplete بس بتتحسب جنبها
- `ConcurrencyTest` بتتخطى (skipped) على غير MySQL. الفريق شغّلها على `mohsen_test` (MySQL)، فمش في الـ139.
