<?php
// smart_secretary_app/features_and_plans.php

// لا نحتاج لـ redirectIfNotLoggedIn() هنا لأنها صفحة عامة للزوار
require_once 'db_config.php';
// تأكد من أن sanitizeInput موجودة ومتاحة
if (!function_exists('sanitizeInput')) {
    function sanitizeInput($data) {
        $data = trim($data);
        $data = stripslashes($data);
        $data = htmlspecialchars($data);
        return $data;
    }
}


// جلب جميع خطط الاشتراك النشطة
$active_plans = [];
$stmt_plans = $conn->prepare("SELECT id, name, price_per_month, discount_price, description, features FROM subscription_plans WHERE is_active = 1 ORDER BY price_per_month ASC");
if ($stmt_plans) {
    $stmt_plans->execute();
    $result_plans = $stmt_plans->get_result();
    while ($row = $result_plans->fetch_assoc()) {
        $row['features_decoded'] = json_decode($row['features'], true) ?: [];
        $active_plans[] = $row;
    }
    $stmt_plans->close();
}
$conn->close();

// تعريف أسماء الميزات بشكل ودي للقراءة
$all_feature_keys = [];
foreach ($active_plans as $plan) {
    foreach (array_keys($plan['features_decoded']) as $key) {
        if (!in_array($key, $all_feature_keys)) {
            $all_feature_keys[] = $key;
        }
    }
}
sort($all_feature_keys);


$feature_labels = [
    'student_management' => 'إدارة الطلاب بالكامل',
    'attendance_reports' => 'الحضور والغياب وتقارير يومية',
    'teachers_materials_management' => 'إدارة المدرسين والمواد',
    'payment_invoices' => 'فواتير الدفع وطباعة إيصال',
    'basic_financial_reports' => 'تقارير مالية أساسية (دخل/مصروف)',
    'export_reports_pdf_excel' => 'طباعة التقارير كـ PDF/Excel',
    'ai_assistant' => 'ذكاء اصطناعي (المساعد)',
    'points_rewards_contests' => 'نظام نقاط ومكافآت ومسابقات',
    'group_whatsapp' => 'واتساب جماعي للأهالي والطلاب',
    'parent_portal' => 'لوحة تحكم ولي الأمر (رابط خاص)',
    'exam_management' => 'إدارة الامتحانات بالأسئلة والنتائج',
    'academic_performance_analysis' => 'تحليل الأداء الأكاديمي الشامل',
    'faster_support' => 'دعم فني أسرع',
    'advanced_attendance_reports' => 'تقارير حضور متقدمة',
    'advanced_academic_reports' => 'تقارير أكاديمية متقدمة',
    'advanced_export_import' => 'تصدير واستيراد بيانات متقدم',
    'parent_portal_report' => 'تقرير ولي الأمر المتقدم',
    'comprehensive_daily_report' => 'التقرير اليومي الشامل',
    'print_advanced_reports' => 'طباعة التقارير المتقدمة',
];
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>خطط وميزات البرنامج - السكرتير الذكي</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" xintegrity="sha512-SnH5WK+bZxgPHs44uWIX+LLJAJ9/2PkPKZ5QiAj6Ta86w+fsb2x/I0s1VfQWLVl8/6E0lGj33eF0s5F84/y5A==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <script src="https://cdn.tailwindcss.com"></script>
    
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Cairo:wght@400;700;900&display=swap');

        :root {
            --bg-primary: #080c10;
            --bg-secondary: #121820;
            --text-primary: #e2e8f0;
            --text-secondary: #94a3b8;
            --brand-blue: #3b82f6;
            --brand-green: #28a745;
            --brand-purple: #8b5cf6;
            --brand-pink: #ec4899;
            --card-bg: rgba(255, 255, 255, 0.05);
            --card-border: rgba(255, 255, 255, 0.1);
            --glow-color: rgba(147, 51, 234, 0.7);
        }

        body {
            font-family: 'Cairo', sans-serif;
            direction: rtl;
            position: relative;
            background-color: var(--bg-primary);
            color: var(--text-primary);
            overflow-x: hidden;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            line-height: 1.7;
            scroll-behavior: smooth;
        }

        #video-background {
            position: fixed;
            top: 50%;
            left: 50%;
            min-width: 100%;
            min-height: 100%;
            width: auto;
            height: auto;
            z-index: -100;
            transform: translate(-50%, -50%);
            object-fit: cover;
            filter: brightness(0.5);
        }
        
        .overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(135deg, rgba(8, 12, 16, 0.95), rgba(18, 24, 32, 0.9) 70%, rgba(15, 20, 30, 0.8));
            z-index: -99;
        }

        .section {
            padding: 8rem 1rem;
            position: relative;
            z-index: 10;
        }
        
        .section-trigger {
            opacity: 0;
            transform: translateY(40px);
            transition: opacity 1.2s cubic-bezier(0.2, 0.8, 0.2, 1), transform 1.2s cubic-bezier(0.2, 0.8, 0.2, 1);
        }
        .section-trigger.visible {
            opacity: 1;
            transform: translateY(0);
        }

        .animated-gradient-text {
            background: linear-gradient(270deg, var(--brand-blue), var(--brand-purple), var(--brand-green));
            background-size: 600% 600%;
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            animation: gradient-animation 15s ease infinite;
        }

        @keyframes gradient-animation {
            0% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
            100% { background-position: 0% 50%; }
        }
        
        .cta-button {
            background-image: linear-gradient(to right, #007bff, #28a745);
            transition: all 0.3s ease-in-out;
            box-shadow: 0 4px 15px rgba(40, 167, 69, 0.4);
        }
        .cta-button:hover {
            transform: translateY(-3px) scale(1.05);
            box-shadow: 0 6px 20px rgba(40, 167, 69, 0.6);
        }
        
        .plan-card {
            background-color: var(--card-bg);
            backdrop-filter: blur(10px);
            border: 1px solid var(--card-border);
            transition: transform 0.4s cubic-bezier(0.25, 0.8, 0.25, 1), box-shadow 0.4s cubic-bezier(0.25, 0.8, 0.25, 1);
            position: relative;
            overflow: hidden;
        }
        .plan-card:hover {
            transform: translateY(-8px) scale(1.02);
            box-shadow: 0 15px 30px rgba(0,0,0,0.4);
        }

        .plan-card.pro::before {
            content: 'الخطة الأكثر شيوعاً';
            position: absolute;
            top: 20px;
            right: -40px;
            background: linear-gradient(45deg, var(--brand-purple), var(--brand-blue));
            color: white;
            padding: 5px 40px;
            font-size: 0.9rem;
            font-weight: 700;
            transform: rotate(45deg);
            transform-origin: 100% 0%;
            box-shadow: 0 2px 8px rgba(0,0,0,0.2);
            z-index: 10;
        }

        .plan-card .price-section {
            min-height: 100px;
            margin-bottom: 25px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
        }

        .plan-card .price {
            font-family: 'Cairo', sans-serif;
            font-size: 4.5rem;
            font-weight: 900;
            color: var(--text-primary);
            line-height: 1;
            position: relative;
        }
        .plan-card .price.has-discount {
            font-size: 2.5rem;
            text-decoration: line-through;
            color: var(--text-secondary);
            opacity: 0.7;
        }
        .plan-card .discount-price {
            font-family: 'Cairo', sans-serif;
            font-size: 3.5rem;
            font-weight: 900;
            background: linear-gradient(90deg, var(--brand-purple), var(--brand-pink));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            text-fill-color: transparent;
            line-height: 1.5;
            margin-top: 5px;
        }
        
        .btn-choose-plan {
            background: linear-gradient(45deg, var(--brand-green), #4CAF50);
            color: white;
            padding: 15px 35px;
            border-radius: 12px;
            font-size: 1.1rem;
            font-weight: 700;
            text-decoration: none;
            display: inline-block;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.2);
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
            z-index: 1;
        }
        .plan-card.pro .btn-choose-plan {
            background: linear-gradient(45deg, var(--brand-purple), var(--brand-blue));
            box-shadow: 0 15px 40px rgba(139, 92, 246, 0.4);
        }
        .btn-choose-plan:hover {
            transform: translateY(-5px) scale(1.01);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.4);
        }

        .comparison-table-container {
            margin-top: 100px;
            background-color: var(--bg-secondary);
            border-radius: 25px;
            box-shadow: 0 15px 40px rgba(0, 0, 0, 0.2);
            border: 1px solid var(--card-border);
            overflow-x: auto;
            padding: 30px;
        }

        .comparison-table th, .comparison-table td {
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            border-right: 1px solid rgba(255, 255, 255, 0.1);
        }
        .comparison-table th {
            background-color: rgba(255, 255, 255, 0.05);
            color: var(--text-primary);
        }
        .comparison-table tr:hover {
            background-color: rgba(255, 255, 255, 0.03);
        }
        .comparison-table td:first-child {
            background-color: var(--bg-secondary);
            box-shadow: 2px 0 8px rgba(0,0,0,0.1);
        }
        .comparison-table .check-icon {
            color: var(--brand-green);
            filter: drop-shadow(0 0 3px rgba(40, 167, 69, 0.4));
        }
        .comparison-table .times-icon {
            color: var(--text-secondary);
            opacity: 0.3;
        }
        .comparison-table .pro-header {
            background-color: rgba(139, 92, 246, 0.1);
            border-bottom: 3px solid var(--brand-purple);
        }
        .comparison-table .plan-name-header {
            color: var(--brand-blue);
        }
        <?php
            $pro_plan_index = -1;
            foreach ($active_plans as $index => $plan) {
                if (strpos($plan['name'], 'Professional') !== false || strpos($plan['name'], 'Pro') !== false) {
                    $pro_plan_index = $index + 2;
                    break;
                }
            }
            if ($pro_plan_index !== -1) {
                echo ".comparison-table tr td:nth-child({$pro_plan_index}),
                      .comparison-table th:nth-child({$pro_plan_index}) {
                    border-left: 2px solid var(--brand-purple);
                    border-right: 2px solid var(--brand-purple);
                    background-color: rgba(139, 92, 246, 0.03);
                }";
                echo ".comparison-table tr td:nth-child({$pro_plan_index}):first-child {
                    border-left: none;
                }";
            }
        ?>
        #reading-progress {
            position: fixed;
            top: 0;
            right: 0;
            height: 5px;
            background: linear-gradient(90deg, var(--brand-blue), var(--brand-purple), var(--brand-pink));
            z-index: 100;
            width: 0;
            transition: width 0.1s ease-out;
        }

        #back-to-top {
            position: fixed;
            bottom: 2.5rem;
            right: 2.5rem;
            width: 3.5rem;
            height: 3.5rem;
            background-color: var(--brand-blue);
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 5px 15px rgba(59, 130, 246, 0.4);
            transition: opacity 0.4s ease, transform 0.4s ease;
            opacity: 0;
            visibility: hidden;
            z-index: 50;
            cursor: pointer;
        }
        #back-to-top.show {
            opacity: 1;
            visibility: visible;
            transform: translateY(0) scale(1.1);
        }
        #back-to-top:hover {
            background-color: #2563eb;
        }
    </style>
</head>
<body>
    <video autoplay muted loop id="video-background" aria-hidden="true">
        <source src="https://cdn.pixabay.com/video/2019/07/20/25380-350507864_large.mp4" type="video/mp4">
        متصفحك لا يدعم تشغيل الفيديو.
    </video>
    <div class="overlay" aria-hidden="true"></div>

    <div id="reading-progress"></div>

    <main class="flex-grow">
        <section id="plans" class="section container mx-auto text-center flex flex-col items-center justify-center section-trigger">
            <h1 class="text-6xl md:text-7xl font-extrabold animated-gradient-text mb-6 leading-tight">
                اختر الباقة المناسبة لك
            </h1>
            <p class="text-xl text-gray-300 max-w-4xl mx-auto mb-10 leading-relaxed">
                استكشف خططنا المتنوعة المصممة لتلبية احتياجات مركزك التعليمي.
            </p>

            <div class="plans-grid grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-10 max-w-6xl mx-auto">
                <?php if (empty($active_plans)): ?>
                    <p class="col-span-full text-center text-2xl text-gray-400 font-bold">لا توجد خطط اشتراك متاحة حالياً. الرجاء التواصل مع الإدارة.</p>
                <?php else: ?>
                    <?php foreach ($active_plans as $plan): ?>
                        <div class="plan-card p-8 rounded-2xl flex flex-col items-center text-center <?php echo (strpos($plan['name'], 'Professional') !== false || strpos($plan['name'], 'Pro') !== false) ? 'pro' : ''; ?>">
                            <h2 class="text-3xl font-bold text-white mb-3"><?php echo htmlspecialchars($plan['name']); ?></h2>
                            <div class="price-section">
                                <?php 
                                $has_discount = ($plan['discount_price'] !== null && $plan['discount_price'] < $plan['price_per_month'] && $plan['discount_price'] >= 0);
                                ?>
                                <?php if ($has_discount): ?>
                                    <div class="price has-discount"><?php echo number_format($plan['price_per_month'], 0); ?> جنيه</div>
                                    <div class="discount-price"><?php echo number_format($plan['discount_price'], 0); ?> جنيه <span class="text-gray-400">/ شهريًا</span></div>
                                <?php else: ?>
                                    <div class="price"><?php echo number_format($plan['price_per_month'], 0); ?> جنيه <span class="text-gray-400">/ شهريًا</span></div>
                                <?php endif; ?>
                            </div>
                            <p class="description text-gray-400 text-lg mb-6 flex-grow"><?php echo htmlspecialchars($plan['description']); ?></p>
                            <a href="call.php" class="btn-choose-plan w-full mt-4">اختر هذه الباقة</a>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>

        <?php if (!empty($active_plans)): ?>
            <hr class="my-20 border-gray-700 container mx-auto">
            <section id="comparison" class="section container mx-auto text-center section-trigger">
                <h2 class="text-5xl font-extrabold text-white mb-16">مقارنة شاملة للميزات</h2>
                <div class="comparison-table-container">
                    <table class="comparison-table w-full text-xl text-right text-gray-300 rounded-2xl overflow-hidden">
                        <thead>
                            <tr>
                                <th class="py-4 px-6 text-right">الميزة</th>
                                <?php foreach ($active_plans as $plan): ?>
                                    <th class="py-4 px-6 text-center <?php echo (strpos($plan['name'], 'Professional') !== false || strpos($plan['name'], 'Pro') !== false) ? 'pro-header' : ''; ?>">
                                        <div class="plan-name-header text-2xl font-bold"><?php echo htmlspecialchars($plan['name']); ?></div>
                                        <div class="plan-price-header text-sm text-gray-400">
                                            <?php if (($plan['discount_price'] !== null && $plan['discount_price'] < $plan['price_per_month'] && $plan['discount_price'] >= 0)): ?>
                                                <span style="text-decoration: line-through; opacity: 0.7; margin-left: 5px;"><?php echo number_format($plan['price_per_month'], 0); ?> ج.م</span>
                                                <?php echo number_format($plan['discount_price'], 0); ?> ج.م / شهر
                                            <?php else: ?>
                                                <?php echo number_format($plan['price_per_month'], 0); ?> ج.م / شهر
                                            <?php endif; ?>
                                        </div>
                                    </th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($all_feature_keys as $feature_key): ?>
                                <tr>
                                    <td class="py-5 px-6 text-right font-semibold whitespace-nowrap"><?php echo htmlspecialchars($feature_labels[$feature_key] ?? $feature_key); ?></td>
                                    <?php foreach ($active_plans as $plan): ?>
                                        <td class="py-5 px-6 text-center">
                                            <?php if (isset($plan['features_decoded'][$feature_key]) && $plan['features_decoded'][$feature_key] === true): ?>
                                                <i class="fas fa-check-circle check-icon text-2xl"></i>
                                            <?php else: ?>
                                                <i class="fas fa-times-circle times-icon text-2xl"></i>
                                            <?php endif; ?>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>
    </main>

    <footer class="bg-gradient-to-br from-gray-900 to-blue-900 text-gray-300 text-center py-6 shadow-2xl">
        <div class="max-w-4xl mx-auto px-4">
            <p class="text-xl md:text-1xl font-bold mb-2 tracking-wide drop-shadow-sm">
                &copy; <?php echo date('Y'); ?> 
                <span class="text-blue-300 hover:text-blue-200 transition duration-300 drop-shadow-md"><a href='https://www.facebook.com/profile.php?id=61564761521255'>Abdel Baqi Code Art</a></span>. 
                جميع الحقوق محفوظة.
            </p>
            <div class="mb-6 mt-4">
                <a href="https://wa.me/201004273240" 
                   class="inline-flex items-center gap-2 bg-green-600 hover:bg-green-700 text-white font-semibold py-3 px-6 rounded-full transition duration-300 shadow-lg transform hover:scale-105"
                   target="_blank" rel="noopener noreferrer"
                   aria-label="كلمنا على واتساب للدعم الفني">
                    <i class="fab fa-whatsapp-square text-3xl"></i>
                    <span>كلمنا على واتساب للدعم الفني</span>
                </a>
            </div>
            <p class="text-sm tracking-wide text-gray-500 mt-4">
                نظام متكامل لتطوير مراكزك التعليمية.
            </p>
        </div>
    </footer>
    
    <button id="back-to-top" title="العودة للأعلى" aria-label="Back to top" class="group">
        <svg xmlns="http://www.w3.org/2000/svg" class="h-8 w-8 transition-all group-hover:-translate-y-1" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18" />
        </svg>
    </button>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            /**
             * Reading Progress Bar functionality.
             */
            const progressBar = document.getElementById('reading-progress');
            const updateProgressBar = () => {
                const totalHeight = document.body.scrollHeight - window.innerHeight;
                const progress = (window.scrollY / totalHeight) * 100;
                progressBar.style.width = `${progress}%`;
            };
            window.addEventListener('scroll', updateProgressBar);
            window.addEventListener('resize', updateProgressBar);
            updateProgressBar();

            /**
             * Scroll Animation Trigger using Intersection Observer.
             */
            const observerOptions = {
                root: null,
                rootMargin: '0px',
                threshold: 0.2
            };
            const observer = new IntersectionObserver((entries, observer) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('visible');
                        observer.unobserve(entry.target);
                    }
                });
            }, observerOptions);

            document.querySelectorAll('.section-trigger').forEach(element => {
                observer.observe(element);
            });
            
            /**
             * Back to Top Button functionality.
             */
            const backToTopButton = document.getElementById('back-to-top');
            const toggleBackToTopButton = () => {
                if (window.scrollY > 500) {
                    backToTopButton.classList.add('show');
                } else {
                    backToTopButton.classList.remove('show');
                }
            };
            window.addEventListener('scroll', toggleBackToTopButton);
            backToTopButton.addEventListener('click', () => {
                window.scrollTo({
                    top: 0,
                    behavior: 'smooth'
                });
            });
            toggleBackToTopButton();
        });
    </script>
</body>
</html>
