<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class InterestQuestionnaireSeeder extends Seeder
{
    public function run(): void
    {
        $bank = [
            'Web Development' => [
                ['تثير اهتمامي فكرة إنشاء مواقع إلكترونية تفاعلية يستخدمها الناس.', 'إنشاء موقع لحجز المواعيد.'],
                ['أستمتع بفكرة إضافة ميزات جديدة إلى المواقع الإلكترونية وتحسين طريقة استخدامها.', 'إضافة خاصية البحث في متجر إلكتروني.'],
            ],
            'Mobile Application Development' => [
                ['تثير اهتمامي فكرة إنشاء تطبيقات تعمل على الهواتف الذكية.', 'إنشاء تطبيق لتنظيم المهام اليومية.'],
                ['أستمتع بفكرة تطوير تطبيقات تستفيد من خصائص الهاتف الذكي.', 'تطوير تطبيق يستخدم الكاميرا لمسح رموز QR.'],
            ],
            'Cybersecurity' => [
                ['تجذبني فكرة فحص الأنظمة واكتشاف نقاط الضعف الأمنية فيها.', 'اكتشاف نقاط الضعف في نظام تسجيل الدخول ضمن اختبار مصرح به.'],
                ['أرغب في المساهمة في حماية الأنظمة والبيانات من محاولات الوصول غير المصرح بها.', 'حماية حسابات المستخدمين من الاختراق.'],
            ],
            'AI & Machine Learning' => [
                ['تثير اهتمامي فكرة بناء أنظمة ذكية تستطيع التعلم من الأمثلة والتعرف على الأشياء تلقائيًا.', 'تدريب نظام على التمييز بين أنواع النباتات من صورها.'],
                ['تجذبني فكرة تطوير أنظمة ذكية تتعلم من البيانات للتنبؤ بالنتائج المستقبلية.', 'تدريب نظام على توقع الازدحام المروري بناءً على البيانات السابقة.'],
            ],
            'Network Engineering' => [
                ['تثير اهتمامي فكرة ربط الأجهزة ببعضها وتنظيم طريقة اتصالها عبر الشبكات.', 'إنشاء شبكة تربط أجهزة الحاسب داخل الجامعة.'],
                ['أستمتع بفكرة اكتشاف أسباب مشكلات الاتصال بالشبكات وتحسين أدائها.', 'تحديد سبب بطء الاتصال داخل مؤسسة وتحسينه.'],
            ],
            'Data Analytics' => [
                ['أميل إلى تحليل المعلومات والأرقام لاكتشاف أنماط أو نتائج مفيدة.', 'تحليل بيانات مبيعات متجر لمعرفة المنتجات الأكثر طلبًا.'],
                ['أستمتع بفكرة تحويل البيانات والأرقام إلى معلومات واضحة تساعد على اتخاذ القرارات.', 'إعداد تقرير يوضح أوقات زيادة الطلب على منتجات متجر.'],
            ],
        ];

        DB::transaction(function () use ($bank) {
            $paths = DB::table('career_paths')->whereIn('name', array_keys($bank))->orderBy('path_id')->lockForUpdate()->pluck('path_id', 'name');
            $missing = array_diff(array_keys($bank), $paths->keys()->all());
            if ($missing !== []) {
                throw new RuntimeException('Missing questionnaire pathways: '.implode(', ', $missing));
            }
            $ids = [];
            foreach ($bank as $name => $pairs) {
                foreach ($pairs as [$question, $example]) {
                    $key = ['path_id' => $paths[$name], 'question_text' => $question];
                    $id = DB::table('interest_questions')->where($key)->orderBy('question_id')->value('question_id');
                    $values = ['display_order' => count($ids) + 1, 'example_text' => $example, 'is_active' => true];
                    if ($id === null) {
                        $id = DB::table('interest_questions')->insertGetId($key + $values, 'question_id');
                    } else {
                        DB::table('interest_questions')->where('question_id', $id)->update($values);
                    }
                    $ids[] = $id;
                }
            }
            DB::table('interest_questions')->whereNotIn('question_id', $ids)->update(['is_active' => false]);
        });
    }
}
