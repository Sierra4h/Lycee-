<?php    
session_start();    

// التحقق من تسجيل الدخول
if (!isset($_SESSION['user_id'])) { 
    header("Location: index.php"); 
    exit; 
}    

include 'db.php';    

// CSRF بسيط للاستضافة المجانية
if (!isset($_SESSION['csrf'])) {
    $_SESSION['csrf'] = session_id();
}
$csrf_token = $_SESSION['csrf'];

// معلومات المستخدم الحالي
$user_id = $_SESSION['user_id'];    
$u_sql = "SELECT * FROM users WHERE id='$user_id'";    
$user_res = $conn->query($u_sql);    
$user = $user_res->fetch_assoc();    
$user_img = !empty($user['avatar']) ? $user['avatar'] : 'default.png';    
$current_user_avatar_path = file_exists('uploads/avatars/'.$user_img) ? 'uploads/avatars/'.$user_img : 'default.png';    

// تحديد الوقت
date_default_timezone_set('Africa/Algiers');    

// جلب المنشورات
$posts_sql = "SELECT posts.*, users.name, users.color, users.avatar,    
                     (SELECT COUNT(*) FROM likes WHERE likes.post_id = posts.id) as like_count,    
                     (SELECT COUNT(*) FROM comments WHERE comments.post_id = posts.id) as comment_count,    
                     (SELECT COUNT(*) FROM likes WHERE likes.post_id = posts.id AND likes.user_id = $user_id) as user_liked    
              FROM posts JOIN users ON posts.user_id = users.id ORDER BY posts.created_at DESC";    
$posts_result = $conn->query($posts_sql);    
?>    
<!DOCTYPE html>    
<html lang="ar" dir="rtl">    
<head>    
    <meta charset="UTF-8">    
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0">    
    <meta name="description" content="الرواق الرقمي - ثانوية أول نوفمبر 1954">    
    <title>ثانوية أول نوفمبر | الرواق الرقمي</title>    
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">    
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">    
    <style>    
    :root { 
        --primary: #4f46e5; 
        --primary-dark: #4338ca;
        --secondary: #f43f5e; 
        --secondary-dark: #e11d48;
        --success: #10b981;
        --warning: #f59e0b;
        --info: #3b82f6;
        --bg: #f8fafc; 
        --card: #ffffff; 
        --text-main: #0f172a; 
        --text-muted: #64748b;
        --border: #e2e8f0;
        --shadow: rgba(0, 0, 0, 0.08);
        --hover: rgba(79, 70, 229, 0.05);
    }    
    
    .dark-mode {
        --primary: #6366f1;
        --primary-dark: #4f46e5;
        --secondary: #ec4899;
        --secondary-dark: #db2777;
        --success: #34d399;
        --warning: #fbbf24;
        --info: #60a5fa;
        --bg: #0f172a; 
        --card: #1e293b; 
        --text-main: #f1f5f9; 
        --text-muted: #94a3b8;
        --border: #334155;
        --shadow: rgba(0, 0, 0, 0.3);
        --hover: rgba(99, 102, 241, 0.1);
    }
    
    * { 
        margin: 0; 
        padding: 0; 
        box-sizing: border-box; 
        -webkit-tap-highlight-color: transparent;
    }    
    
    body { 
        font-family: 'Cairo', sans-serif;
        background: var(--bg); 
        color: var(--text-main);
        line-height: 1.6;
        min-height: 100vh;
        overflow-x: hidden;
        transition: background-color 0.4s ease, color 0.4s ease;
    }    

    /* Preloader */
    #preloader { 
        position: fixed; 
        inset: 0; 
        background: var(--bg); 
        display: flex; 
        flex-direction: column;
        align-items: center; 
        justify-content: center; 
        z-index: 9999;
        transition: opacity 0.5s, visibility 0.5s;
    }    
    .magic-spinner { 
        width: 50px; 
        height: 50px; 
        border: 3px solid var(--border); 
        border-top-color: var(--primary); 
        border-radius: 50%; 
        animation: spin 1s linear infinite;
        margin-bottom: 20px;
    }    
    @keyframes spin { 
        to { transform: rotate(360deg); } 
    }    

    /* Navbar */
    .navbar { 
        position: sticky; 
        top: 0; 
        z-index: 1000; 
        background: var(--card); 
        border-bottom: 1px solid var(--border); 
        padding: 0.8rem 1.5rem; 
        display: flex; 
        justify-content: space-between; 
        align-items: center;
        transition: all 0.3s ease;
        box-shadow: 0 2px 10px var(--shadow);
    }    
    
    .magic-title { 
        font-weight: 800; 
        font-size: 1.2rem; 
        background: linear-gradient(90deg, var(--primary), var(--secondary), var(--primary)); 
        background-size: 200% auto; 
        -webkit-background-clip: text; 
        -webkit-text-fill-color: transparent; 
        animation: shine 3s linear infinite;
        background-clip: text;
    }    
    @keyframes shine { 
        to { background-position: 200% center; } 
    }    

    .user-info {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .theme-toggle {
        background: var(--hover);
        border: 1px solid var(--border);
        border-radius: 50%;
        width: 40px;
        height: 40px;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: all 0.3s ease;
        color: var(--text-muted);
    }
    
    .theme-toggle:hover {
        background: var(--primary);
        color: white;
        transform: rotate(30deg) scale(1.05);
        box-shadow: 0 4px 12px rgba(79, 70, 229, 0.2);
    }
    
    .theme-toggle i {
        font-size: 1.2rem;
        transition: transform 0.3s ease;
    }

    .avatar-circle { 
        width: 42px; 
        height: 42px; 
        border-radius: 50%; 
        object-fit: cover; 
        border: 2px solid var(--primary);
        box-shadow: 0 4px 12px var(--shadow);
        transition: all 0.3s ease;
        cursor: pointer;
    }    
    
    .avatar-circle:hover {
        transform: scale(1.05);
        box-shadow: 0 6px 20px rgba(79, 70, 229, 0.3);
    }

    /* Main Container */
    .main-container { 
        max-width: 700px; 
        margin: 20px auto; 
        padding: 0 20px;
    }    

    /* Cards */
    .card { 
        background: var(--card); 
        border-radius: 20px; 
        padding: 24px; 
        box-shadow: 0 8px 30px var(--shadow); 
        margin-bottom: 20px; 
        position: relative;
        border: 1px solid var(--border);
        transition: all 0.3s ease;
        overflow: hidden;
    }    
    
    .card:hover {
        transform: translateY(-4px);
        box-shadow: 0 12px 40px var(--shadow);
    }
    
    .card::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        width: 100%;
        height: 4px;
        background: linear-gradient(90deg, var(--primary), var(--secondary));
        opacity: 0;
        transition: opacity 0.3s ease;
    }
    
    .card:hover::before {
        opacity: 1;
    }

    /* Post Form */
    #publish-box {
        animation: slideDown 0.6s ease;
    }
    
    @keyframes slideDown {
        from {
            opacity: 0;
            transform: translateY(-30px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    textarea { 
        width: 100%; 
        border: none; 
        outline: none; 
        resize: none; 
        font-size: 1rem; 
        background: transparent; 
        min-height: 60px; 
        color: var(--text-main);
        font-family: 'Cairo', sans-serif;
        line-height: 1.5;
        padding: 8px 0;
    }    
    
    textarea::placeholder {
        color: var(--text-muted);
        opacity: 0.7;
    }

    /* Image Grid */
    .post-media-grid { 
        display: grid; 
        gap: 6px; 
        border-radius: 16px; 
        overflow: hidden; 
        margin: 16px 0; 
        background: transparent;
    }    
    
    .grid-1 { grid-template-columns: 1fr; }
    .grid-2 { grid-template-columns: repeat(2, 1fr); }
    .grid-3 { 
        grid-template-columns: repeat(2, 1fr); 
        grid-template-rows: repeat(2, 200px);
    }    
    .grid-3 .media-item:first-child { 
        grid-row: span 2; 
    }    
    .grid-4 { 
        grid-template-columns: repeat(2, 1fr); 
        grid-template-rows: repeat(2, 180px);
    }    
    .grid-5plus { 
        grid-template-columns: repeat(6, 1fr); 
        grid-template-rows: 180px 140px; 
    }    
    .grid-5plus .media-item:nth-child(1), 
    .grid-5plus .media-item:nth-child(2) { 
        grid-column: span 3; 
    }    
    .grid-5plus .media-item:nth-child(n+3) { 
        grid-column: span 2; 
    }    
    
    .media-item {
        position: relative;
        overflow: hidden;
        border-radius: 12px;
        background: var(--hover);
    }
    
    .post-media-grid img { 
        width: 100%; 
        height: 100%; 
        object-fit: cover; 
        cursor: pointer; 
        transition: all 0.4s ease;
        display: block;
    }    
    
    .post-media-grid img:hover { 
        transform: scale(1.03); 
    }    

    /* Post Options Menu */
    .post-options-menu { 
        display: none; 
        position: absolute; 
        left: 15px; 
        top: 45px; 
        background: var(--card); 
        border-radius: 16px; 
        box-shadow: 0 10px 40px rgba(0,0,0,0.15); 
        z-index: 100; 
        min-width: 140px; 
        overflow: hidden; 
        border: 1px solid var(--border);
        animation: fadeInUp 0.2s ease;
    }    
    
    @keyframes fadeInUp {
        from {
            opacity: 0;
            transform: translateY(10px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }
    
    .post-options-menu a, 
    .post-options-menu div { 
        padding: 12px 16px; 
        font-size: 0.9rem; 
        cursor: pointer; 
        display: flex; 
        align-items: center; 
        gap: 10px; 
        text-decoration: none; 
        color: var(--text-main);
        border-bottom: 1px solid var(--border);
        transition: all 0.2s ease;
    }    
    
    .post-options-menu a:last-child,
    .post-options-menu div:last-child {
        border-bottom: none;
    }
    
    .post-options-menu a:hover, 
    .post-options-menu div:hover { 
        background: var(--hover); 
        color: var(--primary);
        padding-right: 20px;
    }    
    
    .post-options-menu i { 
        width: 18px; 
        text-align: center; 
        font-size: 0.95rem;
        color: var(--text-muted);
    }    
    
    .post-options-menu a:hover i,
    .post-options-menu div:hover i {
        color: var(--primary);
    }

    /* Comments */
    .comment-section { 
        max-height: 0; 
        overflow: hidden; 
        opacity: 0; 
        transition: all 0.4s ease;
    }    
    
    .comment-section.open { 
        max-height: 2000px; 
        opacity: 1; 
        padding-top: 20px;
        margin-top: 15px;
        border-top: 1px solid var(--border);
    }    
    
    .comment-item { 
        display: flex; 
        gap: 12px; 
        background: var(--hover); 
        padding: 14px; 
        border-radius: 18px; 
        margin-bottom: 10px;
        animation: slideInRight 0.3s ease;
        border: 1px solid transparent;
        transition: all 0.3s ease;
    }    
    
    @keyframes slideInRight {
        from {
            opacity: 0;
            transform: translateX(20px);
        }
        to {
            opacity: 1;
            transform: translateX(0);
        }
    }
    
    .comment-item:hover {
        border-color: var(--primary);
        transform: translateX(-5px);
    }
    
    .comment-actions { 
        display: flex; 
        gap: 12px; 
        font-size: 0.8rem; 
        margin-top: 8px; 
    }    
    
    .comment-actions span { 
        cursor: pointer; 
        color: var(--text-muted);
        padding: 4px 8px;
        border-radius: 8px;
        transition: all 0.2s ease;
    }    
    
    .comment-actions span:hover { 
        color: var(--primary); 
        background: rgba(79, 70, 229, 0.1);
    }    

    /* Action Buttons */
    .btn-action { 
        background: none; 
        border: none; 
        cursor: pointer; 
        color: var(--text-muted); 
        font-weight: 600; 
        display: flex; 
        align-items: center; 
        gap: 6px; 
        padding: 10px 16px; 
        border-radius: 20px; 
        position: relative; 
        overflow: hidden;
        transition: all 0.3s ease;
        font-family: 'Cairo', sans-serif;
    }    
    
    .btn-action:hover {
        background: var(--hover);
        color: var(--text-main);
        transform: translateY(-2px);
    }
    
    .btn-action.liked { 
        color: var(--secondary); 
        background: rgba(244, 63, 94, 0.1);
    }    
    
    .btn-action:active { 
        transform: scale(0.95); 
    }    

    /* Heart Animation */
    .heart-burst { 
        position: absolute; 
        top: 50%; 
        left: 50%; 
        transform: translate(-50%, -50%); 
        font-size: 0; 
        opacity: 0; 
        pointer-events: none;
        z-index: 1;
    }    
    
    .heart-burst.active { 
        animation: heartBurst 0.8s cubic-bezier(0.68, -0.55, 0.265, 1.55); 
    }    
    
    @keyframes heartBurst {    
        0% { 
            font-size: 0; 
            opacity: 0; 
            transform: translate(-50%, -50%) scale(0); 
        }    
        20% { 
            font-size: 28px; 
            opacity: 1; 
            transform: translate(-50%, -50%) scale(1.3); 
        }    
        40% { 
            font-size: 24px; 
            opacity: 1; 
            transform: translate(-50%, -50%) scale(1); 
        }    
        100% { 
            font-size: 0; 
            opacity: 0; 
            transform: translate(-50%, -50%) scale(0) translateY(-60px); 
        }    
    }    

    /* Floating Navigation */
    .floating-nav { 
        position: fixed; 
        bottom: 25px; 
        left: 50%; 
        transform: translateX(-50%); 
        width: 90%; 
        max-width: 400px; 
        height: 70px; 
        background: var(--card); 
        border-radius: 40px; 
        display: flex; 
        justify-content: space-around; 
        align-items: center; 
        z-index: 2000; 
        box-shadow: 0 10px 40px var(--shadow);
        border: 1px solid var(--border);
        padding: 0 20px;
    }    
    
    .nav-link { 
        color: var(--text-muted); 
        font-size: 1.3rem; 
        padding: 12px;
        border-radius: 50%;
        transition: all 0.3s ease;
        display: flex;
        align-items: center;
        justify-content: center;
        width: 45px;
        height: 45px;
    }    
    
    .nav-link:hover {
        color: var(--primary);
        background: var(--hover);
        transform: translateY(-3px);
    }
    
    .nav-link.active { 
        color: var(--primary); 
        background: var(--hover);
        box-shadow: 0 4px 12px rgba(79, 70, 229, 0.2);
    }    

    /* Lightbox */
    #lightbox { 
        display: none; 
        position: fixed; 
        z-index: 9999; 
        top: 0; 
        left: 0; 
        width: 100%; 
        height: 100%; 
        background: rgba(0,0,0,0.95); 
        justify-content: center; 
        align-items: center; 
        flex-direction: column;
        animation: fadeIn 0.3s ease;
    }    
    
    @keyframes fadeIn {
        from { opacity: 0; }
        to { opacity: 1; }
    }
    
    #lightbox-img-container { 
        position: relative; 
        width: 95%; 
        max-width: 900px; 
        height: 85%; 
        display: flex; 
        align-items: center; 
        justify-content: center;
    }    
    
    #lightbox-img { 
        max-width: 100%; 
        max-height: 100%; 
        object-fit: contain; 
        border-radius: 12px; 
        cursor: grab; 
        user-select: none;
        animation: zoomIn 0.3s ease;
    }    
    
    @keyframes zoomIn {
        from {
            transform: scale(0.8);
            opacity: 0;
        }
        to {
            transform: scale(1);
            opacity: 1;
        }
    }
    
    #lightbox-img:active { 
        cursor: grabbing; 
    }    
    
    .close-lb { 
        position: absolute; 
        top: 30px; 
        right: 30px; 
        color: white; 
        font-size: 36px; 
        cursor: pointer; 
        z-index: 10001;
        width: 50px;
        height: 50px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        transition: all 0.3s ease;
        background: rgba(255,255,255,0.1);
    }    
    
    .close-lb:hover {
        background: rgba(255,255,255,0.2);
        transform: rotate(90deg);
    }
    
    .lightbox-nav-btn { 
        position: absolute; 
        top: 50%; 
        transform: translateY(-50%); 
        background: rgba(255,255,255,0.15); 
        border: none; 
        color: white; 
        font-size: 28px; 
        cursor: pointer; 
        border-radius: 50%; 
        width: 56px; 
        height: 56px; 
        display: flex; 
        align-items: center; 
        justify-content: center; 
        transition: all 0.3s ease; 
        z-index: 10001;
    }    
    
    .lightbox-nav-btn:hover { 
        background: rgba(255,255,255,0.25); 
        transform: translateY(-50%) scale(1.1);
    }    
    
    #lightbox-prev { 
        left: 30px; 
    }    
    
    #lightbox-next { 
        right: 30px; 
    }    
    
    #lightbox-counter { 
        position: absolute; 
        bottom: 25px; 
        left: 50%; 
        transform: translateX(-50%); 
        color: white; 
        font-size: 1rem; 
        background: rgba(0,0,0,0.6); 
        padding: 8px 20px; 
        border-radius: 25px;
    }    

    /* Preview Images */
    .preview-img { 
        width: 70px; 
        height: 70px; 
        border-radius: 12px; 
        object-fit: cover; 
        border: 2px solid var(--border); 
        position: relative;
        transition: all 0.3s ease;
    }    
    
    .preview-img:hover {
        transform: scale(1.05);
        border-color: var(--primary);
    }
    
    .remove-img { 
        position: absolute; 
        top: -8px; 
        left: -8px; 
        background: var(--secondary); 
        color: white; 
        border-radius: 50%; 
        width: 24px; 
        height: 24px; 
        display: flex; 
        align-items: center; 
        justify-content: center; 
        font-size: 14px; 
        cursor: pointer; 
        border: 2px solid var(--card);
        font-weight: bold;
        transition: all 0.2s ease;
        z-index: 2;
    }    
    
    .remove-img:hover {
        background: var(--secondary-dark);
        transform: scale(1.1);
    }

    /* Notification System */
    .notification {
        position: fixed;
        z-index: 9999;
        padding: 16px 24px;
        background: var(--card);
        color: var(--text-main);
        border-radius: 16px;
        box-shadow: 0 10px 40px rgba(0,0,0,0.15);
        display: flex;
        align-items: center;
        gap: 12px;
        border: 1px solid var(--border);
        max-width: 350px;
        animation: slideInNotification 0.5s cubic-bezier(0.68, -0.55, 0.265, 1.55),
                   fadeOutNotification 0.5s cubic-bezier(0.68, -0.55, 0.265, 1.55) 2.5s forwards;
        overflow: hidden;
    }
    
    @keyframes slideInNotification {
        0% {
            opacity: 0;
            transform: translateX(100%) scale(0.8);
        }
        70% {
            transform: translateX(-10%) scale(1.05);
        }
        100% {
            opacity: 1;
            transform: translateX(0) scale(1);
        }
    }
    
    @keyframes fadeOutNotification {
        0% {
            opacity: 1;
            transform: translateX(0) scale(1);
        }
        30% {
            transform: translateX(-10%) scale(0.95);
        }
        100% {
            opacity: 0;
            transform: translateX(100%) scale(0.8);
        }
    }
    
    .notification.success {
        border-right: 4px solid var(--success);
    }
    
    .notification.error {
        border-right: 4px solid var(--secondary);
    }
    
    .notification.info {
        border-right: 4px solid var(--info);
    }
    
    .notification.warning {
        border-right: 4px solid var(--warning);
    }
    
    .notification-icon {
        font-size: 1.2rem;
        flex-shrink: 0;
    }
    
    .notification.success .notification-icon {
        color: var(--success);
    }
    
    .notification.error .notification-icon {
        color: var(--secondary);
    }
    
    .notification.info .notification-icon {
        color: var(--info);
    }
    
    .notification.warning .notification-icon {
        color: var(--warning);
    }
    
    .notification-content {
        flex: 1;
        font-size: 0.9rem;
        font-weight: 500;
    }

    /* Scroll to Top Button */
    .scroll-top-btn {
        position: fixed;
        bottom: 100px;
        right: 25px;
        width: 50px;
        height: 50px;
        background: var(--primary);
        color: white;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.2rem;
        cursor: pointer;
        z-index: 999;
        box-shadow: 0 6px 25px rgba(79, 70, 229, 0.4);
        border: none;
        transition: all 0.4s ease;
        opacity: 0;
        visibility: hidden;
        transform: translateY(20px);
    }
    
    .scroll-top-btn.visible {
        opacity: 1;
        visibility: visible;
        transform: translateY(0);
    }
    
    .scroll-top-btn:hover {
        background: var(--primary-dark);
        transform: translateY(-4px) scale(1.1);
        box-shadow: 0 10px 30px rgba(79, 70, 229, 0.6);
    }

    /* Magic Particles */
    .magic-particle {
        position: fixed;
        pointer-events: none;
        width: 8px;
        height: 8px;
        border-radius: 50%;
        z-index: 9999;
        animation: particleFly 0.8s ease forwards;
    }
    
    @keyframes particleFly {
        0% {
            transform: translate(0, 0) scale(1);
            opacity: 1;
        }
        100% {
            transform: translate(var(--tx), var(--ty)) scale(0);
            opacity: 0;
        }
    }

    /* Responsive Design */
    @media (max-width: 768px) {
        .navbar {
            padding: 0.7rem 1rem;
        }
        
        .magic-title {
            font-size: 1rem;
        }
        
        .main-container {
            padding: 0 15px;
            margin: 15px auto;
        }
        
        .card {
            padding: 18px;
            border-radius: 18px;
        }
        
        .floating-nav {
            bottom: 20px;
            height: 65px;
            max-width: 350px;
            border-radius: 35px;
        }
        
        .nav-link {
            width: 40px;
            height: 40px;
            font-size: 1.2rem;
        }
        
        .post-media-grid {
            gap: 4px;
        }
        
        .grid-3,
        .grid-4 {
            grid-template-rows: 150px 150px;
        }
        
        .grid-5plus {
            grid-template-rows: 140px 100px;
        }
        
        .lightbox-nav-btn {
            width: 48px;
            height: 48px;
            font-size: 24px;
        }
        
        .close-lb {
            top: 20px;
            right: 20px;
            width: 44px;
            height: 44px;
            font-size: 32px;
        }
        
        .scroll-top-btn {
            bottom: 90px;
            right: 20px;
            width: 46px;
            height: 46px;
        }
    }

    @media (max-width: 480px) {
        .navbar {
            padding: 0.6rem 0.8rem;
        }
        
        .magic-title {
            font-size: 0.9rem;
        }
        
        .user-info span {
            display: none;
        }
        
        .theme-toggle {
            width: 36px;
            height: 36px;
        }
        
        .avatar-circle {
            width: 36px;
            height: 36px;
        }
        
        .card {
            padding: 16px;
            margin-bottom: 15px;
        }
        
        .btn-action {
            padding: 8px 12px;
            font-size: 0.9rem;
        }
        
        .floating-nav {
            bottom: 15px;
            height: 60px;
            max-width: 320px;
            border-radius: 30px;
            padding: 0 15px;
        }
        
        .nav-link {
            width: 36px;
            height: 36px;
            font-size: 1.1rem;
            padding: 10px;
        }
        
        .notification {
            max-width: 280px;
            padding: 14px 18px;
            font-size: 0.85rem;
        }
        
        .grid-3,
        .grid-4 {
            grid-template-rows: 120px 120px;
        }
        
        .grid-5plus {
            grid-template-rows: 120px 80px;
        }
    }

    /* Custom Scrollbar */
    ::-webkit-scrollbar {
        width: 8px;
        height: 8px;
    }
    
    ::-webkit-scrollbar-track {
        background: var(--bg);
        border-radius: 4px;
    }
    
    ::-webkit-scrollbar-thumb {
        background: var(--primary);
        border-radius: 4px;
        transition: background 0.3s ease;
    }
    
    ::-webkit-scrollbar-thumb:hover {
        background: var(--primary-dark);
    }

    /* Selection Color */
    ::selection {
        background: rgba(79, 70, 229, 0.3);
        color: var(--text-main);
    }
    
    ::-moz-selection {
        background: rgba(79, 70, 229, 0.3);
        color: var(--text-main);
    }

    /* Focus States */
    :focus-visible {
        outline: 2px solid var(--primary);
        outline-offset: 2px;
        border-radius: 4px;
    }
    </style>    
</head>    
<body>    
    <!-- Preloader -->
    <div id="preloader">
        <div class="magic-spinner"></div>
        <div style="color: var(--text-muted); font-size: 0.9rem; margin-top: 10px;">جاري التحميل...</div>
    </div>    
    
    <!-- Navbar -->
    <nav class="navbar">    
        <div class="magic-title">ثانوية أول نوفمبر 1954</div>    
        <div class="user-info">
            <div class="theme-toggle" onclick="toggleDarkMode()" title="تبديل الوضع الليلي">    
                <i class="fa-solid fa-moon"></i>    
            </div>    
            <div onclick="location.href='profile.php'" style="display:flex; align-items:center; gap:8px; cursor:pointer;">    
                <span style="font-weight:700; font-size:0.9rem;"><?php echo htmlspecialchars($user['name']); ?></span>    
                <img src="<?php echo $current_user_avatar_path; ?>" class="avatar-circle" 
                     onerror="this.onerror=null; this.src='default.png';" 
                     alt="<?php echo htmlspecialchars($user['name']); ?>">    
            </div>    
        </div>    
    </nav>    
    
    <!-- Main Content -->
    <div class="main-container">    
        <!-- Publish Box -->
        <div class="card" id="publish-box">    
            <form id="pForm" enctype="multipart/form-data">    
                <input type="hidden" name="csrf" value="<?php echo $csrf_token; ?>">
                <div style="display:flex; gap:15px;">    
                    <img src="<?php echo $current_user_avatar_path; ?>" class="avatar-circle" style="width:48px; height:48px;" 
                         onerror="this.onerror=null; this.src='default.png';" 
                         alt="صورة الملف الشخصي">    
                    <div style="flex:1;">    
                        <textarea id="main-textarea" name="content" placeholder="بماذا تفكر اليوم يا بطل؟" required maxlength="1000"></textarea>    
                        <div id="preview-container" style="display:flex; gap:10px; margin-top:12px; flex-wrap:wrap;"></div>    
                        <div id="char-counter" style="text-align:left; font-size:0.8rem; color:var(--text-muted); margin-top:5px; display:none;">
                            <span id="char-count">0</span>/1000
                        </div>
                    </div>    
                </div>    
                <div style="display:flex; justify-content: space-between; align-items:center; margin-top:18px;">    
                    <div style="display:flex; gap:15px; align-items:center;">
                        <label for="img-upload" style="cursor:pointer; color:var(--text-muted); transition:color 0.3s;" 
                               onmouseover="this.style.color='var(--primary)'" 
                               onmouseout="this.style.color='var(--text-muted)'">
                            <i class="fa-solid fa-image" style="font-size:1.3rem;"></i>
                        </label>    
                        <input type="file" id="img-upload" name="images[]" multiple accept="image/*" style="display:none;" onchange="previewImages(this)">
                        <div id="selected-count" style="font-size:0.8rem; color:var(--text-muted); display:none;"></div>
                    </div>    
                    <button type="submit" id="submit-btn" style="background:var(--primary); color:white; border:none; padding:10px 28px; border-radius:25px; font-weight:700; cursor:pointer; position:relative; overflow:hidden; transition:all 0.3s ease;" 
                            onmouseover="this.style.background='var(--primary-dark)'" 
                            onmouseout="this.style.background='var(--primary)'">    
                        <span id="submit-text">نشر</span>    
                        <div id="submit-loader" style="position:absolute; inset:0; background:var(--primary); display:none; align-items:center; justify-content:center;">    
                            <div class="magic-spinner" style="width:22px; height:22px; border-width:2px;"></div>    
                        </div>    
                    </button>    
                </div>    
            </form>    
        </div>    
            <!-- Feed -->
    <div id="feed">    
        <?php while($post = $posts_result->fetch_assoc()): ?>    
        <?php
        $post_id = $post['id'];
        $post_content = htmlspecialchars($post['content']);
        $post_content_js = str_replace(["\r", "\n"], ' ', addslashes($post['content']));
        ?>
        <div class="card post-card" id="post-<?php echo $post_id; ?>">    
            <div style="display:flex; justify-content: space-between; align-items: flex-start; margin-bottom:15px;">    
                <div style="display:flex; align-items:center; gap:12px;">    
                    <?php 
                    $p_img = (!empty($post['avatar']) && file_exists('uploads/avatars/'.$post['avatar'])) ? 
                            'uploads/avatars/'.$post['avatar'] : 'default.png'; 
                    ?>    
                    <img src="<?php echo $p_img; ?>" class="avatar-circle" style="width:40px; height:40px;" 
                         onerror="this.onerror=null; this.src='default.png';" 
                         alt="<?php echo htmlspecialchars($post['name']); ?>">    
                    <div>    
                        <div style="font-weight:700; font-size:0.95rem; color:var(--text-main);"><?php echo htmlspecialchars($post['name']); ?></div>    
                        <div style="font-size:0.75rem; color:var(--text-muted); display:flex; align-items:center; gap:6px;">
                            <i class="fa-regular fa-clock"></i>
                            <?php echo date("H:i", strtotime($post['created_at'] . " +1 hour")); ?>
                        </div>    
                    </div>    
                </div>    
                <?php if($post['user_id'] == $user_id || $user_id == 1): ?>    
                <div style="position: relative;">    
                    <i class="fa-solid fa-ellipsis-h" style="cursor:pointer; color:var(--text-muted); padding:8px; border-radius:50%; transition:all 0.3s;" 
                       onmouseover="this.style.background='var(--hover)'; this.style.color='var(--primary)'" 
                       onmouseout="this.style.background='transparent'; this.style.color='var(--text-muted)'"
                       onclick="togglePostMenu(<?php echo $post_id; ?>)"></i>    
                    <div class="post-options-menu" id="menu-<?php echo $post_id; ?>">    
                        <div onclick="editPost(<?php echo $post_id; ?>, '<?php echo $post_content_js; ?>')">    
                            <i class="fa-solid fa-pen"></i> تعديل    
                        </div>    
                        <a href="post.php?delete_post_id=<?php echo $post_id; ?>&csrf=<?php echo $csrf_token; ?>" onclick="return confirmDelete(<?php echo $post_id; ?>)">    
                            <i class="fa-solid fa-trash"></i> حذف    
                        </a>    
                    </div>    
                </div>    
                <?php endif; ?>    
            </div>    

            <div style="font-size:0.95rem; line-height:1.7; margin-bottom:18px; color:var(--text-main);" id="post-content-<?php echo $post_id; ?>">
                <?php echo nl2br($post_content); ?>
            </div>    

            <?php     
            $pid = $post_id;    
            $img_res = $conn->query("SELECT image_path FROM post_images WHERE post_id = $pid");    
            $imgs = []; 
            while($im = $img_res->fetch_assoc()) $imgs[] = $im['image_path'];    
            $count = count($imgs);    
            if($count > 0):     
                $grid_class = ($count == 1) ? 'grid-1' : 
                             (($count == 2) ? 'grid-2' : 
                             (($count == 3) ? 'grid-3' : 
                             (($count == 4) ? 'grid-4' : 'grid-5plus')));    
            ?>    
            <div class="post-media-grid <?php echo $grid_class; ?>" id="gallery-<?php echo $post_id; ?>">    
                <?php foreach($imgs as $idx => $path): if($idx > 4) break; ?>    
                    <div class="media-item" style="position:relative; height:100%;">    
                        <img src="<?php echo $path; ?>" 
                             onclick="openLightbox('<?php echo $post_id; ?>', <?php echo $idx; ?>)" 
                             data-post-id="<?php echo $post_id; ?>" 
                             data-index="<?php echo $idx; ?>" 
                             onerror="this.onerror=null; this.src='default.png';"
                             alt="صورة المنشور">    
                        <?php if($idx == 4 && $count > 5): ?>    
                            <div style="position:absolute; inset:0; background:rgba(0,0,0,0.6); color:white; display:flex; align-items:center; justify-content:center; font-size:24px; cursor:pointer; font-weight:700;" 
                                 onclick="openLightbox('<?php echo $post_id; ?>', <?php echo $idx; ?>)">
                                +<?php echo ($count - 5); ?>
                            </div>    
                        <?php endif; ?>    
                    </div>    
                <?php endforeach; ?>    
            </div>    
            <?php endif; ?>    

            <div style="display:flex; justify-content:space-between; border-top:1px solid var(--border); padding-top:15px; margin-top:15px;">    
                <button class="btn-action <?php echo ($post['user_liked'] > 0) ? 'liked' : ''; ?>" onclick="handleLike(<?php echo $post_id; ?>, this)">    
                    <i class="<?php echo ($post['user_liked'] > 0) ? 'fa-solid' : 'fa-regular'; ?> fa-heart"></i>     
                    <span id="l-count-<?php echo $post_id; ?>"><?php echo $post['like_count']; ?></span>    
                    <div class="heart-burst"><i class="fa-solid fa-heart"></i></div>    
                </button>    
                <button class="btn-action" onclick="toggleComments(<?php echo $post_id; ?>)">    
                    <i class="fa-regular fa-comment"></i> 
                    <span id="c-count-<?php echo $post_id; ?>"><?php echo $post['comment_count']; ?></span>
                </button>    
                <button class="btn-action" onclick="sharePost(<?php echo $post_id; ?>)">
                    <i class="fa-solid fa-share-nodes"></i>
                </button>    
            </div>    

            <div class="comment-section" id="sec-<?php echo $post_id; ?>">    
                <div style="display:flex; gap:10px; margin-bottom:15px;">    
                    <input type="text" placeholder="اكتب رداً..." id="in-<?php echo $post_id; ?>" 
                           style="flex:1; border:1px solid var(--border); background:var(--card); color:var(--text-main); border-radius:25px; padding:12px 18px; outline:none; font-size:0.9rem;" 
                           onkeypress="if(event.key === 'Enter') submitComment(<?php echo $post_id; ?>)">    
                    <button onclick="submitComment(<?php echo $post_id; ?>)" 
                            style="background:var(--primary); color:white; border:none; width:44px; height:44px; border-radius:50%; cursor:pointer; transition:all 0.3s ease;"
                            onmouseover="this.style.background='var(--primary-dark)'" 
                            onmouseout="this.style.background='var(--primary)'">
                        <i class="fa-solid fa-paper-plane"></i>
                    </button>    
                </div>    
                <div id="list-<?php echo $post_id; ?>"></div>    
            </div>    
        </div>    
        <?php endwhile; ?>    
    </div>    
</div>    

<!-- Lightbox -->    
<div id="lightbox" onclick="if(event.target === this) closeLightbox()">    
    <span class="close-lb" onclick="closeLightbox()">&times;</span>    
    <button class="lightbox-nav-btn" id="lightbox-prev" onclick="changeLightboxImage(-1)">&#10094;</button>    
    <div id="lightbox-img-container">    
        <img id="lightbox-img" draggable="false">    
    </div>    
    <button class="lightbox-nav-btn" id="lightbox-next" onclick="changeLightboxImage(1)">&#10095;</button>    
    <div id="lightbox-counter"></div>    
</div>    

<!-- Scroll to Top Button -->
<button class="scroll-top-btn" onclick="scrollToTop()" aria-label="العودة للأعلى">
    <i class="fa-solid fa-arrow-up"></i>
</button>

<!-- Floating Navigation -->    
<div class="floating-nav">    
    <a href="home.php" class="nav-link active" title="الرئيسية"><i class="fa-solid fa-house"></i></a>    
    <a href="#" class="nav-link" title="المراسلة" onclick="showNotification('قريباً: نظام المراسلة', 'info')"><i class="fa-solid fa-paper-plane"></i></a>    
    <a href="profile.php" class="nav-link" title="الملف الشخصي"><i class="fa-solid fa-user-circle"></i></a>    
    <a href="settings.php" class="nav-link" title="الإعدادات"><i class="fa-solid fa-gear"></i></a>    
</div>    

<script>    
// CSRF token من PHP
const csrfToken = "<?php echo $csrf_token; ?>";

let selectedImages = [];    
let currentLightboxImages = [];    
let currentLightboxIndex = 0;    
let currentPostId = 0;    
let isDarkMode = false;    
let touchStartX = 0;    
let notificationQueue = [];
let isProcessingNotification = false;

// التهيئة عند التحميل
window.onload = () => {    
    // إخفاء شاشة التحميل
    document.getElementById('preloader').style.opacity = '0';
    document.getElementById('preloader').style.visibility = 'hidden';
    
    // تهيئة وضع الظلام
    initDarkMode();
    
    // تهيئة عداد الأحرف
    initCharCounter();
    
    // تهيئة زر التمرير للأعلى
    initScrollButton();
    
    // التحقق من الإشعارات
    checkNotifications();
};    

// تهيئة وضع الظلام
function initDarkMode() {
    const savedDarkMode = localStorage.getItem('darkMode') === 'true';
    if (savedDarkMode) {
        isDarkMode = true;
        document.body.classList.add('dark-mode');
        document.querySelector('.theme-toggle i').className = 'fa-solid fa-sun';
    }
}

// تهيئة عداد الأحرف
function initCharCounter() {
    const textarea = document.getElementById('main-textarea');
    const charCounter = document.getElementById('char-counter');
    const charCount = document.getElementById('char-count');
    
    if (!textarea || !charCounter || !charCount) return;
    
    textarea.addEventListener('input', () => {
        const length = textarea.value.length;
        charCount.textContent = length;
        
        if (length > 0) {
            charCounter.style.display = 'block';
            if (length > 900) {
                charCount.style.color = 'var(--secondary)';
            } else {
                charCount.style.color = 'var(--text-muted)';
            }
        } else {
            charCounter.style.display = 'none';
        }
    });
}

// تهيئة زر التمرير للأعلى
function initScrollButton() {
    const scrollBtn = document.querySelector('.scroll-top-btn');
    if (!scrollBtn) return;
    
    window.addEventListener('scroll', () => {
        if (window.scrollY > 300) {
            scrollBtn.classList.add('visible');
        } else {
            scrollBtn.classList.remove('visible');
        }
    });
}

// معاينة الصور
function previewImages(input) {    
    const container = document.getElementById('preview-container');    
    const countElement = document.getElementById('selected-count');
    if (!container || !countElement) return;
    
    container.innerHTML = '';    
    selectedImages = [];    
    
    const files = Array.from(input.files).slice(0, 10);
    
    if (files.length > 0) {
        countElement.textContent = `${files.length} صورة مختارة`;
        countElement.style.display = 'block';
    } else {
        countElement.style.display = 'none';
    }
    
    files.forEach((file, index) => {    
        if (!file.type.match('image.*')) {
            showNotification('الملف يجب أن يكون صورة', 'error');
            return;
        }
        
        if (file.size > 5 * 1024 * 1024) {
            showNotification('حجم الصورة كبير جداً (الحد الأقصى 5MB)', 'error');
            return;
        }
        
        const reader = new FileReader();    
        reader.onload = (e) => {    
            selectedImages.push({
                data: e.target.result,
                file: file
            });    
            container.innerHTML += `    
                <div style="position:relative;">    
                    <img src="${e.target.result}" class="preview-img">    
                    <div class="remove-img" onclick="removeImage(${index})" title="إزالة الصورة">&times;</div>    
                </div>`;    
        };    
        reader.readAsDataURL(file);    
    });    
}    

function removeImage(index) {    
    selectedImages.splice(index, 1);    
    const container = document.getElementById('preview-container');    
    const countElement = document.getElementById('selected-count');
    if (!container || !countElement) return;
    
    container.innerHTML = '';    
    selectedImages.forEach((img, i) => {    
        container.innerHTML += `    
            <div style="position:relative;">    
                <img src="${img.data}" class="preview-img">    
                <div class="remove-img" onclick="removeImage(${i})">&times;</div>    
            </div>`;    
    });    
    
    if (selectedImages.length > 0) {
        countElement.textContent = `${selectedImages.length} صورة مختارة`;
        countElement.style.display = 'block';
    } else {
        countElement.style.display = 'none';
    }
}    

// إرسال النموذج
document.getElementById('pForm').onsubmit = async function(e) {    
    e.preventDefault();    
    const content = document.getElementById('main-textarea').value.trim();    
    if (!content && selectedImages.length === 0) {    
        showNotification('يرجى كتابة محتوى أو إضافة صورة', 'warning');    
        return false;    
    }    
    
    const upId = document.getElementById('update_post_id_input') ? document.getElementById('update_post_id_input').value : null;    
    const formData = new FormData();    
    formData.append('content', content);    
    formData.append('csrf', csrfToken);
    
    if(upId) {
        formData.append('update_post_id', upId);    
    }
    
    const imgInput = document.getElementById('img-upload');    
    for(let i = 0; i < imgInput.files.length; i++) {    
        formData.append('images[]', imgInput.files[i]);    
    }    
    
    const submitBtn = document.getElementById('submit-btn');    
    const submitText = document.getElementById('submit-text');    
    const submitLoader = document.getElementById('submit-loader');    
    submitText.style.opacity = '0.5';    
    submitLoader.style.display = 'flex';    
    submitBtn.disabled = true;
    
    try {    
        const response = await fetch('post.php', { 
            method: 'POST', 
            body: formData
        });    
        
        if (response.ok) {
            showNotification('تم نشر المنشور بنجاح!', 'success');
            setTimeout(() => {
                location.reload();
            }, 1500);
        } else {
            showNotification('حدث خطأ أثناء النشر', 'error');
        }
    } catch (error) {    
        console.error('Error:', error);
        showNotification('حدث خطأ في الاتصال بالخادم', 'error');    
    } finally {    
        submitText.style.opacity = '1';    
        submitLoader.style.display = 'none';    
        submitBtn.disabled = false;
    }    
    
    return false;
};    

// Lightbox functions
function openLightbox(postId, index) {    
    const post = document.getElementById(`post-${postId}`);    
    if (!post) return;
    
    const images = post.querySelectorAll('.post-media-grid img');    
    currentLightboxImages = Array.from(images).map(img => img.src);    
    currentLightboxIndex = parseInt(index);    
    currentPostId = postId;    
    
    if (currentLightboxImages.length === 0) return;
    
    document.getElementById('lightbox-img').src = currentLightboxImages[currentLightboxIndex];    
    document.getElementById('lightbox').style.display = 'flex';    
    updateLightboxCounter();    
    document.body.style.overflow = 'hidden';
    
    const lightboxImg = document.getElementById('lightbox-img');    
    lightboxImg.addEventListener('touchstart', handleTouchStart, false);    
    lightboxImg.addEventListener('touchend', handleTouchEnd, false);    
}    

function handleTouchStart(event) {    
    touchStartX = event.changedTouches[0].screenX;    
}    

function handleTouchEnd(event) {    
    const touchEndX = event.changedTouches[0].screenX;    
    const swipeThreshold = 50;    
    const diff = touchStartX - touchEndX;    
    
    if (Math.abs(diff) > swipeThreshold) {    
        if (diff > 0) {    
            changeLightboxImage(1);    
        } else {    
            changeLightboxImage(-1);    
        }    
    }    
}    

function changeLightboxImage(direction) {    
    currentLightboxIndex += direction;    
    if (currentLightboxIndex < 0) {    
        currentLightboxIndex = currentLightboxImages.length - 1;    
    } else if (currentLightboxIndex >= currentLightboxImages.length) {    
        currentLightboxIndex = 0;    
    }    
    
    const img = document.getElementById('lightbox-img');
    img.style.opacity = '0.3';
    
    setTimeout(() => {    
        img.src = currentLightboxImages[currentLightboxIndex];    
        updateLightboxCounter();    
        img.style.opacity = '1';
        img.style.transition = 'opacity 0.3s';
    }, 150);    
}    

function updateLightboxCounter() {    
    const counter = document.getElementById('lightbox-counter');
    if (counter) {
        counter.textContent = `${currentLightboxIndex + 1} / ${currentLightboxImages.length}`;    
    }
}    

function closeLightbox() {    
    document.getElementById('lightbox').style.display = 'none';    
    currentLightboxImages = [];    
    currentLightboxIndex = 0;    
    document.body.style.overflow = 'auto';
}    

// Post menu functions
function togglePostMenu(id) {    
    const menu = document.getElementById(`menu-${id}`);    
    if (!menu) return;
    
    const allMenus = document.querySelectorAll('.post-options-menu');    
    
    allMenus.forEach(m => {    
        if(m.id !== `menu-${id}`) m.style.display = 'none';    
    });    
    
    menu.style.display = menu.style.display === 'block' ? 'none' : 'block';    
}    

function confirmDelete(postId) {
    return confirm('هل أنت متأكد من حذف هذا المنشور؟\nهذا الإجراء لا يمكن التراجع عنه.');
}

function editPost(id, content) {    
    document.getElementById('main-textarea').value = content;    
    document.getElementById('main-textarea').focus();    
    
    let upInput = document.getElementById('update_post_id_input');    
    if(!upInput) {    
        upInput = document.createElement('input');    
        upInput.type = 'hidden';    
        upInput.id = 'update_post_id_input';    
        upInput.name = 'update_post_id';
        document.getElementById('pForm').appendChild(upInput);    
    }    
    upInput.value = id;    
    
    const submitText = document.getElementById('submit-text');
    if (submitText) {
        submitText.textContent = 'تحديث';
    }
    
    window.scrollTo({top: 0, behavior: 'smooth'});    
    showNotification('يمكنك الآن تعديل المنشور', 'info');    
}    
        // Like functionality
    function handleLike(postId, btn) {    
        if (!btn) return;
        
        const heartBurst = btn.querySelector('.heart-burst');    
        const action = btn.classList.contains('liked') ? 'remove' : 'add';    
        
        // Animation
        if (heartBurst) {
            heartBurst.classList.add('active');    
            setTimeout(() => heartBurst.classList.remove('active'), 800);    
        }
        
        // Button feedback
        btn.style.transform = 'scale(0.9)';
        setTimeout(() => {
            btn.style.transform = 'scale(1)';
        }, 150);
        
        // Send request
        const formData = new FormData();
        formData.append('post_id', postId);
        formData.append('action', action);
        formData.append('csrf', csrfToken);
        
        fetch('like_action.php', {    
            method: 'POST',    
            body: formData
        })    
        .then(r => r.text())
        .then(data => {
            if(data === 'success') {    
                btn.classList.toggle('liked');    
                const icon = btn.querySelector('i');
                if (icon) {
                    icon.className = (action === 'add') ? 'fa-solid fa-heart' : 'fa-regular fa-heart';    
                }
                
                const countElement = document.getElementById(`l-count-${postId}`);
                if (countElement) {
                    const currentCount = parseInt(countElement.textContent) || 0;
                    countElement.textContent = action === 'add' ? currentCount + 1 : Math.max(0, currentCount - 1);
                }
                
                if(action === 'add') {    
                    createMagicParticles(btn);    
                    showNotification('تم الإعجاب بالمنشور', 'success');
                } else {
                    showNotification('تم إلغاء الإعجاب', 'info');
                }
            } else {
                showNotification('حدث خطأ في الإعجاب', 'error');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            showNotification('حدث خطأ في الاتصال', 'error');
        });    
    }    

    function createMagicParticles(element) {    
        if (!element) return;
        
        const rect = element.getBoundingClientRect();    
        const colors = ['#ff6b6b', '#4ecdc4', '#45b7d1', '#96ceb4', '#feca57', '#ff9ff3'];    
        
        for(let i = 0; i < 15; i++) {    
            const particle = document.createElement('div');    
            particle.className = 'magic-particle';
            
            const angle = (Math.PI * 2 * i) / 15;    
            const distance = 60 + Math.random() * 60;    
            const tx = Math.cos(angle) * distance;    
            const ty = Math.sin(angle) * distance;    
            
            particle.style.cssText = `
                left: ${rect.left + rect.width/2}px;
                top: ${rect.top + rect.height/2}px;
                background: ${colors[Math.floor(Math.random() * colors.length)]};
                --tx: ${tx}px;
                --ty: ${ty}px;
            `;
            
            document.body.appendChild(particle);    
            
            setTimeout(() => {
                if (particle.parentNode) {
                    particle.parentNode.removeChild(particle);
                }
            }, 800);
        }    
    }    

    // Comments functionality
    function toggleComments(id) {    
        const sec = document.getElementById(`sec-${id}`);    
        if (!sec) return;
        
        const wasOpen = sec.classList.contains('open');
        
        // Close all other comment sections
        document.querySelectorAll('.comment-section.open').forEach(section => {
            if (section.id !== `sec-${id}`) {
                section.classList.remove('open');
            }
        });
        
        sec.classList.toggle('open');    
        if(sec.classList.contains('open') && !wasOpen) {    
            loadComments(id);    
        }    
    }    

    function loadComments(id) {    
        const formData = new FormData();
        formData.append('get_comments', id);
        formData.append('csrf', csrfToken);
        
        fetch('comment_action.php', {    
            method: 'POST',    
            body: formData
        })    
        .then(r => r.json())    
        .then(data => {    
            const list = document.getElementById(`list-${id}`);    
            if (!list) return;
            
            list.innerHTML = '';    
            
            if (data.comments && data.comments.length > 0) {
                data.comments.forEach(c => {    
                    const isOwner = c.user_id == <?php echo $user_id; ?>;    
                    const safeContent = escapeHtml(c.content);
                    const safeName = escapeHtml(c.name);
                    
                    list.innerHTML += `    
                    <div class="comment-item">    
                        <img src="uploads/avatars/${c.avatar || 'default.png'}" 
                             class="avatar-circle" 
                             style="width:36px; height:36px;"
                             onerror="this.src='default.png'"
                             alt="${safeName}">    
                        <div style="flex:1;">    
                            <strong style="font-size:0.85rem; color:var(--text-main);">${safeName}</strong>    
                            <div style="font-size:0.9rem; color:var(--text-main); margin-top:4px;">${safeContent}</div>    
                            ${isOwner ? `    
                            <div class="comment-actions">    
                                <span onclick="editComm(${c.id}, '${safeContent.replace(/'/g, "\\'")}', ${id})">
                                    <i class="fa-solid fa-pen" style="font-size:0.7rem; margin-left:4px;"></i> تعديل
                                </span>    
                                <span onclick="deleteComm(${c.id}, ${id})" style="color:var(--secondary);">
                                    <i class="fa-solid fa-trash" style="font-size:0.7rem; margin-left:4px;"></i> حذف
                                </span>    
                            </div>` : ''}    
                        </div>    
                    </div>`;    
                });
            } else {
                list.innerHTML = `
                    <div style="text-align:center; padding:20px; color:var(--text-muted);">
                        <i class="fa-regular fa-comment" style="font-size:2rem; margin-bottom:10px; display:block;"></i>
                        لا توجد تعليقات بعد
                    </div>
                `;
            }
        })
        .catch(error => {
            console.error('Error loading comments:', error);
            showNotification('حدث خطأ في تحميل التعليقات', 'error');
        });    
    }    

    function escapeHtml(text) {
        if (!text) return '';
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    function submitComment(id) {    
        const input = document.getElementById(`in-${id}`);    
        if (!input) return;
        
        const content = input.value.trim();
        
        if(!content) {
            showNotification('يرجى كتابة تعليق', 'warning');
            input.focus();
            return;
        }
        
        if (content.length > 500) {
            showNotification('التعليق طويل جداً (الحد الأقصى 500 حرف)', 'warning');
            return;
        }
        
        const submitBtn = input.nextElementSibling;
        const originalHTML = submitBtn.innerHTML;
        submitBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i>';
        submitBtn.disabled = true;
        
        const formData = new FormData();
        formData.append('post_id', id);
        formData.append('content', content);
        formData.append('csrf', csrfToken);
        
        fetch('comment_action.php', {    
            method: 'POST',    
            body: formData
        })    
        .then(response => response.text())
        .then(data => {
            if (data === 'success') {
                input.value = '';    
                loadComments(id);
                showNotification('تم إضافة التعليق بنجاح', 'success');
                
                // Update comment count
                const countElement = document.getElementById(`c-count-${id}`);
                if (countElement) {
                    const currentCount = parseInt(countElement.textContent) || 0;
                    countElement.textContent = currentCount + 1;
                }
            } else {
                showNotification('حدث خطأ في إضافة التعليق', 'error');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            showNotification('حدث خطأ في الاتصال', 'error');
        })
        .finally(() => {
            submitBtn.innerHTML = originalHTML;
            submitBtn.disabled = false;
        });
    }    

    function deleteComm(cId, pId) {    
        if(!confirm('هل أنت متأكد من حذف هذا التعليق؟')) return;
        
        const formData = new FormData();
        formData.append('delete_comment_id', cId);
        formData.append('csrf', csrfToken);
        
        fetch('comment_action.php', {    
            method: 'POST',    
            body: formData
        })    
        .then(response => response.text())
        .then(data => {
            if (data === 'success') {
                loadComments(pId);    
                showNotification('تم حذف التعليق', 'success');
                
                // Update comment count
                const countElement = document.getElementById(`c-count-${pId}`);
                if (countElement) {
                    const currentCount = parseInt(countElement.textContent) || 1;
                    countElement.textContent = Math.max(0, currentCount - 1);
                }
            } else {
                showNotification('حدث خطأ في الحذف', 'error');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            showNotification('حدث خطأ في الاتصال', 'error');
        });    
    }    

    function editComm(cId, old, pId) {    
        const n = prompt("عدل تعليقك:", old);    
        if(n && n !== old) {
            if (n.length > 500) {
                showNotification('التعليق طويل جداً (الحد الأقصى 500 حرف)', 'warning');
                return;
            }
            
            const formData = new FormData();
            formData.append('edit_comment_id', cId);
            formData.append('content', n);
            formData.append('csrf', csrfToken);
            
            fetch('comment_action.php', {    
                method: 'POST',    
                body: formData
            })    
            .then(response => response.text())
            .then(data => {
                if (data === 'success') {
                    loadComments(pId);    
                    showNotification('تم تعديل التعليق', 'success');    
                } else {
                    showNotification('حدث خطأ في التعديل', 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showNotification('حدث خطأ في الاتصال', 'error');
            });    
        }    
    }    

    // Share functionality
    function sharePost(postId) {    
        const postContent = document.getElementById(`post-content-${postId}`);    
        if (!postContent) return;
        
        const shareText = postContent.innerText.substring(0, 100) + '...';    
        const shareUrl = window.location.href;
        
        if (navigator.share) {    
            navigator.share({    
                title: 'الرواق الرقمي',    
                text: shareText,    
                url: shareUrl    
            })
            .then(() => showNotification('تمت المشاركة بنجاح', 'success'))
            .catch(error => {
                if (error.name !== 'AbortError') {
                    copyToClipboard(shareUrl);
                }
            });    
        } else {    
            copyToClipboard(shareUrl);    
        }    
    }    

    function copyToClipboard(text) {
        navigator.clipboard.writeText(text)
            .then(() => showNotification('تم نسخ الرابط للمشاركة', 'success'))
            .catch(err => {
                console.error('Failed to copy:', err);
                showNotification('فشل في نسخ الرابط', 'error');
            });
    }

    // Notification system
    function showNotification(message, type = 'info') {
        const notification = {
            id: Date.now(),
            message: message,
            type: type
        };
        
        notificationQueue.push(notification);
        processNotificationQueue();
    }

    function processNotificationQueue() {
        if (isProcessingNotification || notificationQueue.length === 0) return;
        
        isProcessingNotification = true;
        const notification = notificationQueue.shift();
        
        // Remove existing notifications
        document.querySelectorAll('.notification').forEach(n => n.remove());
        
        // Create notification element
        const notificationEl = document.createElement('div');
        notificationEl.className = `notification ${notification.type}`;
        notificationEl.id = `notification-${notification.id}`;
        
        // Set icon based on type
        let icon = 'fa-info-circle';
        switch(notification.type) {
            case 'success': icon = 'fa-check-circle'; break;
            case 'error': icon = 'fa-exclamation-circle'; break;
            case 'warning': icon = 'fa-exclamation-triangle'; break;
            case 'info': icon = 'fa-info-circle'; break;
        }
        
        notificationEl.innerHTML = `
            <div class="notification-icon">
                <i class="fa-solid ${icon}"></i>
            </div>
            <div class="notification-content">
                ${escapeHtml(notification.message)}
            </div>
        `;
        
        // Random position
        const positions = ['top-right', 'top-left', 'bottom-right', 'bottom-left'];
        const position = positions[Math.floor(Math.random() * positions.length)];
        
        switch(position) {
            case 'top-right':
                notificationEl.style.top = '20px';
                notificationEl.style.right = '20px';
                break;
            case 'top-left':
                notificationEl.style.top = '20px';
                notificationEl.style.left = '20px';
                break;
            case 'bottom-right':
                notificationEl.style.bottom = '80px';
                notificationEl.style.right = '20px';
                break;
            case 'bottom-left':
                notificationEl.style.bottom = '80px';
                notificationEl.style.left = '20px';
                break;
        }
        
        document.body.appendChild(notificationEl);
        
        // Remove notification after delay
        setTimeout(() => {
            if (notificationEl.parentNode) {
                notificationEl.style.animation = 'fadeOutNotification 0.5s cubic-bezier(0.68, -0.55, 0.265, 1.55) forwards';
                setTimeout(() => {
                    if (notificationEl.parentNode) {
                        notificationEl.parentNode.removeChild(notificationEl);
                    }
                    isProcessingNotification = false;
                    processNotificationQueue();
                }, 500);
            }
        }, 3000);
    }

    function checkNotifications() {
        // Check for any stored notifications
        const hasNewNotifications = Math.random() > 0.7;
        if (hasNewNotifications) {
            setTimeout(() => {
                showNotification('مرحباً بك في الرواق الرقمي', 'info');
            }, 2000);
        }
    }

    // Dark mode toggle
    function toggleDarkMode() {    
        isDarkMode = !isDarkMode;    
        const darkModeToggle = document.querySelector('.theme-toggle i');    
        if (!darkModeToggle) return;
        
        if (isDarkMode) {    
            document.body.classList.add('dark-mode');    
            darkModeToggle.className = 'fa-solid fa-sun';    
            showNotification('تم تفعيل الوضع الليلي', 'success');    
        } else {    
            document.body.classList.remove('dark-mode');    
            darkModeToggle.className = 'fa-solid fa-moon';    
            showNotification('تم تعطيل الوضع الليلي', 'info');    
        }    
        
        // Save preference
        localStorage.setItem('darkMode', isDarkMode);    
        
        // Animation
        const toggleBtn = document.querySelector('.theme-toggle');
        if (toggleBtn) {
            toggleBtn.style.transform = 'rotate(180deg) scale(1.1)';
            setTimeout(() => {
                toggleBtn.style.transform = '';
            }, 300);
        }
    }    

    // Scroll to top
    function scrollToTop() {
        window.scrollTo({
            top: 0,
            behavior: 'smooth'
        });
    }

    // إغلاق القوائم عند النقر خارجها
    document.addEventListener('click', (e) => {
        if (!e.target.closest('.post-options-menu') && !e.target.closest('.fa-ellipsis-h')) {
            document.querySelectorAll('.post-options-menu').forEach(menu => {
                menu.style.display = 'none';
            });
        }
    });

    // إغلاق lightbox بالضغط على ESC
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            const lightbox = document.getElementById('lightbox');
            if (lightbox && lightbox.style.display === 'flex') {
                closeLightbox();
            }
        }
    });

    // تحميل تفضيل الوضع الليلي
    window.addEventListener('DOMContentLoaded', () => {
        const savedDarkMode = localStorage.getItem('darkMode') === 'true';
        if (savedDarkMode) {
            isDarkMode = true;
            document.body.classList.add('dark-mode');
            document.querySelector('.theme-toggle i').className = 'fa-solid fa-sun';
        }
    });

    // منع إعادة إرسال النموذج
    if (window.history.replaceState) {
        window.history.replaceState(null, null, window.location.href);
    }

    // منع النقر الأيمن على الصور
    document.addEventListener('contextmenu', (e) => {
        if (e.target.tagName === 'IMG') {
            e.preventDefault();
            showNotification('تم منع حفظ الصورة', 'info');
        }
    }, false);

    // معالجة حالات اتصال/انقطاع الإنترنت
    window.addEventListener('online', () => {
        showNotification('تم استعادة الاتصال بالإنترنت', 'success');
    });

    window.addEventListener('offline', () => {
        showNotification('فقدت الاتصال بالإنترنت', 'warning');
    });

    // اهتزاز خفيف على الجوال (اختياري)
    function vibrate(duration = 30) {
        if (navigator.vibrate) {
            navigator.vibrate(duration);
        }
    }

    // إضافة اهتزاز خفيف عند الإعجاب
    const originalHandleLike = handleLike;
    handleLike = function(postId, btn) {
        vibrate(30);
        originalHandleLike(postId, btn);
    };

    // تمكين الإدخال عند الضغط على Enter في التعليقات
    document.addEventListener('keypress', (e) => {
        if (e.key === 'Enter' && e.target.type === 'text' && e.target.placeholder.includes('رداً')) {
            const postId = e.target.id.split('-')[1];
            if (postId) {
                submitComment(postId);
            }
        }
    });
    </script>    
</body>    
</html>