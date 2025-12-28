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
<title>تسجيل حساب</title>

<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">

<style>
/* ===== أساسيات ===== */
*{
    box-sizing:border-box;
    font-family:'Cairo',sans-serif;
}

body{
    margin:0;
    height:100vh;
    background:#0f172a;
    display:flex;
    align-items:center;
    justify-content:center;
    color:#f8fafc;
}

/* ===== البطاقة ===== */
.card{
    width:360px;
    background:#1e293b;
    padding:32px;
    border-radius:18px;
    box-shadow:0 25px 50px rgba(0,0,0,.6);
}

.title{
    text-align:center;
    font-size:1.6rem;
    font-weight:700;
}

.subtitle{
    text-align:center;
    color:#94a3b8;
    font-size:.9rem;
    margin-bottom:25px;
}

/* ===== الحقول ===== */
.group{
    margin-bottom:18px;
}

.group input{
    width:100%;
    padding:14px;
    border-radius:12px;
    border:1px solid #334155;
    background:#020617;
    color:#f8fafc;
    font-size:.95rem;
}

.group input:focus{
    border-color:#3b82f6;
    outline:none;
}

/* ===== خطأ الحقل ===== */
.input-error{
    border-color:#ef4444 !important;
    background:rgba(239,68,68,.15) !important;
    animation:shake .4s;
}

/* ===== رسالة الخطأ (أحمر صريح) ===== */
.error-text{
    display:none;
    color:#ef4444;
    font-size:.8rem;
    margin-top:6px;
    font-weight:600;
}

/* ===== أنيميشن ===== */
@keyframes shake{
    20%{transform:translateX(-6px)}
    40%{transform:translateX(6px)}
    60%{transform:translateX(-4px)}
    80%{transform:translateX(4px)}
}

/* ===== زر ===== */
button{
    width:100%;
    padding:14px;
    border:none;
    border-radius:12px;
    background:#3b82f6;
    color:#fff;
    font-size:1rem;
    font-weight:600;
    cursor:pointer;
}

button:disabled{
    opacity:.6;
    cursor:not-allowed;
}

/* ===== سبينر ===== */
.spinner{
    display:none;
    margin:12px auto 0;
    width:24px;
    height:24px;
    border:3px solid rgba(255,255,255,.3);
    border-top-color:#fff;
    border-radius:50%;
    animation:spin 1s linear infinite;
}

@keyframes spin{
    to{transform:rotate(360deg)}
}

/* ===== تسجيل الدخول ===== */
.login-link{
    margin-top:18px;
    text-align:center;
    font-size:.9rem;
    color:#94a3b8;
}

.login-link a{
    color:#3b82f6;
    font-weight:700;
    text-decoration:none;
}

.login-link a:hover{
    text-decoration:underline;
}

/* ===== نجاح ===== */
.success{
    position:fixed;
    inset:0;
    background:rgba(2,6,23,.96);
    display:none;
    align-items:center;
    justify-content:center;
    flex-direction:column;
    z-index:999;
}

.success.show{
    display:flex;
}

.success .icon{
    width:90px;
    height:90px;
    background:#10b981;
    border-radius:50%;
    display:flex;
    align-items:center;
    justify-content:center;
    font-size:38px;
    color:#fff;
}

.success .text{
    margin-top:15px;
    font-size:1.4rem;
    font-weight:700;
}
</style>
</head>

<body>

<div class="card">
    <div class="title">ثانوية اول نوفمبر 1954</div>
    <div class="subtitle">انشاء حساب جديد</div>

    <form id="form">

        <div class="group">
            <input id="name" type="text" placeholder="الاسم الكامل">
            <div class="error-text" id="err-name"></div>
        </div>

        <div class="group">
            <input id="email" type="email" placeholder="البريد الإلكتروني">
            <div class="error-text" id="err-email"></div>
        </div>

        <div class="group">
            <input id="password" type="password" placeholder="كلمة المرور">
            <div class="error-text" id="err-password"></div>
        </div>

        <div class="group">
            <input id="confirm" type="password" placeholder="تأكيد كلمة المرور">
            <div class="error-text" id="err-confirm"></div>
        </div>

        <button id="btn">إنشاء الحساب</button>
        <div class="spinner" id="spinner"></div>
    </form>

    <div class="login-link">
        لديك حساب؟ <a href="index.php">تسجيل الدخول</a>
    </div>
</div>

<div class="success" id="success">
    <div class="icon">✓</div>
    <div class="text">تم التسجيل بنجاح</div>
</div>

<script>
const form = document.getElementById('form');
const btn = document.getElementById('btn');
const spinner = document.getElementById('spinner');

const fields = {
    name: document.getElementById('name'),
    email: document.getElementById('email'),
    password: document.getElementById('password'),
    confirm: document.getElementById('confirm')
};

function clearErrors(){
    for(const k in fields){
        fields[k].classList.remove('input-error');
        document.getElementById('err-'+k).style.display='none';
    }
}

function showError(field,msg){
    fields[field].classList.add('input-error');
    const e = document.getElementById('err-'+field);
    e.textContent = msg;
    e.style.display = 'block';
}

function loading(state){
    btn.disabled = state;
    spinner.style.display = state ? 'block' : 'none';
}

form.addEventListener('submit',function(e){
    e.preventDefault();
    clearErrors();

    let valid = true;

    if(fields.name.value.trim().length < 6){
        showError('name','الاسم يجب أن يكون 6 أحرف على الأقل');
        valid = false;
    }

    if(!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(fields.email.value)){
        showError('email','صيغة البريد الإلكتروني غير صحيحة');
        valid = false;
    }

    if(!/^(?=.*[A-Z])(?=.*\d).{8,}$/.test(fields.password.value)){
        showError(
            'password',
            'يجب أن تحتوي على 8 أحرف على الأقل، حرف كبير ورقم'
        );
        valid = false;
    }

    if(fields.password.value !== fields.confirm.value){
        showError('confirm','كلمتا المرور غير متطابقتين');
        valid = false;
    }

    if(!valid) return;

    loading(true);

    const xhr = new XMLHttpRequest();
    xhr.open('POST','register_action.php',true);
    xhr.onload = function(){
        loading(false);
        const res = JSON.parse(xhr.responseText);

        if(res.status === 'success'){
            document.getElementById('success').classList.add('show');
            setTimeout(()=>location.href='home.php',2000);
        }
        else if(res.status === 'name_exists'){
            showError('name','هذا الاسم مستخدم بالفعل');
        }
        else if(res.status === 'email_exists'){
            showError('email','هذا البريد مسجل مسبقًا');
        }
        else if(res.status === 'weak_password'){
            showError(
                'password',
                'كلمة المرور لا تستوفي الشروط المطلوبة'
            );
        }
    };

    const fd = new FormData();
    fd.append('name',fields.name.value);
    fd.append('email',fields.email.value);
    fd.append('password',fields.password.value);
    xhr.send(fd);
});
</script>

</body>
</html>