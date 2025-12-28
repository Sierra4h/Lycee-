<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (!isset($_SESSION['user_id'])) { 
    header("Location: index.php"); 
    exit; 
}

include 'db.php';

// CSRF حماية
if (!isset($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf'];

$user_id = $_SESSION['user_id'];

// جلب بيانات المستخدم مرة واحدة فقط
$stmt = $conn->prepare("SELECT id, name, email, bio, color, avatar, theme_color, created_at, last_login FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$stmt->close();

// bio افتراضي
if (empty($user['bio']) || $user['bio'] === null) {
    $user['bio'] = "مرحباً! أنا طالب في ثانوية أول نوفمبر 1954";
}

// ألوان وإعدادات افتراضية
$user['color'] = isset($user['color']) ? $user['color'] : '#4f46e5';
$user['theme_color'] = isset($user['theme_color']) ? $user['theme_color'] : $user['color'];

// عدد المنشورات
$stmt = $conn->prepare("SELECT COUNT(*) as c FROM posts WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$post_count = $stmt->get_result()->fetch_assoc()['c'];
$stmt->close();

// عدد الإعجابات على منشورات المستخدم
$stmt = $conn->prepare("SELECT COUNT(*) as c FROM likes WHERE post_id IN (SELECT id FROM posts WHERE user_id = ?)");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$total_likes = $stmt->get_result()->fetch_assoc()['c'];
$stmt->close();

// عدد التعليقات للمستخدم
$stmt = $conn->prepare("SELECT COUNT(*) as c FROM comments WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$total_comments = $stmt->get_result()->fetch_assoc()['c'];
$stmt->close();

// الأخطاء والنجاح
$errors = [];
$success_msg = "";

// معالجة النماذج
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    // التحقق من CSRF
    if (!isset($_POST['csrf']) || $_POST['csrf'] != $csrf_token) {
        $errors[] = "رمز الحماية غير صالح، يرجى تحديث الصفحة والمحاولة مرة أخرى.";
    } else {
        
        // 1. تحديث البيانات الشخصية
        if(isset($_POST['update_profile'])){
            $name = isset($_POST['name']) ? trim($_POST['name']) : '';
            $color = isset($_POST['color']) ? trim($_POST['color']) : '#4f46e5';
            $bio = isset($_POST['bio']) ? trim($_POST['bio']) : '';

            // التحقق من الاسم
            if(empty($name)){
                $errors[] = "الاسم لا يمكن أن يكون فارغاً.";
            } elseif (!preg_match('/^[\p{L}\p{N}\s\-_.]+$/u', $name)) {
                $errors[] = "الاسم يحتوي على رموز غير مسموحة.";
            } elseif (strlen($name) < 2 || strlen($name) > 30) {
                $errors[] = "الاسم يجب أن يكون بين 2 و 30 حرفاً.";
            }

            // التحقق من الـ bio
            if (strlen($bio) > 200) {
                $errors[] = "الوصف الشخصي لا يمكن أن يتجاوز 200 حرف.";
            }

            // إذا لم يكن هناك أخطاء
            if(empty($errors)){
                // التحقق من عدم تكرار الاسم
                $check = $conn->prepare("SELECT id FROM users WHERE name = ? AND id != ?");
                $check->bind_param("si", $name, $user_id);
                $check->execute();
                
                if ($check->get_result()->num_rows > 0) {
                    $errors[] = "هذا الاسم مستخدم بالفعل.";
                } else {
                    // تنفيذ التحديث
                    $stmt = $conn->prepare("UPDATE users SET name = ?, color = ?, bio = ?, theme_color = ? WHERE id = ?");
                    $stmt->bind_param("ssssi", $name, $color, $bio, $color, $user_id);
                    if ($stmt->execute()) {
                        $success_msg = "تم تحديث الملف الشخصي بنجاح!";
                        // تحديث بيانات الجلسة
                        $_SESSION['user_name'] = $name;
                        // تحديث بيانات المستخدم
                        $user['name'] = $name;
                        $user['color'] = $color;
                        $user['bio'] = $bio;
                    } else {
                        $errors[] = "حدث خطأ أثناء تحديث البيانات.";
                    }
                    $stmt->close();
                }
            }
        }

        // 2. رفع الصورة
        if(isset($_FILES['avatar']) && $_FILES['avatar']['error'] == 0){
            $avatar = $_FILES['avatar'];
            $allowed_types = ['image/jpeg','image/png','image/webp','image/gif'];

            if(in_array($avatar['type'], $allowed_types) && $avatar['size'] <= 2*1024*1024){
                $upload_dir = 'uploads/avatars/';
                if(!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
                
                $ext = strtolower(pathinfo($avatar['name'], PATHINFO_EXTENSION));
                $new_name = 'avatar_'.$user_id.'_'.time().'.'.$ext;
                $upload_path = $upload_dir . $new_name;

                if (move_uploaded_file($avatar['tmp_name'], $upload_path)) {
                    // تحديث قاعدة البيانات
                    $stmt = $conn->prepare("UPDATE users SET avatar = ? WHERE id = ?");
                    $stmt->bind_param("si", $new_name, $user_id);
                    if ($stmt->execute()) {
                        // حذف الصورة القديمة إذا كانت موجودة
                        if (!empty($user['avatar']) && file_exists($upload_dir.$user['avatar'])) {
                            @unlink($upload_dir.$user['avatar']);
                        }
                        $success_msg = "تم تحديث الصورة الشخصية بنجاح!";
                        $user['avatar'] = $new_name;
                    }
                    $stmt->close();
                } else {
                    $errors[] = "فشل في رفع الصورة.";
                }
            } else {
                $errors[] = "نوع الملف غير مدعوم أو حجمه كبير جداً (الحد الأقصى 2MB)!";
            }
        }
    }
}

// تحديث وقت آخر زيارة
$stmt = $conn->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$stmt->close();

?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta http-equiv="Content-Type" content="text/html; charset=utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0">
<title>الملف الشخصي | الرواق الرقمي</title>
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
        --gradient-primary: linear-gradient(135deg, #4f46e5, #7c3aed);
        --gradient-secondary: linear-gradient(135deg, #f43f5e, #ec4899);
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
        --gradient-primary: linear-gradient(135deg, #6366f1, #8b5cf6);
        --gradient-secondary: linear-gradient(135deg, #ec4899, #db2777);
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
    
    /* Preloader - تم التبسيط */
    #profile-preloader { 
        position: fixed; 
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: var(--bg); 
        display: flex; 
        flex-direction: column;
        align-items: center; 
        justify-content: center; 
        z-index: 9999;
    }    
    .profile-spinner { 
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
    .profile-navbar { 
        position: sticky; 
        top: 0; 
        z-index: 1000; 
        background: var(--card); 
        border-bottom: 1px solid var(--border); 
        padding: 0.8rem 1.5rem; 
        display: flex; 
        justify-content: space-between; 
        align-items: center;
        box-shadow: 0 2px 10px var(--shadow);
    }    
    
    .profile-title { 
        font-weight: 800; 
        font-size: 1.2rem; 
        background: linear-gradient(90deg, var(--primary), var(--secondary), var(--primary)); 
        background-size: 200% auto; 
        -webkit-background-clip: text; 
        -webkit-text-fill-color: transparent; 
        background-clip: text;
    }
    
    .nav-actions {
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
        color: var(--text-muted);
    }
    
    .back-btn {
        background: var(--hover);
        border: 1px solid var(--border);
        border-radius: 50%;
        width: 40px;
        height: 40px;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        color: var(--text-muted);
        text-decoration: none;
    }
    
    /* Container */
    .profile-container { 
        max-width: 800px; 
        margin: 20px auto; 
        padding: 0 20px;
    }
    
    /* Cards */
    .profile-card { 
        background: var(--card); 
        border-radius: 20px; 
        padding: 24px; 
        box-shadow: 0 8px 30px var(--shadow); 
        margin-bottom: 20px; 
        border: 1px solid var(--border);
    }
    
    /* Alerts */
    .alert-box { 
        padding: 14px 20px; 
        border-radius: 12px; 
        margin-bottom: 20px; 
        display: flex; 
        align-items: center; 
        gap: 12px;
        font-weight: 600;
        border: 1px solid transparent;
    }
    
    .alert-error { 
        background: rgba(244, 63, 94, 0.1); 
        color: var(--secondary); 
        border-color: rgba(244, 63, 94, 0.2);
    }
    
    .alert-success { 
        background: rgba(16, 185, 129, 0.1); 
        color: var(--success); 
        border-color: rgba(16, 185, 129, 0.2);
    }
    
    /* Avatar Section - تم التصحيح */
    .avatar-section { 
        text-align: center; 
        position: relative; 
        margin-bottom: 30px;
    }
    
    .avatar-wrapper {
        position: relative;
        width: 140px;
        height: 140px;
        margin: 0 auto 15px;
        cursor: pointer;
        border-radius: 50%;
        background: var(--hover);
        overflow: hidden;
        border: 3px solid var(--card);
    }
    
    /* تم التصحيح: صورة البروفايل الكبيرة */
    .avatar-img {
        width: 100% !important;
        height: 100% !important;
        object-fit: cover !important;
        border-radius: 50% !important;
        display: block !important;
    }
    
    .avatar-overlay {
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(0, 0, 0, 0.5);
        display: flex;
        align-items: center;
        justify-content: center;
        opacity: 0;
        border-radius: 50%;
    }
    
    .avatar-wrapper:hover .avatar-overlay {
        opacity: 1;
    }
    
    /* تم التصحيح: الأزرار ظاهرة دائماً */
    .avatar-actions {
        display: flex !important;
        justify-content: center;
        gap: 10px;
        margin-top: 10px;
        opacity: 1 !important;
        visibility: visible !important;
    }
    
    .avatar-btn {
        background: var(--hover);
        border: 1px solid var(--border);
        border-radius: 20px;
        padding: 8px 16px;
        font-size: 0.85rem;
        color: var(--text-muted);
        cursor: pointer;
        display: flex;
        align-items: center;
        gap: 6px;
    }
    
    /* User Info */
    .user-name {
        font-size: 1.8rem;
        font-weight: 800;
        color: var(--text-main);
        margin-bottom: 8px;
        background: var(--gradient-primary);
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
        background-clip: text;
    }
    
    .user-bio {
        color: var(--text-muted);
        font-size: 1rem;
        max-width: 500px;
        margin: 0 auto 20px;
        line-height: 1.5;
    }
    
    /* Stats Grid */
    .stats-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(100px, 1fr));
        gap: 15px;
        margin: 25px 0;
    }
    
    .stat-item {
        background: var(--hover);
        border-radius: 16px;
        padding: 20px 15px;
        text-align: center;
        border: 1px solid var(--border);
    }
    
    .stat-number {
        font-size: 1.8rem;
        font-weight: 800;
        color: var(--primary);
        display: block;
        margin-bottom: 5px;
    }
    
    .stat-label {
        font-size: 0.85rem;
        color: var(--text-muted);
        font-weight: 600;
    }
    
    /* Scrollbar */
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
    }
</style>
</head>
<body>
<!-- Preloader - مبسط -->
<div id="profile-preloader">
    <div class="profile-spinner"></div>
    <div style="color: var(--text-muted); font-size: 0.9rem;">جاري تحميل الملف الشخصي...</div>
</div>

<!-- Navbar -->
<nav class="profile-navbar">    
    <a href="home.php" class="back-btn" title="العودة للرئيسية">
        <i class="fa-solid fa-arrow-right"></i>
    </a>    
    <div class="profile-title">الملف الشخصي</div>    
    <div class="nav-actions">
        <div class="theme-toggle" onclick="toggleDarkMode()" title="تبديل الوضع الليلي">    
            <i class="fa-solid fa-moon"></i>    
        </div>    
    </div>    
</nav>

<div class="profile-container">
    <!-- نظام التنبيهات -->
    <?php if(!empty($errors)): ?>
        <?php foreach($errors as $error): ?>
            <div class="alert-box alert-error">
                <i class="fas fa-exclamation-circle"></i>
                <span><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
    
    <?php if(!empty($success_msg)): ?>
        <div class="alert-box alert-success">
            <i class="fas fa-check-circle"></i>
            <span><?php echo htmlspecialchars($success_msg, ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
    <?php endif; ?>

    <!-- بطاقة الملف الشخصي الرئيسية -->
    <div class="profile-card" style="background: var(--gradient-primary); color: white;">
        <div class="avatar-section">
            <div class="avatar-wrapper" onclick="openAvatarUpload()">
                <?php 
                $avatar_path = '';
                if(!empty($user['avatar']) && file_exists('uploads/avatars/'.$user['avatar'])){
                    $avatar_path = 'uploads/avatars/'.$user['avatar'];
                    echo "<img src='$avatar_path' class='avatar-img' alt='صورة المستخدم'>";
                } else {
                    echo '<div class="avatar-img" style="display: flex; justify-content: center; align-items: center; font-size: 3rem; color: white; background: '.htmlspecialchars($user['color']).';">';
                    echo mb_substr($user['name'],0,1);
                    echo '</div>';
                }
                ?>
                <div class="avatar-overlay">
                    <i class="fa-solid fa-camera"></i>
                </div>
            </div>
            
            <!-- تم التصحيح: الأزرار ظاهرة دائماً -->
            <div class="avatar-actions">
                <button type="button" class="avatar-btn" onclick="openAvatarUpload()">
                    <i class="fa-solid fa-upload"></i>
                    تغيير الصورة
                </button>
                <button type="button" class="avatar-btn" onclick="openAvatarView()">
                    <i class="fa-solid fa-expand"></i>
                    عرض الصورة
                </button>
            </div>
            
            <h1 class="user-name" id="displayName"><?php echo htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8'); ?></h1>
            
            <div class="user-bio" id="displayBio">
                <?php echo nl2br(htmlspecialchars($user['bio'], ENT_QUOTES, 'UTF-8')); ?>
            </div>
            
            <!-- الشبكة الإحصائية -->
            <div class="stats-grid">
                <div class="stat-item" style="background: rgba(255, 255, 255, 0.1); border-color: rgba(255, 255, 255, 0.2);">
                    <span class="stat-number"><?php echo $post_count; ?></span>
                    <span class="stat-label" style="color: rgba(255, 255, 255, 0.9);">المنشورات</span>
                </div>
                <div class="stat-item" style="background: rgba(255, 255, 255, 0.1); border-color: rgba(255, 255, 255, 0.2);">
                    <span class="stat-number"><?php echo $total_likes; ?></span>
                    <span class="stat-label" style="color: rgba(255, 255, 255, 0.9);">الإعجابات</span>
                </div>
                <div class="stat-item" style="background: rgba(255, 255, 255, 0.1); border-color: rgba(255, 255, 255, 0.2);">
                    <span class="stat-number"><?php echo $total_comments; ?></span>
                    <span class="stat-label" style="color: rgba(255, 255, 255, 0.9);">التعليقات</span>
                </div>
            </div>
            
            <!-- أزرار سريعة -->
            <div style="display: flex; gap: 10px; justify-content: center; margin-top: 20px; flex-wrap: wrap;">
                <button type="button" class="avatar-btn" onclick="scrollToSection('edit-section')" 
                        style="background: rgba(255, 255, 255, 0.2); color: white; border-color: rgba(255, 255, 255, 0.3);">
                    <i class="fa-solid fa-user-edit"></i>
                    تعديل الملف
                </button>
                <button type="button" class="avatar-btn" onclick="scrollToSection('advanced-section')" 
                        style="background: rgba(255, 255, 255, 0.2); color: white; border-color: rgba(255, 255, 255, 0.3);">
                    <i class="fa-solid fa-tools"></i>
                    الإجراءات
                </button>
            </div>
        </div>
    </div>
        <!-- قسم تعديل البيانات الشخصية -->
    <div class="profile-card" id="edit-section">
        <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 20px; padding-bottom: 15px; border-bottom: 2px solid var(--border);">
            <div style="width: 40px; height: 40px; background: var(--gradient-primary); border-radius: 12px; display: flex; align-items: center; justify-content: center;">
                <i class="fa-solid fa-user-edit" style="color: white; font-size: 1.2rem;"></i>
            </div>
            <div>
                <h3 style="font-size: 1.3rem; color: var(--text-main); margin: 0;">تعديل البيانات الشخصية</h3>
                <p style="color: var(--text-muted); font-size: 0.9rem; margin: 5px 0 0;">قم بتحديث معلوماتك الشخصية</p>
            </div>
        </div>
        
        <form method="POST" id="editForm">
            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($csrf_token); ?>">
            <input type="hidden" name="update_profile" value="1">
            
            <div style="display: grid; gap: 20px;">
                <!-- حقل الاسم -->
                <div class="form-group">
                    <label style="display: flex; align-items: center; gap: 8px; font-weight: 600; color: var(--text-main); margin-bottom: 8px;">
                        <i class="fa-solid fa-signature" style="color: var(--primary);"></i>
                        الاسم المعروض
                    </label>
                    <div style="position: relative;">
                        <input type="text" name="name" id="nameInput" 
                               value="<?php echo htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8'); ?>" 
                               required
                               style="width: 100%; padding: 14px 45px 14px 16px; border: 2px solid var(--border); border-radius: 12px; 
                                      font-size: 1rem; background: var(--card); color: var(--text-main);
                                      font-family: 'Cairo', sans-serif;">
                        <div style="position: absolute; left: 15px; top: 50%; transform: translateY(-50%); 
                                    color: var(--text-muted); pointer-events: none;">
                            <i class="fa-solid fa-user"></i>
                        </div>
                    </div>
                    <div id="nameCounter" style="text-align: left; font-size: 0.8rem; color: var(--text-muted); margin-top: 5px;">
                        <span id="nameCount"><?php echo mb_strlen($user['name']); ?></span>/30
                    </div>
                </div>
                
                <!-- حقل الوصف الشخصي -->
                <div class="form-group">
                    <label style="display: flex; align-items: center; gap: 8px; font-weight: 600; color: var(--text-main); margin-bottom: 8px;">
                        <i class="fa-solid fa-quote-left" style="color: var(--primary);"></i>
                        الوصف الشخصي (نبذة عنك)
                    </label>
                    <div style="position: relative;">
                        <textarea name="bio" id="bioInput" 
                                  rows="3"
                                  placeholder="أخبرنا عن نفسك..."
                                  style="width: 100%; padding: 14px 45px 14px 16px; border: 2px solid var(--border); border-radius: 12px; 
                                         font-size: 1rem; background: var(--card); color: var(--text-main);
                                         font-family: 'Cairo', sans-serif; resize: vertical; min-height: 100px;"><?php echo htmlspecialchars($user['bio'], ENT_QUOTES, 'UTF-8'); ?></textarea>
                        <div style="position: absolute; left: 15px; top: 15px; color: var(--text-muted); pointer-events: none;">
                            <i class="fa-solid fa-pen"></i>
                        </div>
                    </div>
                    <div id="bioCounter" style="text-align: left; font-size: 0.8rem; color: var(--text-muted); margin-top: 5px;">
                        <span id="bioCount"><?php echo mb_strlen($user['bio']); ?></span>/200
                    </div>
                </div>
                
                <!-- حقل اللون -->
                <div class="form-group">
                    <label style="display: flex; align-items: center; gap: 8px; font-weight: 600; color: var(--text-main); margin-bottom: 8px;">
                        <i class="fa-solid fa-palette" style="color: var(--primary);"></i>
                        لون السمة الشخصية
                    </label>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(100px, 1fr)); gap: 10px;">
                        <?php 
                        $color_options = [
                            '#4f46e5' => 'أزرق أساسي',
                            '#10b981' => 'أخضر طبيعي',
                            '#f43f5e' => 'وردي نابض',
                            '#f59e0b' => 'برتقالي دافئ',
                            '#8b5cf6' => 'بنفسجي ملكي',
                            '#06b6d4' => 'سماوي نقي',
                            '#84cc16' => 'ليموني منعش',
                            '#ef4444' => 'أحمر جريء',
                            '#f97316' => 'برتقالي ناري',
                            '#6366f1' => 'أزرق مضيء'
                        ];
                        
                        foreach($color_options as $color_value => $color_name): 
                            $checked = ($user['color'] == $color_value) ? 'checked' : '';
                        ?>
                        <label style="cursor: pointer; display: block;">
                            <input type="radio" name="color" value="<?php echo $color_value; ?>" 
                                   <?php echo $checked; ?>
                                   style="display: none;"
                                   onchange="updateColorPreview()">
                            <div class="color-option" 
                                 style="border-radius: 12px; padding: 15px; text-align: center; 
                                        border: 2px solid <?php echo $checked ? 'var(--primary)' : 'var(--border)'; ?>;
                                        background: <?php echo $color_value; ?>20;
                                        color: var(--text-main);">
                                <div style="width: 40px; height: 40px; background: <?php echo $color_value; ?>; 
                                            border-radius: 10px; margin: 0 auto 10px; border: 3px solid white; box-shadow: 0 3px 10px rgba(0,0,0,0.1);">
                                </div>
                                <div style="font-size: 0.85rem; font-weight: 600;"><?php echo $color_name; ?></div>
                            </div>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <!-- حقل معرف المستخدم -->
                <div class="form-group">
                    <label style="display: flex; align-items: center; gap: 8px; font-weight: 600; color: var(--text-main); margin-bottom: 8px;">
                        <i class="fa-solid fa-id-card" style="color: var(--primary);"></i>
                        معرف المستخدم
                    </label>
                    <div style="position: relative;">
                        <input type="text" value="@user_<?php echo $user_id; ?>" 
                               readonly
                               style="width: 100%; padding: 14px 45px 14px 16px; border: 2px solid var(--border); border-radius: 12px; 
                                      font-size: 1rem; background: var(--hover); color: var(--text-muted);
                                      font-family: 'Cairo', sans-serif; cursor: not-allowed;">
                        <div style="position: absolute; left: 15px; top: 50%; transform: translateY(-50%); 
                                    color: var(--text-muted); pointer-events: none;">
                            <i class="fa-solid fa-hashtag"></i>
                        </div>
                        <button type="button" onclick="copyUserId()" 
                                style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%);
                                       background: var(--hover); border: 1px solid var(--border); border-radius: 8px;
                                       padding: 6px 12px; color: var(--text-muted); cursor: pointer; font-size: 0.8rem;">
                            <i class="fa-solid fa-copy"></i> نسخ
                        </button>
                    </div>
                </div>
            </div>
            
            <!-- أزرار الحفظ -->
            <div style="display: flex; gap: 12px; margin-top: 25px; padding-top: 20px; border-top: 1px solid var(--border);">
                <button type="submit" class="save-btn" 
                        style="flex: 1; background: var(--gradient-primary); color: white; border: none; padding: 14px; 
                               border-radius: 12px; font-weight: 600; cursor: pointer;
                               display: flex; align-items: center; justify-content: center; gap: 8px;">
                    <i class="fa-solid fa-save"></i>
                    حفظ التغييرات
                </button>
                <button type="button" class="cancel-btn" onclick="resetForm()"
                        style="padding: 14px 24px; background: var(--hover); border: 1px solid var(--border); 
                               border-radius: 12px; color: var(--text-muted); font-weight: 600; cursor: pointer;">
                    إعادة تعيين
                </button>
            </div>
        </form>
    </div>

    <!-- قسم الإجراءات المتقدمة - مبسط -->
    <div class="profile-card" id="advanced-section">
        <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 20px; padding-bottom: 15px; border-bottom: 2px solid var(--border);">
            <div style="width: 40px; height: 40px; background: linear-gradient(135deg, #3b82f6, #06b6d4); border-radius: 12px; display: flex; align-items: center; justify-content: center;">
                <i class="fa-solid fa-tools" style="color: white; font-size: 1.2rem;"></i>
            </div>
            <div>
                <h3 style="font-size: 1.3rem; color: var(--text-main); margin: 0;">الإجراءات</h3>
                <p style="color: var(--text-muted); font-size: 0.9rem; margin: 5px 0 0;">إجراءات على حسابك</p>
            </div>
        </div>
        
        <div style="display: grid; gap: 10px;">
            <!-- تصدير البيانات -->
            <button type="button" class="action-btn" onclick="exportData()"
                    style="display: flex; align-items: center; justify-content: space-between; padding: 15px; 
                           background: var(--hover); border: 1px solid var(--border); border-radius: 12px; 
                           color: var(--text-main); cursor: pointer; text-align: right; width: 100%;">
                <div style="display: flex; align-items: center; gap: 10px;">
                    <div style="width: 36px; height: 36px; background: rgba(59, 130, 246, 0.1); border-radius: 8px; 
                                display: flex; align-items: center; justify-content: center;">
                        <i class="fa-solid fa-download" style="color: var(--info);"></i>
                    </div>
                    <div style="text-align: right;">
                        <div style="font-weight: 600;">تصدير بياناتي</div>
                        <div style="font-size: 0.85rem; color: var(--text-muted);">تحميل نسخة من بياناتك الشخصية</div>
                    </div>
                </div>
                <i class="fa-solid fa-chevron-left" style="color: var(--text-muted);"></i>
            </button>
            
            <!-- حذف جميع المنشورات -->
            <button type="button" class="action-btn" onclick="confirmDeletePosts()"
                    style="display: flex; align-items: center; justify-content: space-between; padding: 15px; 
                           background: var(--hover); border: 1px solid var(--border); border-radius: 12px; 
                           color: var(--text-main); cursor: pointer; text-align: right; width: 100%;">
                <div style="display: flex; align-items: center; gap: 10px;">
                    <div style="width: 36px; height: 36px; background: rgba(245, 158, 11, 0.1); border-radius: 8px; 
                                display: flex; align-items: center; justify-content: center;">
                        <i class="fa-solid fa-trash-alt" style="color: var(--warning);"></i>
                    </div>
                    <div style="text-align: right;">
                        <div style="font-weight: 600;">حذف جميع المنشورات</div>
                        <div style="font-size: 0.85rem; color: var(--text-muted);">حذف جميع منشوراتك بشكل دائم</div>
                    </div>
                </div>
                <i class="fa-solid fa-chevron-left" style="color: var(--text-muted);"></i>
            </button>
            
            <!-- إحصائيات النشاط -->
            <div style="margin-top: 20px;">
                <h4 style="color: var(--text-main); margin-bottom: 15px; display: flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-chart-line" style="color: var(--primary);"></i>
                    إحصائيات النشاط
                </h4>
                
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px;">
                    <div style="background: var(--hover); border-radius: 12px; padding: 15px; text-align: center; border: 1px solid var(--border);">
                        <div style="font-size: 0.9rem; color: var(--text-muted); margin-bottom: 5px;">آخر زيارة</div>
                        <div style="font-weight: 600; color: var(--text-main);">
                            <?php 
                            $last_visit = date("Y-m-d H:i", strtotime($user['last_login'] ?? 'now'));
                            echo $last_visit;
                            ?>
                        </div>
                    </div>
                    
                    <div style="background: var(--hover); border-radius: 12px; padding: 15px; text-align: center; border: 1px solid var(--border);">
                        <div style="font-size: 0.9rem; color: var(--text-muted); margin-bottom: 5px;">تاريخ التسجيل</div>
                        <div style="font-weight: 600; color: var(--text-main);">
                            <?php 
                            $join_date = date("Y-m-d", strtotime($user['created_at'] ?? 'now'));
                            echo $join_date;
                            ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- زر تسجيل الخروج -->
    <div style="text-align: center; margin: 30px 0;">
        <a href="logout.php" onclick="return confirmLogout()"
           style="display: inline-flex; align-items: center; gap: 10px; padding: 14px 28px; 
                  background: linear-gradient(135deg, #ef4444, #dc2626); color: white; border-radius: 12px; 
                  font-weight: 600; text-decoration: none;
                  box-shadow: 0 4px 12px rgba(239, 68, 68, 0.2);">
            <i class="fa-solid fa-sign-out-alt"></i>
            تسجيل الخروج
        </a>
    </div>
</div>

<!-- Lightbox للصورة -->
<div class="lightbox" id="avatarLightbox">
    <div class="close-lightbox" onclick="closeAvatarView()">&times;</div>
    <?php if(!empty($avatar_path)): ?>
        <img src="<?php echo $avatar_path; ?>" alt="الصورة الشخصية">
    <?php endif; ?>
</div>

<!-- نموذج رفع الصورة الخفي -->
<form id="avatarUploadForm" method="POST" enctype="multipart/form-data" style="display: none;">
    <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($csrf_token); ?>">
    <input type="file" name="avatar" id="avatarInput" accept="image/*" onchange="uploadAvatar(this)">
</form>

<style>
    /* Lightbox للصورة */
    .lightbox {
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0, 0, 0, 0.9);
        z-index: 9999;
        display: none;
        align-items: center;
        justify-content: center;
    }
    
    .lightbox.open {
        display: flex;
    }
    
    .lightbox img {
        max-width: 90%;
        max-height: 90%;
        border-radius: 16px;
    }
    
    .close-lightbox {
        position: absolute;
        top: 30px;
        right: 30px;
        color: white;
        font-size: 40px;
        cursor: pointer;
        background: rgba(255, 255, 255, 0.1);
        width: 50px;
        height: 50px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    
    /* Responsive Design */
    @media (max-width: 768px) {
        .profile-navbar {
            padding: 0.7rem 1rem;
        }
        
        .profile-title {
            font-size: 1rem;
        }
        
        .profile-container {
            padding: 0 15px;
            margin: 15px auto;
        }
        
        .profile-card {
            padding: 20px;
            border-radius: 18px;
        }
        
        .avatar-wrapper {
            width: 120px;
            height: 120px;
        }
        
        .user-name {
            font-size: 1.5rem;
        }
        
        .stats-grid {
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
        }
        
        .stat-item {
            padding: 15px 10px;
        }
        
        .stat-number {
            font-size: 1.5rem;
        }
        
        .lightbox img {
            max-width: 95%;
            max-height: 80%;
        }
        
        .close-lightbox {
            top: 20px;
            right: 20px;
            width: 44px;
            height: 44px;
            font-size: 32px;
        }
    }
    
    @media (max-width: 480px) {
        .profile-navbar {
            padding: 0.6rem 0.8rem;
        }
        
        .profile-title {
            font-size: 0.9rem;
        }
        
        .nav-actions {
            gap: 8px;
        }
        
        .theme-toggle, .back-btn {
            width: 36px;
            height: 36px;
        }
        
        .profile-card {
            padding: 18px;
            margin-bottom: 15px;
        }
        
        .avatar-wrapper {
            width: 100px;
            height: 100px;
        }
        
        .user-name {
            font-size: 1.3rem;
        }
        
        .user-bio {
            font-size: 0.9rem;
        }
        
        .stats-grid {
            grid-template-columns: repeat(3, 1fr);
        }
        
        .stat-item {
            padding: 12px 8px;
        }
        
        .stat-number {
            font-size: 1.3rem;
        }
        
        .stat-label {
            font-size: 0.8rem;
        }
        
        .lightbox img {
            max-width: 100%;
            max-height: 70%;
            border-radius: 12px;
        }
        
        .close-lightbox {
            top: 15px;
            right: 15px;
            width: 40px;
            height: 40px;
            font-size: 28px;
        }
    }
    </style>
    <script>
// ============ تم التصحيح: حل بسيط لللودنغ ============
// إخفاء اللودنغ مباشرة عند تحميل الصفحة
window.addEventListener('load', function() {
    setTimeout(function() {
        const preloader = document.getElementById('profile-preloader');
        if (preloader) {
            preloader.style.display = 'none';
        }
    }, 300);
});

// احتياطي: إخفاء بعد 3 ثواني كحد أقصى
setTimeout(function() {
    const preloader = document.getElementById('profile-preloader');
    if (preloader && preloader.style.display !== 'none') {
        preloader.style.display = 'none';
    }
}, 3000);

// ============ دوال أساسية ============
function toggleDarkMode() {
    document.body.classList.toggle('dark-mode');
    const isDarkMode = document.body.classList.contains('dark-mode');
    localStorage.setItem('darkMode', isDarkMode);
    
    const icon = document.querySelector('.theme-toggle i');
    if (icon) {
        if (isDarkMode) {
            icon.className = 'fa-solid fa-sun';
            icon.parentElement.title = 'الوضع النهاري';
        } else {
            icon.className = 'fa-solid fa-moon';
            icon.parentElement.title = 'الوضع الليلي';
        }
    }
}

// تهيئة الوضع المظلم من التخزين المحلي
const isDarkMode = localStorage.getItem('darkMode') === 'true';
if (isDarkMode) {
    document.body.classList.add('dark-mode');
    const icon = document.querySelector('.theme-toggle i');
    if (icon) {
        icon.className = 'fa-solid fa-sun';
        icon.parentElement.title = 'الوضع النهاري';
    }
}

// ============ دوال الصورة الشخصية ============
function openAvatarUpload() {
    document.getElementById('avatarInput').click();
}

function openAvatarView() {
    const avatarLightbox = document.getElementById('avatarLightbox');
    if (avatarLightbox) {
        avatarLightbox.classList.add('open');
        document.body.style.overflow = 'hidden';
    }
}

function closeAvatarView() {
    const avatarLightbox = document.getElementById('avatarLightbox');
    if (avatarLightbox) {
        avatarLightbox.classList.remove('open');
        document.body.style.overflow = 'auto';
    }
}

function uploadAvatar(input) {
    if (input.files && input.files[0]) {
        const file = input.files[0];
        const validTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        const maxSize = 2 * 1024 * 1024;
        
        if (!validTypes.includes(file.type)) {
            alert('نوع الملف غير مدعوم. يرجى اختيار صورة (JPG, PNG, WebP, GIF)');
            return;
        }
        
        if (file.size > maxSize) {
            alert('حجم الصورة كبير جداً. الحد الأقصى 2MB');
            return;
        }
        
        // إرسال النموذج
        document.getElementById('avatarUploadForm').submit();
    }
}

// ============ دوال النموذج ============
function scrollToSection(sectionId) {
    const section = document.getElementById(sectionId);
    if (section) {
        section.scrollIntoView({
            behavior: 'smooth',
            block: 'start'
        });
    }
}

function copyUserId() {
    const userId = "@user_<?php echo $user_id; ?>";
    navigator.clipboard.writeText(userId)
        .then(() => {
            // عرض رسالة بسيطة
            const btn = event.target.closest('button');
            if (btn) {
                const originalHTML = btn.innerHTML;
                btn.innerHTML = '<i class="fa-solid fa-check"></i> تم النسخ';
                setTimeout(() => {
                    btn.innerHTML = originalHTML;
                }, 2000);
            }
        })
        .catch(err => {
            // طريقة بديلة
            const textArea = document.createElement('textarea');
            textArea.value = userId;
            document.body.appendChild(textArea);
            textArea.select();
            document.execCommand('copy');
            document.body.removeChild(textArea);
            alert('تم نسخ معرف المستخدم');
        });
}

function resetForm() {
    if (confirm('هل تريد إعادة تعيين النموذج إلى القيم الأصلية؟')) {
        const editForm = document.getElementById('editForm');
        if (editForm) {
            editForm.reset();
            
            // إعادة تعيين العداد
            const nameInput = document.getElementById('nameInput');
            const bioInput = document.getElementById('bioInput');
            const nameCount = document.getElementById('nameCount');
            const bioCount = document.getElementById('bioCount');
            
            if (nameInput && nameCount) {
                nameCount.textContent = nameInput.value.length;
            }
            if (bioInput && bioCount) {
                bioCount.textContent = bioInput.value.length;
            }
            
            // تحديث العرض
            updateDisplay();
        }
    }
}

function updateColorPreview() {
    const selectedColor = document.querySelector('input[name="color"]:checked')?.value;
    const avatarImg = document.querySelector('.avatar-img');
    if (avatarImg && !avatarImg.querySelector('img')) {
        avatarImg.style.background = selectedColor;
    }
}

// ============ تحديث العرض في الوقت الحقيقي ============
function updateDisplay() {
    const nameInput = document.getElementById('nameInput');
    const bioInput = document.getElementById('bioInput');
    const displayName = document.getElementById('displayName');
    const displayBio = document.getElementById('displayBio');
    const nameCount = document.getElementById('nameCount');
    const bioCount = document.getElementById('bioCount');
    
    // تحديث العدادات
    if (nameInput && nameCount) {
        nameInput.addEventListener('input', function() {
            nameCount.textContent = this.value.length;
            if (displayName) {
                displayName.textContent = this.value || '<?php echo htmlspecialchars($user["name"]); ?>';
            }
        });
    }
    
    if (bioInput && bioCount) {
        bioInput.addEventListener('input', function() {
            bioCount.textContent = this.value.length;
            if (displayBio) {
                displayBio.innerHTML = this.value.replace(/\n/g, '<br>') || '<?php echo htmlspecialchars($user["bio"]); ?>';
            }
        });
    }
}

// تهيئة تحديث العرض عند تحميل الصفحة
document.addEventListener('DOMContentLoaded', function() {
    updateDisplay();
    
    // إضافة مستمعين لأزرار الألوان
    document.querySelectorAll('input[name="color"]').forEach(input => {
        input.addEventListener('change', updateColorPreview);
    });
});

// ============ التحقق من صحة النموذج ============
const editForm = document.getElementById('editForm');
if (editForm) {
    editForm.addEventListener('submit', function(e) {
        const nameInput = document.getElementById('nameInput');
        const bioInput = document.getElementById('bioInput');
        
        if (nameInput && nameInput.value.trim().length < 2) {
            e.preventDefault();
            alert('الاسم يجب أن يكون على الأقل حرفين');
            nameInput.focus();
            return;
        }
        
        if (nameInput && nameInput.value.trim().length > 30) {
            e.preventDefault();
            alert('الاسم لا يمكن أن يتجاوز 30 حرفاً');
            nameInput.focus();
            return;
        }
        
        if (bioInput && bioInput.value.trim().length > 200) {
            e.preventDefault();
            alert('الوصف الشخصي لا يمكن أن يتجاوز 200 حرف');
            bioInput.focus();
            return;
        }
        
        // تعطيل الزر أثناء الإرسال
        const submitBtn = this.querySelector('button[type="submit"]');
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> جاري الحفظ...';
        }
    });
}

// ============ الإجراءات المتقدمة ============
function exportData() {
    if (confirm('هل تريد تصدير بياناتك الشخصية؟')) {
        // إنشاء بيانات بسيطة
        const data = {
            name: document.getElementById('nameInput')?.value || '',
            bio: document.getElementById('bioInput')?.value || '',
            stats: {
                posts: <?php echo $post_count; ?>,
                likes: <?php echo $total_likes; ?>,
                comments: <?php echo $total_comments; ?>
            },
            exported_at: new Date().toLocaleString('ar-SA')
        };
        
        // تحميل الملف
        const dataStr = JSON.stringify(data, null, 2);
        const dataUri = 'data:application/json;charset=utf-8,' + encodeURIComponent(dataStr);
        const fileName = 'بياناتي_' + new Date().toISOString().split('T')[0] + '.json';
        
        const link = document.createElement('a');
        link.href = dataUri;
        link.download = fileName;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        
        alert('تم تصدير البيانات بنجاح!');
    }
}

function confirmDeletePosts() {
    if (confirm('هل أنت متأكد من حذف جميع منشوراتك؟\nهذا الإجراء لا يمكن التراجع عنه.')) {
        alert('تم طلب حذف المنشورات. في التطبيق الحقيقي، سيتم حذفها.');
        // هنا سيكون طلب AJAX في التطبيق الحقيقي
    }
}

function confirmLogout() {
    return confirm('هل تريد تسجيل الخروج؟');
}

// ============ إغلاق اللايت بوكس عند النقر خارجها ============
const avatarLightbox = document.getElementById('avatarLightbox');
if (avatarLightbox) {
    avatarLightbox.addEventListener('click', function(e) {
        if (e.target === this || e.target.classList.contains('close-lightbox')) {
            closeAvatarView();
        }
    });
}

// ============ منع إعادة إرسال النموذج ============
if (window.history.replaceState) {
    window.history.replaceState(null, null, window.location.href);
}
    </script>
    <style>
    /* تحسينات إضافية */
    .color-option {
        cursor: pointer;
        transition: all 0.2s ease;
    }
    
    .color-option:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    }
    
    input[type="text"], 
    input[type="password"], 
    textarea {
        font-family: 'Cairo', sans-serif;
    }
    
    input[type="text"]:focus, 
    textarea:focus {
        outline: none;
        border-color: var(--primary) !important;
    }
    
    .save-btn:hover {
        opacity: 0.9;
    }
    
    .avatar-btn:hover {
        background: var(--primary);
        color: white;
    }
    
    .action-btn:hover {
        background: var(--hover);
        transform: translateX(-5px);
    }
    
    /* تحسينات للجوال */
    @media (max-width: 768px) {
        .avatar-actions {
            flex-direction: column;
            gap: 8px;
        }
        
        .avatar-btn {
            width: 100%;
            justify-content: center;
        }
        
        .stats-grid {
            grid-template-columns: repeat(3, 1fr);
        }
        
        .color-option {
            padding: 10px;
        }
        
        .color-option > div:first-child {
            width: 30px;
            height: 30px;
        }
    }
    
    @media (max-width: 480px) {
        .profile-container {
            padding: 0 10px;
        }
        
        .profile-card {
            padding: 15px;
        }
        
        .avatar-wrapper {
            width: 100px;
            height: 100px;
        }
        
        .user-name {
            font-size: 1.4rem;
        }
        
        .stats-grid {
            grid-template-columns: repeat(3, 1fr);
            gap: 8px;
        }
        
        .stat-item {
            padding: 12px 8px;
        }
        
        .stat-number {
            font-size: 1.3rem;
        }
        
        .stat-label {
            font-size: 0.75rem;
        }
    }
</style>

<script>
// ============ تحسينات نهائية ============

// إغلاق اللايت بوكس بمفتاح ESC
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeAvatarView();
    }
});

// تحسين تجربة الجوال
if ('ontouchstart' in window) {
    // زيادة مساحة اللمس للأزرار الصغيرة
    document.querySelectorAll('button').forEach(btn => {
        const style = window.getComputedStyle(btn);
        const padding = parseInt(style.padding);
        if (padding < 10) {
            btn.style.minHeight = '44px';
            btn.style.minWidth = '44px';
        }
    });
}

// حفظ المسودة تلقائياً
let bioTimeout;
const bioInput = document.getElementById('bioInput');
if (bioInput) {
    bioInput.addEventListener('input', function() {
        clearTimeout(bioTimeout);
        bioTimeout = setTimeout(() => {
            localStorage.setItem('bio_draft', this.value);
        }, 1000);
    });
    
    // تحميل المسودة المحفوظة
    const savedBio = localStorage.getItem('bio_draft');
    if (savedBio && !bioInput.value.trim()) {
        bioInput.value = savedBio;
        bioInput.dispatchEvent(new Event('input'));
    }
}

// تحسين اختيار الألوان
document.querySelectorAll('.color-option').forEach(option => {
    option.addEventListener('click', function() {
        // إزالة التحديد من جميع الخيارات
        document.querySelectorAll('.color-option').forEach(opt => {
            opt.style.borderColor = 'var(--border)';
        });
        
        // تحديد الخيار الحالي
        this.style.borderColor = 'var(--primary)';
        this.style.boxShadow = '0 0 0 2px rgba(79, 70, 229, 0.2)';
    });
});

// تحميل الصفحة بسلاسة
document.addEventListener('DOMContentLoaded', function() {
    // إخفاء اللودنغ بعد تحميل كل شيء
    setTimeout(() => {
        const preloader = document.getElementById('profile-preloader');
        if (preloader) {
            preloader.style.transition = 'opacity 0.3s';
            preloader.style.opacity = '0';
            setTimeout(() => {
                preloader.style.display = 'none';
            }, 300);
        }
    }, 500);
    
    // تحميل إعدادات الوضع المظلم
    const darkMode = localStorage.getItem('darkMode') === 'true';
    if (darkMode) {
        document.body.classList.add('dark-mode');
        const icon = document.querySelector('.theme-toggle i');
        if (icon) {
            icon.className = 'fa-solid fa-sun';
        }
    }
    
    // تهيئة عرض الصورة
    const avatarWrapper = document.querySelector('.avatar-wrapper');
    if (avatarWrapper) {
        avatarWrapper.addEventListener('click', function(e) {
            if (!e.target.classList.contains('avatar-btn')) {
                openAvatarView();
            }
        });
    }
});

// عرض رسائل النجاح/الخطأ من URL
const urlParams = new URLSearchParams(window.location.search);
if (urlParams.has('success')) {
    setTimeout(() => {
        alert('تمت العملية بنجاح!');
        // إزالة المعلمة من URL
        window.history.replaceState({}, '', window.location.pathname);
    }, 500);
}

if (urlParams.has('error')) {
    setTimeout(() => {
        alert('حدث خطأ أثناء العملية');
        window.history.replaceState({}, '', window.location.pathname);
    }, 500);
}

// منع إرسال النموذج عند الضغط على Enter في textarea
const textareas = document.querySelectorAll('textarea');
textareas.forEach(textarea => {
    textarea.addEventListener('keydown', function(e) {
        if (e.key === 'Enter' && e.ctrlKey) {
            // Ctrl+Enter لإرسال النموذج
            const form = this.closest('form');
            if (form) {
                form.submit();
            }
        }
    });
});

// تحسين الوصول accessibility
document.querySelectorAll('button, a').forEach(element => {
    if (!element.getAttribute('aria-label')) {
        const text = element.textContent.trim() || element.querySelector('i')?.className || '';
        if (text) {
            element.setAttribute('aria-label', text);
        }
    }
});

// تأكيد قبل مغادرة الصفحة إذا كان هناك تغييرات غير محفوظة
let hasUnsavedChanges = false;
const formInputs = document.querySelectorAll('#editForm input, #editForm textarea');
formInputs.forEach(input => {
    const originalValue = input.value;
    input.addEventListener('input', function() {
        hasUnsavedChanges = this.value !== originalValue;
    });
});

window.addEventListener('beforeunload', function(e) {
    if (hasUnsavedChanges) {
        e.preventDefault();
        e.returnValue = 'لديك تغييرات غير محفوظة. هل أنت متأكد من أنك تريد المغادرة؟';
    }
});

// حل نهائي لمشكلة اللودنغ - التأكد من إخفائه
window.addEventListener('load', function() {
    // محاولة أولى
    setTimeout(hidePreloader, 300);
    
    // محاولة ثانية احتياطية
    setTimeout(hidePreloader, 1000);
    
    // محاولة أخيرة بعد 3 ثواني
    setTimeout(hidePreloader, 3000);
});

function hidePreloader() {
    const preloader = document.getElementById('profile-preloader');
    if (preloader && preloader.style.display !== 'none') {
        preloader.style.opacity = '0';
        setTimeout(() => {
            preloader.style.display = 'none';
        }, 300);
    }
}

// إضافة تأثير بسيط للأزرار
document.querySelectorAll('button, .avatar-btn, .action-btn').forEach(btn => {
    btn.addEventListener('mousedown', function() {
        this.style.transform = 'scale(0.98)';
    });
    
    btn.addEventListener('mouseup', function() {
        this.style.transform = 'scale(1)';
    });
    
    btn.addEventListener('mouseleave', function() {
        this.style.transform = 'scale(1)';
    });
});

// تحسين تجربة الألوان
document.querySelectorAll('input[name="color"]').forEach(radio => {
    radio.addEventListener('change', function() {
        // تحديث خلفية الصورة الرمزية
        const avatarImg = document.querySelector('.avatar-img');
        if (avatarImg && !avatarImg.querySelector('img')) {
            avatarImg.style.background = this.value;
        }
        
        // تحديث تدرج اللون في العنوان
        const title = document.querySelector('.profile-title');
        if (title) {
            title.style.background = `linear-gradient(90deg, ${this.value}, var(--secondary), ${this.value})`;
        }
    });
});

// تهيئة نهائية عند تحميل الصفحة
(function init() {
    console.log('صفحة الملف الشخصي جاهزة');
    
    // إخفاء اللودنغ
    setTimeout(() => {
        const preloader = document.getElementById('profile-preloader');
        if (preloader) {
            preloader.style.display = 'none';
        }
    }, 100);
    
    // تحديث العداد الأولي
    const nameInput = document.getElementById('nameInput');
    const bioInput = document.getElementById('bioInput');
    const nameCount = document.getElementById('nameCount');
    const bioCount = document.getElementById('bioCount');
    
    if (nameInput && nameCount) {
        nameCount.textContent = nameInput.value.length;
    }
    
    if (bioInput && bioCount) {
        bioCount.textContent = bioInput.value.length;
    }
    
    // تحديث معاينة اللون
    updateColorPreview();
})();

// رسالة ودية عند إغلاق الصفحة
window.addEventListener('unload', function() {
    console.log('شكراً لزيارة صفحة الملف الشخصي!');
});
</script>
</body>
</html>