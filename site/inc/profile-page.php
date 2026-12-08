<?php
declare(strict_types=1);

/*
 * The web company profile ("بروفايل محدث"): an ordered list of sections the admin edits.
 *
 * Section: id, type, visible, title_ar, title_en, intro_ar, intro_en, image, items[]
 * Item:    ar, en (title), text_ar, text_en
 *
 * Types:
 *   cover   – first screen; items are the key facts (ar = the number, text_* = label)
 *   text    – heading + paragraphs (intro_*), optional picture
 *   cards   – heading + intro + cards
 *   list    – heading + intro + ticked list
 *   lines, fleet, iso, clients, contact – heading + intro; the rest comes from "محتوى الموقع"
 */

const PROFILE_TYPES = [
    'cover'   => 'الغلاف والأرقام',
    'text'    => 'نص',
    'cards'   => 'كروت',
    'list'    => 'قائمة نقاط',
    'lines'   => 'خطوط الإنتاج (من محتوى الموقع)',
    'fleet'   => 'جدول المعدات (من محتوى الموقع)',
    'iso'     => 'الشهادات (من محتوى الموقع)',
    'clients' => 'العملاء (من محتوى الموقع)',
    'contact' => 'التواصل (من محتوى الموقع)',
];

/** Types whose items the admin edits. */
const PROFILE_ITEM_TYPES = ['cover', 'cards', 'list'];

function pp_item(string $ar, string $en, string $tar = '', string $ten = ''): array
{
    return ['ar' => $ar, 'en' => $en, 'text_ar' => $tar, 'text_en' => $ten];
}

function pp_sec(string $id, string $type, string $tar, string $ten, string $iar = '', string $ien = '', array $items = []): array
{
    return ['id' => $id, 'type' => $type, 'visible' => true, 'title_ar' => $tar, 'title_en' => $ten,
        'intro_ar' => $iar, 'intro_en' => $ien, 'image' => '', 'items' => $items];
}

function profile_defaults(): array
{
    return [
        pp_sec('cover', 'cover', 'شركة عبدالله عبدالعزيز السديس المحدودة', 'Abdullah Abdulaziz Al Sudais Co. Ltd.',
            'خرسانة جاهزة عالية الجودة من خطَّي إنتاج في الرياض، بمختبر جودة في كل خط وأسطول مملوك بالكامل للشركة.',
            'Premium ready-mix concrete from two production lines in Riyadh, with a QA/QC lab at each line and a fully company-owned fleet.', [
                pp_item('2014', '2014', 'سنة التأسيس', 'Established'),
                pp_item('480', '480', 'م³/ساعة طاقة إنتاجية', 'm³/h capacity'),
                pp_item('4', '4', 'محطات خلط', 'Batching plants'),
                pp_item('50', '50', 'خلاطة خرسانة', 'Transit mixers'),
            ]),
        pp_sec('message', 'text', 'كلمة الإدارة', 'Message from management',
            "تسعى شركة عبدالله عبدالعزيز السديس المحدودة منذ تأسيسها إلى إحداث فرق في صناعة الخرسانة الجاهزة، وأن تكون المورد الأكثر تفضيلاً لشركات الإنشاءات في المملكة العربية السعودية.\n\nننتج ونورد خرسانة جاهزة عالية الجودة باعتماد أحدث التقنيات والمعدات التي تخضع لصيانة منتظمة، بدعم من فريق فني مؤهل ومختبر لضبط وتأكيد الجودة في كل خط إنتاج.\n\nرضا العملاء هو هدفنا الأول، ويسعدنا أن نكون شريككم الموثوق وأن نثبت قدراتنا في مشروعكم القادم.\n\n— الإدارة العامة",
            "Since its establishment, Al Sudais has set out to make a difference in the ready-mix concrete industry and to become the most preferred supplier for construction companies in Saudi Arabia.\n\nWe produce and deliver premium-quality concrete using modern, well-maintained equipment, supported by a qualified technical team and a QA/QC laboratory at each production line.\n\nCustomer satisfaction is our first objective. We would welcome the opportunity to be your trusted partner on your next project.\n\n— General Management"),
        pp_sec('overview', 'text', 'نظرة عامة', 'Overview',
            "شركة سعودية متخصصة في تصنيع وتوريد الخرسانة الجاهزة منذ عام 2014، مقرها الرئيسي في الرياض ولديها خطا إنتاج في حي المشاعل وحي الخير.\n\nتُصمَّم منتجاتنا لتلبي متطلبات كل عميل والاستخدام المقصود وجميع الالتزامات النظامية، ومنها اللائحة الفنية السعودية لمواد البناء.\n\nتُدار جميع أنشطتنا بنظام إدارة متكامل مطابق لـ ISO 9001 وISO 14001 وISO 45001، ويغطي تصنيع الخرسانة الجاهزة والصيانة دون أي استثناءات.",
            "A Saudi company manufacturing and delivering ready-mix concrete since 2014, headquartered in Riyadh with two production lines in the Almashael and Alkhair districts.\n\nOur products are designed to meet each client's requirements, the intended use and all compliance obligations, including the Saudi Technical Regulation for Building Materials.\n\nAll activities run under an Integrated Management System conforming to ISO 9001, ISO 14001 and ISO 45001, covering concrete manufacturing and maintenance with no exclusions."),
        pp_sec('vision', 'cards', 'الرؤية والرسالة', 'Vision & mission', '', '', [
            pp_item('رؤيتنا', 'Our vision', 'إحداث فرق في صناعة الخرسانة الجاهزة بأن نصبح المورد الأكثر تفضيلاً، بإنتاج خرسانة عالية الجودة بأحدث التقنيات والعمليات والمعدات.', 'To make a difference in ready-mix concrete by becoming the most preferred supplier, producing premium concrete with the latest technology, processes and equipment.'),
            pp_item('رسالتنا', 'Our mission', 'تصميم وإنتاج وتوريد خرسانة جاهزة بأعلى جودة ومناسبة للغرض، بالاستخدام الفعّال للموارد والتحكم في المنتج والتحسين المستمر، مع ممارسات عمل آمنة ومنع التلوث.', 'To design, produce and deliver concrete of the highest quality and fit for purpose, using resources effectively, controlling the product and improving continually, with safe work and pollution prevention.'),
        ]),
        pp_sec('values', 'cards', 'قيمنا', 'Our values', '', '', [
            pp_item('الجودة', 'Quality', 'المحافظة على أعلى معايير الجودة ومراجعة سياساتنا بشكل دوري.', 'Maintaining the highest standards and reviewing our policies periodically.'),
            pp_item('التركيز على العميل', 'Customer focus', 'تحسين رضا العملاء والمحافظة عليه.', 'Improving and sustaining customer satisfaction.'),
            pp_item('موظفونا', 'Our people', 'بيئة عمل مناسبة، وتدريب العاملين ورفع كفاءتهم.', 'A suitable workplace, training and raising our workers’ competence.'),
            pp_item('السلامة', 'Safety', 'ممارسات عمل آمنة وتحليل مخاطر كل عملية ومادة ومعدة جديدة.', 'Safe practices and hazard analysis of every new process, material and equipment.'),
            pp_item('البيئة', 'Environment', 'منع التلوث والحفاظ على الموارد الطبيعية وإعادة التدوير.', 'Preventing pollution, preserving natural resources and recycling.'),
            pp_item('النزاهة', 'Integrity', 'أخذ زمام المبادرة في المجال التجاري بإخلاص ومثابرة.', 'Taking a lead in business with sincerity and perseverance.'),
        ]),
        pp_sec('services', 'cards', 'منتجاتنا وخدماتنا', 'Products & services', '', '', [
            pp_item('الخرسانة الجاهزة', 'Ready-mix concrete', 'خلطات تُصمم وتُنتج وفق مواصفات كل مشروع والمواصفات السعودية المعتمدة، مع معايير قبول موثقة واختبارات قبل التسليم.', 'Mixes designed to each project’s specification and Saudi standards, with documented acceptance criteria and tests before release.'),
            pp_item('التوريد بالخلاطات', 'Delivery by truck mixers', 'أسطول خلاطات مملوك للشركة يُنسّقه مسؤولو الإرسال في كل خط لتوريد الخرسانة وفق الجدول.', 'Our own truck mixers, coordinated by dispatchers at each line, deliver to site on schedule.'),
            pp_item('ضخ الخرسانة', 'Concrete pumping', 'مضخات خرسانة يشغّلها مشغلون مدربون لصب آمن وفعّال.', 'Pumps operated by trained operators for safe, efficient placement.'),
            pp_item('ضبط الجودة والاختبارات', 'Quality control & testing', 'مختبر جودة في كل خط إنتاج يختبر المواد والخرسانة في جميع مراحل الإنتاج.', 'A QA/QC lab at each line tests materials and concrete throughout production.'),
        ]),
        pp_sec('lines', 'lines', 'خطوط الإنتاج', 'Production lines'),
        pp_sec('fleet', 'fleet', 'الأسطول والمعدات', 'Fleet & equipment',
            'تمتلك الشركة جميع المعدات اللازمة لتصنيع وتوريد الخرسانة الجاهزة، ويتولى فريق صيانة متخصص الصيانة المخططة والوقائية.',
            'We own all the equipment needed to make and deliver ready-mix concrete; a dedicated team runs planned and preventive maintenance.'),
        pp_sec('ims', 'iso', 'نظام الإدارة المتكامل', 'Integrated management system',
            'يجمع نظامنا بين إدارة الجودة والبيئة والصحة والسلامة المهنية، ويعتمد على دورة التخطيط والتنفيذ والتحقق والتصرف (PDCA) والتفكير المبني على المخاطر.',
            'Our system combines quality, environmental and OH&S management, following the Plan-Do-Check-Act cycle with risk-based thinking.'),
        pp_sec('quality', 'list', 'الجودة والمختبر', 'Quality control & laboratory',
            'الجودة جزء من كل مرحلة من مراحل عملنا، من أول استفسار حتى التسليم في الموقع:', 'Quality is built into every stage, from the first enquiry to delivery on site:', [
            pp_item('مراجعة الطلبات', 'Order review', 'يراجع مدير المبيعات جميع متطلبات العميل قبل الالتزام بالتوريد.', 'The Sales Manager reviews every requirement before we commit to supply.'),
            pp_item('المواد الخام', 'Raw materials', 'تقييم الموردين واختيارهم وفق معايير واضحة، والتحقق من المواد الواردة.', 'Suppliers are evaluated against clear criteria and incoming materials verified.'),
            pp_item('المختبر', 'Laboratory', 'اختبار المواد والخرسانة، ومعايرة أجهزة القياس وفق برنامج محدد.', 'Materials and concrete are tested; instruments are calibrated under a set programme.'),
            pp_item('الإفراج عن المنتج', 'Release', 'معايير قبول موثقة لكل منتج، واختبارات تؤكد استيفاء المتطلبات قبل التسليم.', 'Documented acceptance criteria and tests confirm requirements before release.'),
            pp_item('التتبع', 'Traceability', 'كل طلب برقم عقد، وكل استفسار برقم تقدير خاص.', 'Every order has a contract number and every enquiry an estimate number.'),
            pp_item('صلاحية الإيقاف', 'Authority to stop', 'لكل مسؤول عن الجودة صلاحية إيقاف الإنتاج لتصحيح أي مشكلة.', 'Anyone responsible for quality may stop production to correct a problem.'),
        ]),
        pp_sec('hse', 'list', 'الصحة والسلامة والبيئة', 'Health, safety & environment', '', '', [
            pp_item('تسلسل الضوابط', 'Hierarchy of controls', 'إزالة الخطر، ثم الاستبدال، ثم الضوابط الهندسية والإدارية، ثم معدات الوقاية الشخصية.', 'Eliminate, substitute, engineering and administrative controls, then PPE.'),
            pp_item('الطوارئ', 'Emergencies', 'استعداد بإسعافات أولية وتدريب وتمارين دورية ومراجعة بعد كل تمرين أو حادث.', 'First aid, training, regular drills and a review after every drill or incident.'),
            pp_item('التوعية', 'Awareness', 'برامج توعية للمقاولين والعمالة المؤقتة والزوار.', 'Awareness for contractors, temporary workers and visitors.'),
            pp_item('البيئة', 'Environment', 'تحديد الجوانب البيئية من منظور دورة الحياة، ومنع التلوث، والحفاظ على الموارد وإعادة التدوير.', 'Life-cycle view of environmental aspects, pollution prevention, resource preservation and recycling.'),
        ]),
        pp_sec('people', 'cards', 'فريق العمل', 'Our people',
            'موظفونا أساس جودتنا، ولكل وظيفة مؤثرة في النظام وصف وظيفي يحدد التعليم والخبرة والمهارات المطلوبة.',
            'Our people are the foundation of our quality; every role affecting the system has a documented profile of the education, experience and skills it needs.', [
            pp_item('الاختيار', 'Selection', 'تقييم المرشحين مقابل الوصف الوظيفي قبل التعيين.', 'Candidates are assessed against the role profile before appointment.'),
            pp_item('التهيئة', 'Induction', 'تدريب تعريفي خلال 15 يوماً يشمل أنظمة ISO وسياسات الشركة.', 'Induction within 15 days covering ISO 9001, 14001, 45001 and our policies.'),
            pp_item('التطوير', 'Development', 'تحليل الاحتياجات التدريبية كل ستة أشهر مع التدريب على رأس العمل.', 'Training needs reviewed about every six months, with on-the-job training.'),
            pp_item('الباب المفتوح', 'Open door', 'نشجع كل موظف على طرح ملاحظاته ومقترحاته للتحسين.', 'Every employee is encouraged to raise concerns and suggest improvements.'),
        ]),
        pp_sec('clients', 'clients', 'عملاؤنا', 'Our clients'),
        pp_sec('contact', 'contact', 'تواصل معنا', 'Contact us'),
    ];
}

/** The profile sections, as saved or the defaults. */
function profile_page_get(): array
{
    $saved = json_read('profile_page.json', null);
    if (!is_array($saved) || !isset($saved['sections']) || !is_array($saved['sections'])) {
        return profile_defaults();
    }
    return $saved['sections'];
}

function profile_page_save(array $sections): void
{
    json_update('profile_page.json', null, fn() => ['sections' => array_values($sections), 'updated' => gmdate('c')]);
}
