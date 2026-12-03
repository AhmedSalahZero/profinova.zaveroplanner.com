<?php

namespace App\Support;

/**
 * Arabic versions of the flash / status messages the controllers send.
 * Exact messages are looked up in $exact; messages that contain names or numbers use $patterns.
 * Anything not listed is returned unchanged (English).
 */
class ArabicMessages
{
    private static array $exact = [
        "Cannot delete a company that has users assigned to it." => "لا يمكن حذف شركة لها مستخدمون مُسندون إليها.",
        "User activated." => "تم تفعيل المستخدم.",
        "User deactivated." => "تم إيقاف المستخدم.",
        "Company created successfully." => "تم إنشاء الشركة بنجاح.",
        "Company deleted." => "تم حذف الشركة.",
        "Company updated successfully." => "تم تحديث الشركة بنجاح.",
        "Field mapping saved successfully." => "تم حفظ ربط الحقول بنجاح.",
        "Financial statement deleted." => "تم حذف القائمة المالية.",
        "Financial statement imported successfully from Excel." => "تم استيراد القائمة المالية من Excel بنجاح.",
        "Financial statement saved successfully." => "تم حفظ القائمة المالية بنجاح.",
        "Financial statement updated successfully." => "تم تحديث القائمة المالية بنجاح.",
        "KPI thresholds saved." => "تم حفظ حدود مؤشرات الأداء.",
        "Scorecard weights saved." => "تم حفظ أوزان بطاقة الدرجات.",
        "Securitization calculated successfully." => "تم حساب التوريق بنجاح.",
        "Securitization configuration saved." => "تم حفظ إعداد التوريق.",
        "Statement copied successfully. It has been saved as a Draft — edit it to update the dates and figures." => "تم نسخ القائمة بنجاح وحفظها كمسودة — عدّلها لتحديث التواريخ والأرقام.",
        "Study created! Now configure the general assumptions." => "تم إنشاء الدراسة! الآن حدد الافتراضات العامة.",
        "Study updated! Proceeding to general assumptions." => "تم تحديث الدراسة! الانتقال إلى الافتراضات العامة.",
        "Study deleted." => "تم حذف الدراسة.",
        "User created successfully." => "تم إنشاء المستخدم بنجاح.",
        "User deleted." => "تم حذف المستخدم.",
        "User updated successfully." => "تم تحديث المستخدم بنجاح.",
        "Custom KPI added successfully." => "تمت إضافة مؤشر الأداء المخصص بنجاح.",
        "Custom KPI deleted successfully." => "تم حذف مؤشر الأداء المخصص بنجاح.",
        "Custom KPI updated successfully." => "تم تحديث مؤشر الأداء المخصص بنجاح.",
        "Entry deleted." => "تم حذف القيد.",
        "Entry saved." => "تم حفظ القيد.",
        "Entry updated." => "تم تحديث القيد.",
        "File received — processing in the background. Refresh in a moment to see the status." => "تم استلام الملف — جارٍ المعالجة في الخلفية. حدّث الصفحة بعد لحظات لمعرفة الحالة.",
        "Processing in background — refresh in a moment to see status." => "جارٍ المعالجة في الخلفية — حدّث الصفحة بعد لحظات لمعرفة الحالة.",
        "File uploaded successfully!" => "تم رفع الملف بنجاح!",
        "KPI data saved successfully." => "تم حفظ بيانات مؤشرات الأداء بنجاح.",
        "KPI updated." => "تم تحديث مؤشر الأداء.",
        "Series created successfully." => "تم إنشاء السلسلة بنجاح.",
        "Series deleted." => "تم حذف السلسلة.",
        "Series updated." => "تم تحديث السلسلة.",
        "No valid predictor series found." => "لم يتم العثور على سلاسل مؤثرة صالحة.",
        "Target series needs at least 4 data points to run a forecast." => "تحتاج السلسلة المستهدفة إلى 4 نقاط بيانات على الأقل لإجراء التوقع.",
        "Target series not found." => "لم يتم العثور على السلسلة المستهدفة.",
        "At least one product must be enabled." => "يجب تفعيل منتج واحد على الأقل.",
        "No saved leasing rows. Please save first." => "لا توجد صفوف تأجير تمويلي محفوظة. يرجى الحفظ أولًا.",
        "No securitization rows to calculate. Please save first." => "لا توجد صفوف توريق للحساب. يرجى الحفظ أولًا.",
        "The dashboard could not be produced." => "تعذّر إنشاء لوحة المتابعة.",
        "The report could not be produced." => "تعذّر إنشاء التقرير.",
        "Unknown report type" => "نوع تقرير غير معروف",
        "Upload revenues and expense data first." => "ارفع بيانات الإيرادات والمصروفات أولًا.",
        "No rows to calculate." => "لا توجد صفوف للحساب.",
        "Fixed assets (general) calculated." => "تم حساب الأصول الثابتة (العامة).",
        "Fixed assets (new branches) calculated." => "تم حساب الأصول الثابتة (الفروع الجديدة).",
        "Fixed assets (per employee) calculated." => "تم حساب الأصول الثابتة (لكل موظف).",
        "verification-link-sent" => "تم إرسال رابط تحقق جديد إلى بريدك الإلكتروني.",
        "Consumer finance product added." => "تمت إضافة منتج التمويل الاستهلاكي.",
        "Consumer finance product removed." => "تمت إزالة منتج التمويل الاستهلاكي.",
        "Consumer finance product updated." => "تم تحديث منتج التمويل الاستهلاكي.",
        "Department added." => "تمت إضافة الإدارة.",
        "Department removed." => "تمت إزالة الإدارة.",
        "Department updated." => "تم تحديث الإدارة.",
        "Expense category added." => "تمت إضافة فئة المصروفات.",
        "Expense category removed." => "تمت إزالة فئة المصروفات.",
        "Expense category updated." => "تم تحديث فئة المصروفات.",
        "Expense item added." => "تمت إضافة بند المصروفات.",
        "Expense item removed." => "تمت إزالة بند المصروفات.",
        "Expense item updated." => "تم تحديث بند المصروفات.",
        "Fixed asset added." => "تمت إضافة الأصل الثابت.",
        "Fixed asset removed." => "تمت إزالة الأصل الثابت.",
        "Fixed asset updated." => "تم تحديث الأصل الثابت.",
        "Leasing product added." => "تمت إضافة منتج التأجير التمويلي.",
        "Leasing product removed." => "تمت إزالة منتج التأجير التمويلي.",
        "Leasing product updated." => "تم تحديث منتج التأجير التمويلي.",
        "Microfinance branch added." => "تمت إضافة فرع التمويل متناهي الصغر.",
        "Microfinance branch removed." => "تمت إزالة فرع التمويل متناهي الصغر.",
        "Microfinance branch updated." => "تم تحديث فرع التمويل متناهي الصغر.",
        "Microfinance product added." => "تمت إضافة منتج التمويل متناهي الصغر.",
        "Microfinance product removed." => "تمت إزالة منتج التمويل متناهي الصغر.",
        "Microfinance product updated." => "تم تحديث منتج التمويل متناهي الصغر.",
        "Title added." => "تمت إضافة المسمى.",
        "Title removed." => "تمت إزالة المسمى.",
        "Title updated." => "تم تحديث المسمى.",
    ];

    private static array $patterns = [
        ["/^Study \"(.*)\" saved successfully\\.$/u", "تم حفظ الدراسة \"\$1\" بنجاح."],
        ["/^Study \"(.*)\" updated successfully\\.$/u", "تم تحديث الدراسة \"\$1\" بنجاح."],
        ["/^Study duplicated as \"(.*)\" — please re-run calculations\\.$/u", "تم نسخ الدراسة باسم \"\$1\" — يرجى إعادة تشغيل الحسابات."],
        ["/^\"(.*)\" is now your active dashboard study\\.$/u", "\"\$1\" هي الآن دراسة لوحة المتابعة النشطة."],
        ["/^(\\d+) entries imported, (\\d+) skipped\\.$/u", "تم استيراد \$1 قيد، وتم تخطي \$2."],
        ["/^(\\d+) entry deleted\\.$/u", "تم حذف \$1 قيد."],
        ["/^(\\d+) entries deleted\\.$/u", "تم حذف \$1 قيد."],
        ["/^Minimum floors sum to ([\\d.]+)% — this exceeds 100% and cannot be satisfied\\. Please reduce some minimums\\.$/u", "مجموع الحدود الدنيا \$1% — وهو يتجاوز 100% ولا يمكن تحقيقه. يرجى تخفيض بعض الحدود الدنيا."],
    ];

    /** True when the browser asked for Arabic (the cookie is written by the language switch). */
    public static function isArabic(): bool
    {
        return ($_COOKIE['fv_locale'] ?? 'en') === 'ar';
    }

    public static function translate(?string $message): ?string
    {
        if ($message === null || $message === '' || !self::isArabic()) {
            return $message;
        }

        if (isset(self::$exact[$message])) {
            return self::$exact[$message];
        }

        foreach (self::$patterns as [$regex, $replacement]) {
            if (preg_match($regex, $message)) {
                return preg_replace($regex, $replacement, $message);
            }
        }

        return $message;
    }
}
