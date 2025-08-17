<!DOCTYPE html>
<html lang="ar">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تحديث برنامج سمارت سكرتاري - تصميم فاخر</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@200..1000&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/7.0.0/css/all.min.css" integrity="sha512-DxV+EoADOkOygM4IR9yXP8Sb2qwgidEmeqAEmDKIOfPRQZOWbXCzLC6vjbZyy0vPisbH2SyW27+ddLVCN+OMzQ==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <style>
        :root {
            --primary-dark: #121F3D; /* أزرق داكن جداً جداً */
            --primary-light: #1D3360; /* أزرق داكن */
            --accent-gold: #FFD700; /* ذهبي فاخر */
            --text-color-light: #E0E0E0; /* لون نص فاتح للتباين */
            --card-bg: rgba(255, 255, 255, 0.05); /* خلفية كارد شفافة جداً */
            --border-glow: #3E82FD; /* توهج أزرق نيون */
        }

        body {
            font-family: 'Cairo', sans-serif;
            display: flex;
            flex-direction: column; /* لترتيب المحتوى والتذييل عمودياً */
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            margin: 0;
            background: linear-gradient(135deg, var(--primary-dark), var(--primary-light));
            color: var(--text-color-light);
            text-align: center;
            overflow: hidden;
            position: relative;
        }

        /* خلفية الجسيمات المتحركة */
        .stars {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: transparent;
            overflow: hidden;
            z-index: 1;
        }

        .star-layer-1, .star-layer-2, .star-layer-3 {
            position: absolute;
            width: 100%;
            height: 100%;
            top: 0;
            left: 0;
            background-repeat: repeat;
            animation: moveLayers linear infinite;
        }

        .star-layer-1 {
            background-image: radial-gradient(white 1px, transparent 1px);
            background-size: 50px 50px;
            animation-duration: 100s;
            opacity: 0.6;
            transform: scale(0.8);
        }
        .star-layer-2 {
            background-image: radial-gradient(white 1px, transparent 1px);
            background-size: 80px 80px;
            animation-duration: 150s;
            opacity: 0.4;
            transform: scale(0.9);
        }
        .star-layer-3 {
            background-image: radial-gradient(white 1px, transparent 1px);
            background-size: 120px 120px;
            animation-duration: 200s;
            opacity: 0.2;
            transform: scale(1.1);
        }

        @keyframes moveLayers {
            from { background-position: 0 0; }
            to { background-position: 100% 100%; }
        }

        @keyframes twinkle {
            0%, 100% { opacity: 0.7; transform: scale(1); }
            50% { opacity: 1; transform: scale(1.2); }
        }

        .container {
            background: var(--card-bg);
            padding: 60px 40px;
            border-radius: 25px;
            box-shadow: 0 0 40px rgba(0, 0, 0, 0.6);
            max-width: 700px;
            width: 90%;
            border: 2px solid var(--border-glow);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            animation: fadeInFromTop 1s ease-out forwards;
            z-index: 10;
            position: relative;
            margin-bottom: 10px; /* مسافة بين الكارد والتذييل */
        }

        .container::before {
            content: '';
            position: absolute;
            top: -5px;
            left: -5px;
            right: -5px;
            bottom: -5px;
            background: linear-gradient(45deg, var(--accent-gold), var(--border-glow), var(--accent-gold));
            filter: blur(25px);
            z-index: -1;
            border-radius: 30px;
            opacity: 0.6;
            animation: borderPulse 4s infinite alternate;
        }

        @keyframes borderPulse {
            0% { opacity: 0.4; transform: scale(1); }
            50% { opacity: 0.8; transform: scale(1.02); }
            100% { opacity: 0.4; transform: scale(1); }
        }

        @keyframes fadeInFromTop {
            from { opacity: 0; transform: translateY(-80px) scale(0.8); }
            to { opacity: 1; transform: translateY(0) scale(1); }
        }

        h1 {
            color: var(--accent-gold);
            margin-bottom: 30px;
            font-size: 4em;
            font-weight: 900;
            text-shadow: 0 0 25px rgba(255, 215, 0, 0.8);
            letter-spacing: 3px;
            animation: textSparkle 2.5s infinite alternate, textSlideIn 1.2s ease-out 0.2s forwards;
            position: relative;
        }

        @keyframes textSparkle {
            0%, 100% { text-shadow: 0 0 15px var(--accent-gold), 0 0 30px rgba(255, 215, 0, 0.4); }
            50% { text-shadow: 0 0 25px var(--accent-gold), 0 0 45px rgba(255, 215, 0, 0.8), 0 0 60px rgba(255, 215, 0, 0.2); }
        }

        @keyframes textSlideIn {
            from { opacity: 0; transform: translateX(-50px); }
            to { opacity: 1; transform: translateX(0); }
        }

        p {
            font-size: 1.5em;
            line-height: 1.8;
            color: var(--text-color-light);
            margin-bottom: 40px;
            opacity: 0;
            animation: textFadeInUp 1.8s ease-out 0.8s forwards;
            text-shadow: 1px 1px 3px rgba(0, 0, 0, 0.4);
        }

        @keyframes textFadeInUp {
            from { opacity: 0; transform: translateY(30px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .spinner-wrapper {
            margin: 50px auto;
            position: relative;
            width: 130px;
            height: 130px;
            perspective: 1000px;
            transform-style: preserve-3d;
        }

        .spinner {
            border: 15px solid rgba(255, 215, 0, 0.15);
            border-top: 15px solid var(--accent-gold);
            border-left: 15px solid var(--accent-gold);
            border-radius: 50%;
            width: 100px;
            height: 100px;
            animation: spinComplex 2.5s cubic-bezier(0.68, -0.55, 0.27, 1.55) infinite, spinnerGlow 3s infinite alternate;
            display: inline-block;
            box-shadow: 0 0 30px var(--accent-gold), inset 0 0 15px rgba(255, 215, 0, 0.5);
        }

        .spinner-icon {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            color: var(--accent-gold);
            font-size: 5em;
            text-shadow: 0 0 15px var(--accent-gold);
            animation: iconPulse 2s infinite alternate;
        }

        @keyframes spinComplex {
            0% { transform: rotateY(0deg) rotateX(0deg) rotateZ(0deg); }
            25% { transform: rotateY(180deg) rotateX(90deg) rotateZ(45deg); }
            50% { transform: rotateY(360deg) rotateX(180deg) rotateZ(90deg); }
            75% { transform: rotateY(540deg) rotateX(270deg) rotateZ(135deg); }
            100% { transform: rotateY(720deg) rotateX(360deg) rotateZ(180deg); }
        }

        @keyframes spinnerGlow {
            0% { box-shadow: 0 0 20px var(--accent-gold); }
            100% { box-shadow: 0 0 45px var(--accent-gold), 0 0 60px rgba(255, 215, 0, 0.4); }
        }

        @keyframes iconPulse {
            0%, 100% { transform: translate(-50%, -50%) scale(1); opacity: 0.8; }
            50% { transform: translate(-50%, -50%) scale(1.1); opacity: 1; }
        }

        /* تنسيق التذييل الجديد */
        .footer {
            margin-top: 20px;
            padding: 15px 0;
            color: rgba(255, 255, 255, 0.6); /* لون نص أفتح */
            font-size: 1.1em;
            letter-spacing: 0.5px;
            text-shadow: 0 0 5px rgba(0, 0, 0, 0.3);
            z-index: 10;
        }
        .footer span {
            color: var(--accent-gold); /* لون ذهبي للعبارة المميزة */
            font-weight: 700;
            text-shadow: 0 0 8px rgba(255, 215, 0, 0.4);
        }


        /* Responsive design */
        @media (max-width: 768px) {
            .container {
                padding: 40px 20px;
                margin-bottom: 20px;
            }
            h1 {
                font-size: 2.8em;
                letter-spacing: 1px;
            }
            p {
                font-size: 1.1em;
                margin-bottom: 30px;
            }
            .spinner-wrapper {
                width: 100px;
                height: 100px;
                margin: 40px auto;
            }
            .spinner {
                width: 75px;
                height: 75px;
                border-width: 12px;
            }
            .spinner-icon {
                font-size: 3.5em;
            }
            .footer {
                font-size: 0.9em;
                padding: 10px 0;
            }
        }
    </style>
</head>
<body>
    <div class="stars">
        <div class="star-layer-1"></div>
        <div class="star-layer-2"></div>
        <div class="star-layer-3"></div>
    </div>
    <div class="container">
        <h1>برنامج سمارت سكرتاري</h1>
        <p>
            نحن نقوم حالياً بإجراء تحديثات هامة لتحسين أداء وميزات برنامج "سمارت سكرتاري".
            <br>
            نعمل بجد لضمان أفضل تجربة ممكنة لك.
        </p>
        <div class="spinner-wrapper">
            <div class="spinner"></div>
            <i class="fas fa-sync-alt spinner-icon"></i>
        </div>
        <p>
            نرجو منك الانتظار بضع لحظات.
            <br>
            سنعود للعمل بكامل طاقتنا قريباً جداً.
            <br>شكراً جزيلاً لصبركم وتفهمكم.<br>
            <p>عبد الباقي كود آرت <span style="display:block;">نصنع الفرق ونرتقي بالإبداع ليترك بصمة</span></p>
        </p>
    </div>


</body>
</html>