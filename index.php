<?php
session_start();
if (isset($_SESSION['user_id'])) { 
    header("Location: home.php"); 
    exit; 
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تسجيل الدخول | ثانوية أول نوفمبر 1954</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Tajawal:wght@300;400;500;700;800&display=swap');
        :root {
            --bg-body: linear-gradient(135deg, #1e3a8a, #3b82f6);
            --glass-bg: rgba(255, 255, 255, 0.95);
            --primary: #2563eb;
            --error: #ef4444;
        }
        * { box-sizing: border-box; font-family: 'Tajawal', sans-serif; outline: none; }
        body { margin: 0; min-height: 100vh; background: var(--bg-body); display: flex; align-items: center; justify-content: center; padding: 20px; position: relative; overflow: hidden; }
        
        .bg-circle { position: absolute; border-radius: 50%; background: rgba(255,255,255,0.05); z-index: 0; }
        .c1 { width: 300px; height: 300px; top: -50px; right: -50px; }
        .c2 { width: 200px; height: 200px; bottom: -30px; left: -30px; }

        .auth-card {
            background: var(--glass-bg);
            backdrop-filter: blur(10px);
            width: 100%; max-width: 420px;
            padding: 40px;
            border-radius: 24px;
            box-shadow: 0 20px 50px rgba(0,0,0,0.3), 0 10px 10px rgba(0,0,0,0.1);
            position: relative; z-index: 10;
            animation: slideUp 0.8s cubic-bezier(0.2, 0.8, 0.2, 1);
        }
        @keyframes slideUp { from { opacity: 0; transform: translateY(30px); } to { opacity: 1; transform: translateY(0); } }

        .auth-header { text-align: center; margin-bottom: 35px; }
        .auth-logo { font-size: 2rem; font-weight: 800; color: var(--primary); text-shadow: 0 4px 10px rgba(37, 99, 235, 0.3); margin-bottom: 10px; }
        .auth-subtitle { color: #6b7280; font-size: 1rem; }

        .input-group { position: relative; margin-bottom: 25px; }
        .input-field {
            width: 100%; padding: 16px 45px 16px 20px; border-radius: 12px;
            border: 2px solid #e2e8f0; background: #f1f5f9;
            color: #1f2937; font-size: 1rem; transition: all 0.3s ease;
            box-shadow: inset 2px 2px 5px rgba(0,0,0,0.05);
        }
        .input-field:focus { background: #fff; border-color: var(--primary); box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.1); }
        
        .input-field.error { border-color: var(--error); background: #fff1f2; animation: shake 0.4s cubic-bezier(.36,.07,.19,.97) both; }
        .input-field.error + .input-icon { color: var(--error); }

        @keyframes shake {
            10%, 90% { transform: translateX(0); }
            20%, 80% { transform: translateX(-8px); }
            30%, 50%, 70% { transform: translateX(4px); }
            40%, 60% { transform: translateX(-4px); }
        }

        .input-icon { position: absolute; right: 15px; top: 50%; transform: translateY(-50%); color: #9ca3af; transition: color 0.3s; right: 15px; /* التأكد من بقائها جهة اليمين */
    left: auto;  /* إلغاء أي تأثير لجهة اليسار */}
        .input-field:focus + .input-icon { color: var(--primary); }

        .error-msg { font-size: 0.8rem; color: var(--error); margin-top: 6px; display: none; animation: fadeIn 0.3s; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(-5px); } to { opacity: 1; transform: translateY(0); } }

        .submit-btn {
            width: 100%; padding: 16px; border: none; border-radius: 12px;
            background: linear-gradient(135deg, var(--primary), #1d4ed8); color: white;
            font-size: 1.1rem; font-weight: 700; cursor: pointer;
            transition: transform 0.3s, box-shadow 0.3s; position: relative; overflow: hidden;
            box-shadow: 0 10px 20px rgba(37, 99, 235, 0.3);
        }
        .submit-btn:hover { transform: translateY(-2px); box-shadow: 0 15px 25px rgba(37, 99, 235, 0.4); }

        .spinner {
            display: none; width: 20px; height: 20px; border: 3px solid rgba(255,255,255,0.3);
            border-radius: 50%; border-top-color: #fff; animation: spin 1s linear infinite;
            position: absolute; left: 20px; top: 50%; transform: translateY(-50%);
        }
        @keyframes spin { 100% { transform: translateY(-50%) rotate(360deg); } }

        .auth-footer { text-align: center; margin-top: 20px; color: #6b7280; font-size: 0.95rem; }
        .auth-footer a { color: var(--primary); font-weight: 700; text-decoration: none; }

        .back-link { position: absolute; top: 20px; left: 20px; font-size: 1.5rem; color: rgba(255,255,255,0.7); text-decoration: none; transition: 0.3s; z-index: 20; }
        .back-link:hover { color: #fff; transform: translateX(-5px); }
    </style>
</head>
<body>
    <a href="register.php" class="back-link" title="تسجيل حساب جديد">➜</a>
    <div class="bg-circle c1"></div>
    <div class="bg-circle c2"></div>

    <div class="auth-card">
        <div class="auth-header">
            <div class="auth-logo"> ثانوية أول نوفمبر 1954 مكيرة</div>
            <p class="auth-subtitle">مرحباً بعودتك</p>
        </div>

        <form id="loginForm">
            <div class="input-group">
                <input type="email" id="email" class="input-field" placeholder="البريد الإلكتروني" required>
                <i class="fas fa-envelope input-icon"></i>
                <div class="error-msg" id="err-email"></div>
            </div>

            <div class="input-group">
                <input type="password" id="password" class="input-field" placeholder="كلمة المرور" required>
                <i class="fas fa-lock input-icon"></i>
                <div class="error-msg" id="err-pass"></div>
            </div>

            <button type="submit" class="submit-btn" id="btnSubmit">
                <span id="btnText">دخول</span>
                <div class="spinner" id="btnSpinner"></div>
            </button>
        </form>

        <div class="auth-footer">
            ليس لديك حساب؟ <a href="register.php">إنشاء حساب جديد</a>
        </div>
    </div>

<script>
    const form = document.getElementById('loginForm');
    const btn = document.getElementById('btnSubmit');
    const btnText = document.getElementById('btnText');
    const spinner = document.getElementById('btnSpinner');

    // دالة عرض الخطأ (اهتزاز + لون أحمر + نص)
    function showError(elementId, msg) {
        const input = document.getElementById(elementId);
        const errDiv = document.getElementById('err-' + elementId);
        
        input.classList.add('error');
        // تنظيف أي رسائل سابقة
        const parent = input.parentElement;
        const errs = parent.querySelectorAll('.error-msg');
        errs.forEach(e => e.style.display = 'none');
        
        errDiv.textContent = msg;
        errDiv.style.display = 'block';
    }

    // دالة مسح الخطأ
    function clearError(elementId) {
        const input = document.getElementById(elementId);
        input.classList.remove('error');
        const errDiv = document.getElementById('err-' + elementId);
        errDiv.style.display = 'none';
    }

    form.addEventListener('submit', async function(e) {
        e.preventDefault();

        // تفعيل التحميل
        btn.disabled = true;
        btnText.style.opacity = '0';
        spinner.style.display = 'block';

        const email = document.getElementById('email').value;
        const pass = document.getElementById('password').value;

        try {
            const res = await fetch('login.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ email: email, password: pass })
            });

            // قراءة JSON فقط
            const data = await res.json();

            if (data.status === 'success') {
                window.location.href = 'home.php';
            } else {
                // في حالة الخطأ، نعرض الرسالة تحت الحقل المناسب
                if (data.message.includes('كلمة المرور')) {
                    showError('password', data.message);
                    clearError('email');
                } else {
                    // خطأ عام (بريد أو كلمة مرور)
                    showError('email', data.message);
                    showError('password', data.message);
                }
                
                // إعادة الزر لحالته الطبيعية
                btn.disabled = false;
                btnText.style.opacity = '1';
                spinner.style.display = 'none';
            }
        } catch (err) {
            console.error(err);
            showErrors("حدث خطأ في الاتصال بالخادم");
            btn.disabled = false;
            btnText.style.opacity = '1';
            spinner.style.display = 'none';
        }
    });

    function showErrors(msg) {
        showError('email', msg);
        showError('password', msg);
    }

    // تنظيف الأخطاء عند الكتابة
    document.getElementById('email').addEventListener('input', function() { clearError('email'); });
    document.getElementById('password').addEventListener('input', function() { clearError('password'); });
</script>

</body>
</html>