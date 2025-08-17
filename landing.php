<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>سكرتيرك الذكي - نظام متكامل لإدارة المراكز التعليمية</title>
    <meta name="description" content="سكرتيرك الذكي هو نظام برمجي متكامل لأتمتة وتنظيم المهام الإدارية والأكاديمية والمالية للمراكز التعليمية.">
    <meta name="keywords" content="برنامج إدارة مراكز تعليمية, سكرتيرك الذكي, برامج سناتر, نظام مالي, تسجيل طلاب, إدارة حضور, سجل درجات">
    <meta property="og:title" content="سكرتيرك الذكي - نظام متكامل لإدارة المراكز التعليمية">
    <meta property="og:description" content="أتمتة كاملة لإدارة مركزك التعليمي.">
    <meta property="og:image" content="https://via.placeholder.com/1200x630?text=Smart+Secretary">
    <meta property="og:url" content="https://yoursite.com">
    <link rel="icon" href="https://via.placeholder.com/32x32" type="image/png">
    
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" integrity="sha512-SnH5WK+bZxgPHs44uWIX+LLJAJ9/2PkPKZ5QiAj6Ta86w+fsb2x/I0s1VfQWLVl8/6E0lGj33eF0s5F84/y5A==" crossorigin="anonymous" referrerpolicy="no-referrer" />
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
        
        .feature-card {
            background-color: var(--card-bg);
            backdrop-filter: blur(10px);
            border: 1px solid var(--card-border);
            transition: transform 0.4s cubic-bezier(0.25, 0.8, 0.25, 1), box-shadow 0.4s cubic-bezier(0.25, 0.8, 0.25, 1);
        }
        .feature-card:hover {
            transform: translateY(-8px) scale(1.02);
            box-shadow: 0 15px 30px rgba(0,0,0,0.4);
        }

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
<body class="bg-gray-900">

    <video autoplay muted loop id="video-background" aria-hidden="true">
        <source src="https://cdn.pixabay.com/video/2019/07/20/25380-350507864_large.mp4" type="video/mp4">
        متصفحك لا يدعم تشغيل الفيديو.
    </video>
    <div class="overlay" aria-hidden="true"></div>

    <div id="reading-progress"></div>

    <header class="sticky top-0 z-50 bg-black/50 backdrop-blur-md shadow-xl" role="banner">
        <nav class="container mx-auto p-4 flex justify-between items-center" aria-label="Main navigation">
            <a href="#" class="text-3xl font-extrabold animated-gradient-text flex items-center">
                <i class="fas fa-brain text-4xl ml-2"></i>
                سكرتيرك الذكي
            </a>
            <div class="flex items-center space-x-6 space-x-reverse">
                <a href="https://sassistant.ct.ws/features_and_plans.php" class="text-lg text-white hover:text-brand-blue transition" role="menuitem">المميزات</a>
                <a href="https://sassistant.ct.ws/features_and_plans.php" class="text-lg text-white hover:text-brand-green transition" role="menuitem">الأسعار</a>
                <a href="#contact" class="bg-brand-blue text-white px-6 py-3 rounded-full hover:bg-brand-green transition transform hover:scale-105" role="menuitem">اطلب نسخة مجانية</a>
            </div>
        </nav>
    </header>

    <main id="main-content" class="flex-grow">
        <section id="hero" class="section text-center flex flex-col items-center justify-center min-h-[80vh]">
            <div class="container mx-auto px-4 section-trigger">
                <h1 class="text-6xl md:text-7xl font-extrabold animated-gradient-text mb-6 leading-tight">
                    سكرتيرك الذكي
                </h1>
                <h2 class="text-4xl md:text-5xl font-bold text-white mb-8 leading-tight">
                    أداة متكاملة لإدارة المراكز التعليمية بذكاء
                </h2>
                <p class="text-xl text-gray-300 max-w-4xl mx-auto mb-10 leading-relaxed">
                    نظام برمجي متطور يجمع بين القوة والمرونة  لتبسيط كافة مهامك الإدارية والأكاديمية والمالية.
                </p>
                <a href="#contact" class="cta-button inline-block px-14 py-5 text-xl font-semibold text-white rounded-full shadow-2xl">
                    ابدأ رحلتك نحو الأتمتة الآن
                </a>
            </div>
        </section>

        <hr class="my-20 border-gray-700 container mx-auto">

        <section id="features" class="section py-20">
            <div class="container mx-auto px-4 text-center">
                <h2 class="text-5xl font-extrabold text-white mb-16 section-trigger">اكتشف جميع مميزاتنا وباقات الأسعار 🚀</h2>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-10 max-w-6xl mx-auto">
                    <div class="feature-card p-8 rounded-2xl flex flex-col items-center text-center section-trigger">
                        <div class="text-6xl text-brand-blue mb-6">
                            <i class="fas fa-user-graduate"></i>
                        </div>
                        <h3 class="text-2xl font-bold text-white mb-3">إدارة الطلاب</h3>
                        <ul class="text-gray-400 text-lg text-right w-full space-y-2">
                            <li class="flex items-start">
                                <span class="ml-2 mt-1 text-brand-blue"><i class="fas fa-check-circle"></i></span>
                                <span>تسجيل وإدارة بيانات الطلاب وأكوادهم الفريدة.</span>
                            </li>
                            <li class="flex items-start">
                                <span class="ml-2 mt-1 text-brand-blue"><i class="fas fa-check-circle"></i></span>
                                <span>ملفات شخصية شاملة لكل طالب (درجات، حضور، مدفوعات).</span>
                            </li>
                            <li class="flex items-start">
                                <span class="ml-2 mt-1 text-brand-blue"><i class="fas fa-check-circle"></i></span>
                                <span>طباعة أكواد الطلاب كبطاقات لتسجيل الحضور السريع.</span>
                            </li>
                            <li class="flex items-start">
                                <span class="ml-2 mt-1 text-brand-blue"><i class="fas fa-check-circle"></i></span>
                                <span>تقارير مفصلة عن أداء الطالب الأكاديمي.</span>
                            </li>
                        </ul>
                    </div>

                    <div class="feature-card p-8 rounded-2xl flex flex-col items-center text-center section-trigger">
                        <div class="text-6xl text-brand-green mb-6">
                            <i class="fas fa-wallet"></i>
                        </div>
                        <h3 class="text-2xl font-bold text-white mb-3">إدارة العمليات المالية</h3>
                        <ul class="text-gray-400 text-lg text-right w-full space-y-2">
                            <li class="flex items-start">
                                <span class="ml-2 mt-1 text-brand-green"><i class="fas fa-check-circle"></i></span>
                                <span>تسجيل دقيق لجميع المدفوعات والمصروفات.</span>
                            </li>
                            <li class="flex items-start">
                                <span class="ml-2 mt-1 text-brand-green"><i class="fas fa-check-circle"></i></span>
                                <span>تقارير مالية يومية وشاملة للمتحصلات وصافي الربح.</span>
                            </li>
                            <li class="flex items-start">
                                <span class="ml-2 mt-1 text-brand-green"><i class="fas fa-check-circle"></i></span>
                                <span>نظام صلاحيات محكم لضمان أمن وخصوصية البيانات المالية.</span>
                            </li>
                            <li class="flex items-start">
                                <span class="ml-2 mt-1 text-brand-green"><i class="fas fa-check-circle"></i></span>
                                <span>تتبع الأرباح والخسائر بسهولة وفعالية.</span>
                            </li>
                        </ul>
                    </div>
                    
                    <div class="feature-card p-8 rounded-2xl flex flex-col items-center text-center section-trigger">
                        <div class="text-6xl text-brand-purple mb-6">
                            <i class="fas fa-tasks"></i>
                        </div>
                        <h3 class="text-2xl font-bold text-white mb-3">إدارة الواجبات والدرجات</h3>
                        <ul class="text-gray-400 text-lg text-right w-full space-y-2">
                            <li class="flex items-start">
                                <span class="ml-2 mt-1 text-brand-purple"><i class="fas fa-check-circle"></i></span>
                                <span>إنشاء وتحديد تفاصيل الواجبات بشكل مرن.</span>
                            </li>
                            <li class="flex items-start">
                                <span class="ml-2 mt-1 text-brand-purple"><i class="fas fa-check-circle"></i></span>
                                <span>تقييم الواجبات وتحديد حالتها وإضافة النقاط.</span>
                            </li>
                            <li class="flex items-start">
                                <span class="ml-2 mt-1 text-brand-purple"><i class="fas fa-check-circle"></i></span>
                                <span>سجل درجات آلي يسهل متابعة تقدم الطالب.</span>
                            </li>
                            <li class="flex items-start">
                                <span class="ml-2 mt-1 text-brand-purple"><i class="fas fa-check-circle"></i></span>
                                <span>لوحة شرف للطلاب المتميزين بناءً على أدائهم.</span>
                            </li>
                        </ul>
                    </div>
                </div>
                <a href="https://sassistant.ct.ws/features_and_plans.php" class="cta-button inline-block px-14 py-5 text-xl font-semibold text-white rounded-full shadow-2xl mt-16">
                    شاهد جميع المميزات والباقات
                </a>
            </div>
        </section>

        <hr class="my-20 border-gray-700 container mx-auto">

        <section id="testimonials" class="section py-20 text-center">
            <div class="container mx-auto px-4 section-trigger">
                <h2 class="text-5xl font-extrabold text-white mb-16">ماذا يقول عملاؤنا؟</h2>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-10">
                    <div class="feature-card p-8 rounded-2xl text-center">
                        <i class="fas fa-quote-left text-brand-purple text-4xl mb-4"></i>
                        <p class="text-gray-300 text-lg mb-6">"النظام سهل الاستخدام وساهم بشكل كبير في تنظيم مركزنا. أصبح تتبع الطلاب والميزانية أسهل بكثير."</p>
                        <div class="text-white font-bold text-xl">أ. محمد علي</div>
                        <div class="text-gray-400">مدير مركز الأمل التعليمي</div>
                    </div>
                    <div class="feature-card p-8 rounded-2xl text-center">
                        <i class="fas fa-quote-left text-brand-purple text-4xl mb-4"></i>
                        <p class="text-gray-300 text-lg mb-6">"لوحة التحكم المالية مذهلة! أصبحت الآن أرى الأرباح والخسائر بوضوح تام، مما ساعدني في اتخاذ قرارات أفضل."</p>
                        <div class="text-white font-bold text-xl">أ. فاطمة أحمد</div>
                        <div class="text-gray-400">صاحبة أكاديمية المستقبل</div>
                    </div>
                </div>
            </div>
        </section>

        <hr class="my-20 border-gray-700 container mx-auto">

        <section id="contact" class="section py-20 text-center cta-section">
            <div class="container mx-auto px-4 max-w-4xl section-trigger">
                <h2 class="text-5xl font-extrabold text-white mb-6">هل أنت مستعد لتطوير مركزك؟</h2>
                <p class="text-xl text-gray-300 max-w-3xl mx-auto mb-10 leading-relaxed">
                    اطلب الآن عرضاً تجريبياً مجانياً واكتشف كيف يمكن "لسكرتيرك الذكي" أن يحدث ثورة في إدارة مركزك التعليمي.
                </p>
                <form class="bg-gray-800 p-8 rounded-3xl shadow-xl border-2 border-brand-purple">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                        <input type="text" placeholder="الاسم الكامل" class="p-4 rounded-xl bg-gray-700 text-white placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-brand-purple" required aria-label="Full Name">
                        <input type="email" placeholder="البريد الإلكتروني" class="p-4 rounded-xl bg-gray-700 text-white placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-brand-purple" required aria-label="Email Address">
                    </div>
                    <input type="text" placeholder="اسم المركز التعليمي" class="w-full p-4 rounded-xl bg-gray-700 text-white placeholder-gray-400 mb-6 focus:outline-none focus:ring-2 focus:ring-brand-purple" aria-label="Educational Center Name">
                    <textarea placeholder="رسالتك أو استفسارك" rows="4" class="w-full p-4 rounded-xl bg-gray-700 text-white placeholder-gray-400 mb-6 focus:outline-none focus:ring-2 focus:ring-brand-purple" aria-label="Your message or inquiry"></textarea>
                    <button type="submit" class="cta-button w-full px-14 py-5 text-xl font-semibold text-white rounded-full shadow-xl">
                        اطلب نسختك التجريبية الآن
                    </button>
                </form>
            </div>
        </section>
    </main>

    <footer class="bg-gradient-to-br from-gray-900 to-blue-900 text-gray-300 text-center py-6 shadow-2xl">
        <div class="max-w-4xl mx-auto px-4">
            <div class="mb-6 border-b border-gray-700 pb-4">
                <p class="text-xl md:text-2xl font-bold tracking-wide drop-shadow-sm mb-2">
                    <span class="font-extrabold text-blue-300">نصنع الفرق</span> ونرتقي بالإبداع ليترك بصمة.
                </p>
            </div>
            <p class="text-xl md:text-1xl font-bold mb-2 tracking-wide drop-shadow-sm">
                &copy; 2025 
                <span class="text-blue-300 hover:text-blue-200 transition duration-300 drop-shadow-md"><a href='https://www.facebook.com/profile.php?id=61564761521255'>Abdel Baqi Code Art</a></span>. 
                جميع الحقوق محفوظة.
            </p>
            <div class="mb-6">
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
            updateProgressBar(); // Initial call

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
            toggleBackToTopButton(); // Initial call
        });
    </script>
</body>
</html>