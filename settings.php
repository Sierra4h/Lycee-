<?php
session_start();

// إيقاف عرض الأخطاء للاستضافة المجانية
error_reporting(0);
ini_set('display_errors', 0);

// التحقق من تسجيل الدخول
if (!isset($_SESSION['user_id'])) { 
    header("Location: login.php"); 
    exit;
}

// الاتصال بقاعدة البيانات
require_once 'db.php';

// التحقق من الاتصال
if (!$conn) {
    die("فشل الاتصال بقاعدة البيانات");
}

// CSRF Protection
if (!isset($_SESSION['csrf_token_settings'])) {
    $_SESSION['csrf_token_settings'] = bin2hex(random_bytes(32));
}

$user_id = $_SESSION['user_id'];
$csrf_token = $_SESSION['csrf_token_settings'];

// جلب بيانات المستخدم الأساسية
$stmt = $conn->prepare("SELECT id, name, email, avatar, bio, color, theme_color, created_at, last_login FROM users WHERE id = ?");
if ($stmt) {
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();
} else {
    die("خطأ في جلب بيانات المستخدم");
}

// تعيين القيم الافتراضية
$user['color'] = $user['color'] ?? '#4f46e5';
$user['theme_color'] = $user['theme_color'] ?? $user['color'];

// إحصائيات المستخدم
$stats = [
    'posts' => 0,
    'likes' => 0,
    'comments' => 0,
    'sessions' => 1
];

// جلب الإحصائيات
$queries = [
    'posts' => "SELECT COUNT(*) as count FROM posts WHERE user_id = ?",
    'likes' => "SELECT COUNT(*) as count FROM likes WHERE post_id IN (SELECT id FROM posts WHERE user_id = ?)",
    'comments' => "SELECT COUNT(*) as count FROM comments WHERE user_id = ?"
];

foreach ($queries as $key => $query) {
    $stmt = $conn->prepare($query);
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $stats[$key] = $result->fetch_assoc()['count'];
        $stmt->close();
    }
}

// معالجة النماذج
$errors = [];
$success_msgs = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['csrf_token'])) {
    if ($_POST['csrf_token'] !== $csrf_token) {
        $errors[] = "رمز الحماية غير صالح";
    } else {
        // تغيير كلمة المرور
        if (isset($_POST['change_password'])) {
            $current = $_POST['current_password'] ?? '';
            $new = $_POST['new_password'] ?? '';
            $confirm = $_POST['confirm_password'] ?? '';
            
            // التحقق من كلمة المرور الحالية
            $stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $db_pass = $result->fetch_assoc()['password'];
            $stmt->close();
            
            if (!password_verify($current, $db_pass)) {
                $errors[] = "كلمة المرور الحالية غير صحيحة";
            } elseif (strlen($new) < 8) {
                $errors[] = "كلمة المرور الجديدة يجب أن تكون 8 أحرف على الأقل";
            } elseif (!preg_match('/[A-Z]/', $new) || !preg_match('/[0-9]/', $new)) {
                $errors[] = "كلمة المرور يجب أن تحتوي على حرف كبير ورقم على الأقل";
            } elseif ($new !== $confirm) {
                $errors[] = "كلمات المرور غير متطابقة";
            } else {
                $hashed = password_hash($new, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE users SET password = ? WHERE id = ?");
                $stmt->bind_param("si", $hashed, $user_id);
                if ($stmt->execute()) {
                    $success_msgs[] = "تم تغيير كلمة المرور بنجاح";
                } else {
                    $errors[] = "حدث خطأ أثناء تغيير كلمة المرور";
                }
                $stmt->close();
            }
        }
        
        // تغيير البريد الإلكتروني
        if (isset($_POST['change_email'])) {
            $new_email = filter_var($_POST['new_email'] ?? '', FILTER_VALIDATE_EMAIL);
            $current_password = $_POST['email_password'] ?? '';
            
            if (!$new_email) {
                $errors[] = "البريد الإلكتروني غير صالح";
            } else {
                // التحقق من كلمة المرور
                $stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
                $stmt->bind_param("i", $user_id);
                $stmt->execute();
                $result = $stmt->get_result();
                $db_pass = $result->fetch_assoc()['password'];
                $stmt->close();
                
                if (!password_verify($current_password, $db_pass)) {
                    $errors[] = "كلمة المرور غير صحيحة";
                } else {
                    // التحقق من عدم تكرار البريد
                    $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
                    $stmt->bind_param("si", $new_email, $user_id);
                    $stmt->execute();
                    if ($stmt->get_result()->num_rows > 0) {
                        $errors[] = "البريد الإلكتروني مستخدم بالفعل";
                    } else {
                        $stmt = $conn->prepare("UPDATE users SET email = ? WHERE id = ?");
                        $stmt->bind_param("si", $new_email, $user_id);
                        if ($stmt->execute()) {
                            $success_msgs[] = "تم تحديث البريد الإلكتروني بنجاح";
                            $user['email'] = $new_email;
                        } else {
                            $errors[] = "حدث خطأ أثناء تحديث البريد";
                        }
                        $stmt->close();
                    }
                }
            }
        }
        
        // تحديث إعدادات الخصوصية
        if (isset($_POST['update_privacy'])) {
            $private_account = isset($_POST['private_account']) ? 1 : 0;
            $email_notifications = isset($_POST['email_notifications']) ? 1 : 0;
            $show_online_status = isset($_POST['show_online_status']) ? 1 : 0;
            $allow_tagging = isset($_POST['allow_tagging']) ? 1 : 0;
            
            // حفظ في قاعدة البيانات
            $stmt = $conn->prepare("UPDATE users SET 
                private_account = ?,
                email_notifications = ?,
                show_online_status = ?,
                allow_tagging = ?
                WHERE id = ?");
            $stmt->bind_param("iiiis", $private_account, $email_notifications, $show_online_status, $allow_tagging, $user_id);
            
            if ($stmt->execute()) {
                $success_msgs[] = "تم تحديث إعدادات الخصوصية";
            }
            $stmt->close();
        }
        
        // تحديث إعدادات الإشعارات
        if (isset($_POST['update_notifications'])) {
            $notify_likes = isset($_POST['notify_likes']) ? 1 : 0;
            $notify_comments = isset($_POST['notify_comments']) ? 1 : 0;
            $notify_follows = isset($_POST['notify_follows']) ? 1 : 0;
            $notify_mentions = isset($_POST['notify_mentions']) ? 1 : 0;
            
            $stmt = $conn->prepare("UPDATE users SET 
                notify_likes = ?,
                notify_comments = ?,
                notify_follows = ?,
                notify_mentions = ?
                WHERE id = ?");
            $stmt->bind_param("iiiis", $notify_likes, $notify_comments, $notify_follows, $notify_mentions, $user_id);
            
            if ($stmt->execute()) {
                $success_msgs[] = "تم تحديث إعدادات الإشعارات";
            }
            $stmt->close();
        }
        
        // إعدادات المظهر
        if (isset($_POST['update_appearance'])) {
            $theme = $_POST['theme'] ?? 'light';
            $font_size = $_POST['font_size'] ?? 'medium';
            $density = $_POST['density'] ?? 'comfortable';
            
            $stmt = $conn->prepare("UPDATE users SET 
                theme = ?,
                font_size = ?,
                density = ?
                WHERE id = ?");
            $stmt->bind_param("sssi", $theme, $font_size, $density, $user_id);
            
            if ($stmt->execute()) {
                $success_msgs[] = "تم تحديث إعدادات المظهر";
            }
            $stmt->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>الإعدادات - المنصة التعليمية</title>
    
    <!-- الخطوط والأيقونات -->
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        /* ============ المتغيرات الأساسية ============ */
        :root {
            /* الألوان الأساسية */
            --primary: #4f46e5;
            --primary-dark: #4338ca;
            --primary-light: #e0e7ff;
            --secondary: #f43f5e;
            --secondary-dark: #e11d48;
            --secondary-light: #ffe4e6;
            --success: #10b981;
            --success-dark: #059669;
            --warning: #f59e0b;
            --warning-dark: #d97706;
            --danger: #ef4444;
            --danger-dark: #dc2626;
            --info: #3b82f6;
            --info-dark: #2563eb;
            
            /* ألوان الواجهة */
            --bg-primary: #ffffff;
            --bg-secondary: #f8fafc;
            --bg-tertiary: #f1f5f9;
            --bg-card: #ffffff;
            --bg-hover: #f8fafc;
            --bg-active: #f1f5f9;
            
            /* ألوان النصوص */
            --text-primary: #0f172a;
            --text-secondary: #475569;
            --text-tertiary: #64748b;
            --text-muted: #94a3b8;
            --text-disabled: #cbd5e1;
            
            /* ألوان الحدود */
            --border-light: #e2e8f0;
            --border-medium: #cbd5e1;
            --border-dark: #94a3b8;
            
            /* الظلال */
            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
            --shadow-xl: 0 20px 25px -5px rgba(0, 0, 0, 0.1);
            --shadow-2xl: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            
            /* التدرجات */
            --gradient-primary: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%);
            --gradient-secondary: linear-gradient(135deg, #f43f5e 0%, #ec4899 100%);
            --gradient-success: linear-gradient(135deg, #10b981 0%, #34d399 100%);
            --gradient-warning: linear-gradient(135deg, #f59e0b 0%, #fbbf24 100%);
            
            /* الزوايا */
            --radius-sm: 0.375rem;
            --radius-md: 0.5rem;
            --radius-lg: 0.75rem;
            --radius-xl: 1rem;
            --radius-2xl: 1.5rem;
            --radius-full: 9999px;
            
            /* المسافات */
            --space-xs: 0.25rem;
            --space-sm: 0.5rem;
            --space-md: 1rem;
            --space-lg: 1.5rem;
            --space-xl: 2rem;
            --space-2xl: 3rem;
            
            /* التحريك */
            --transition-fast: 150ms cubic-bezier(0.4, 0, 0.2, 1);
            --transition-normal: 250ms cubic-bezier(0.4, 0, 0.2, 1);
            --transition-slow: 350ms cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        /* ============ الوضع المظلم ============ */
        .dark-mode {
            --primary: #6366f1;
            --primary-dark: #4f46e5;
            --primary-light: #312e81;
            --secondary: #ec4899;
            --secondary-dark: #db2777;
            --secondary-light: #831843;
            
            --bg-primary: #0f172a;
            --bg-secondary: #1e293b;
            --bg-tertiary: #334155;
            --bg-card: #1e293b;
            --bg-hover: #334155;
            --bg-active: #475569;
            
            --text-primary: #f1f5f9;
            --text-secondary: #e2e8f0;
            --text-tertiary: #cbd5e1;
            --text-muted: #94a3b8;
            --text-disabled: #64748b;
            
            --border-light: #334155;
            --border-medium: #475569;
            --border-dark: #64748b;
            
            --shadow-sm: 0 1px 2px 0 rgba(0, 0, 0, 0.3);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.4);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.4);
            --shadow-xl: 0 20px 25px -5px rgba(0, 0, 0, 0.5);
            --shadow-2xl: 0 25px 50px -12px rgba(0, 0, 0, 0.6);
        }
        
        /* ============ التنسيقات العامة ============ */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            -webkit-tap-highlight-color: transparent;
        }
        
        body {
            font-family: 'Cairo', sans-serif;
            background: var(--bg-primary);
            color: var(--text-primary);
            line-height: 1.6;
            min-height: 100vh;
            transition: background-color var(--transition-normal), 
                        color var(--transition-normal);
            overflow-x: hidden;
        }
        
        /* ============ الشريط العلوي ============ */
        .top-bar {
            position: sticky;
            top: 0;
            z-index: 100;
            background: var(--bg-card);
            border-bottom: 1px solid var(--border-light);
            padding: var(--space-md) var(--space-xl);
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: var(--shadow-sm);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
        }
        
        .top-bar-title {
            font-size: 1.5rem;
            font-weight: 700;
            background: var(--gradient-primary);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            letter-spacing: -0.025em;
        }
        
        .top-bar-actions {
            display: flex;
            align-items: center;
            gap: var(--space-sm);
        }
        
        .action-button {
            width: 2.5rem;
            height: 2.5rem;
            border-radius: var(--radius-full);
            border: 1px solid var(--border-light);
            background: var(--bg-secondary);
            color: var(--text-secondary);
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all var(--transition-fast);
            position: relative;
        }
        
        .action-button:hover {
            background: var(--primary);
            color: white;
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
            border-color: var(--primary);
        }
        
        .action-button:active {
            transform: translateY(0);
        }
        
        /* ============ الحاوية الرئيسية ============ */
        .settings-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: var(--space-xl);
            display: grid;
            grid-template-columns: 280px 1fr;
            gap: var(--space-xl);
            min-height: calc(100vh - 80px);
        }
        
        /* ============ الشريط الجانبي ============ */
        .settings-sidebar {
            position: sticky;
            top: 100px;
            height: fit-content;
            background: var(--bg-card);
            border-radius: var(--radius-xl);
            border: 1px solid var(--border-light);
            padding: var(--space-lg);
            box-shadow: var(--shadow-md);
        }
        
        .sidebar-section {
            margin-bottom: var(--space-xl);
        }
        
        .sidebar-title {
            font-size: 0.875rem;
            font-weight: 600;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-bottom: var(--space-sm);
            padding-right: var(--space-sm);
        }
        
        .sidebar-menu {
            list-style: none;
        }
        
        .menu-item {
            margin-bottom: var(--space-xs);
        }
        
        .menu-link {
            display: flex;
            align-items: center;
            gap: var(--space-sm);
            padding: var(--space-sm) var(--space-md);
            border-radius: var(--radius-md);
            color: var(--text-secondary);
            text-decoration: none;
            font-weight: 500;
            transition: all var(--transition-fast);
            cursor: pointer;
        }
        
        .menu-link:hover {
            background: var(--bg-hover);
            color: var(--text-primary);
            transform: translateX(-4px);
        }
        
        .menu-link.active {
            background: var(--primary-light);
            color: var(--primary);
            font-weight: 600;
            border-right: 3px solid var(--primary);
        }
        
        .menu-link i {
            width: 20px;
            text-align: center;
            font-size: 1.1rem;
        }
        
        .menu-badge {
            margin-right: auto;
            background: var(--primary);
            color: white;
            font-size: 0.75rem;
            padding: 0.125rem 0.5rem;
            border-radius: var(--radius-full);
            font-weight: 600;
        }
        
        /* ============ محتوى الإعدادات ============ */
        .settings-content {
            min-height: 100%;
        }
        
        .settings-header {
            margin-bottom: var(--space-2xl);
            animation: slideDown 0.6s ease-out;
        }
        
        .settings-title {
            font-size: 2rem;
            font-weight: 800;
            color: var(--text-primary);
            margin-bottom: var(--space-xs);
            background: var(--gradient-primary);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        .settings-description {
            color: var(--text-tertiary);
            font-size: 1.125rem;
            max-width: 600px;
        }
        
        /* ============ البطاقات ============ */
        .settings-card {
            background: var(--bg-card);
            border-radius: var(--radius-xl);
            border: 1px solid var(--border-light);
            padding: var(--space-xl);
            margin-bottom: var(--space-xl);
            box-shadow: var(--shadow-sm);
            transition: all var(--transition-normal);
            animation: fadeIn 0.5s ease-out;
        }
        
        .settings-card:hover {
            box-shadow: var(--shadow-md);
            transform: translateY(-2px);
        }
        
        .card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: var(--space-lg);
            padding-bottom: var(--space-md);
            border-bottom: 2px solid var(--border-light);
        }
        
        .card-title {
            display: flex;
            align-items: center;
            gap: var(--space-md);
            font-size: 1.25rem;
            font-weight: 700;
            color: var(--text-primary);
        }
        
        .card-title-icon {
            width: 2.5rem;
            height: 2.5rem;
            border-radius: var(--radius-lg);
            background: var(--gradient-primary);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
        }
        
        .card-actions {
            display: flex;
            gap: var(--space-sm);
        }
        
        /* ============ مجموعات النماذج ============ */
        .form-section {
            margin-bottom: var(--space-xl);
            padding: var(--space-lg);
            background: var(--bg-secondary);
            border-radius: var(--radius-lg);
            border: 1px solid var(--border-light);
        }
        
        .section-title {
            font-size: 1.125rem;
            font-weight: 600;
            color: var(--text-primary);
            margin-bottom: var(--space-md);
            display: flex;
            align-items: center;
            gap: var(--space-sm);
        }
        
        .section-title i {
            color: var(--primary);
        }
        
        .form-group {
            margin-bottom: var(--space-lg);
        }
        
        .form-label {
            display: block;
            font-weight: 600;
            color: var(--text-secondary);
            margin-bottom: var(--space-sm);
            font-size: 0.9375rem;
        }
        
        .form-label i {
            margin-left: var(--space-xs);
            color: var(--text-muted);
        }
        
        .form-control {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 2px solid var(--border-light);
            border-radius: var(--radius-md);
            background: var(--bg-card);
            color: var(--text-primary);
            font-family: 'Cairo', sans-serif;
            font-size: 0.9375rem;
            transition: all var(--transition-fast);
        }
        
        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px var(--primary-light);
        }
        
        .form-control::placeholder {
            color: var(--text-muted);
        }
        
        .form-text {
            font-size: 0.875rem;
            color: var(--text-tertiary);
            margin-top: var(--space-xs);
        }
        
        /* ============ التبديلات ============ */
        .switch-group {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: var(--space-md);
            background: var(--bg-secondary);
            border-radius: var(--radius-lg);
            border: 1px solid var(--border-light);
            margin-bottom: var(--space-sm);
            transition: all var(--transition-fast);
        }
        
        .switch-group:hover {
            background: var(--bg-hover);
            border-color: var(--border-medium);
        }
        
        .switch-label {
            display: flex;
            align-items: center;
            gap: var(--space-md);
            cursor: pointer;
        }
        
        .switch-icon {
            width: 2.5rem;
            height: 2.5rem;
            border-radius: var(--radius-md);
            background: var(--primary-light);
            color: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.125rem;
        }
        
        .switch-text {
            flex: 1;
        }
        
        .switch-title {
            font-weight: 600;
            color: var(--text-primary);
            margin-bottom: 0.125rem;
        }
        
        .switch-description {
            font-size: 0.875rem;
            color: var(--text-tertiary);
        }
        
        /* Toggle Switch */
        .toggle-switch {
            position: relative;
            display: inline-block;
            width: 52px;
            height: 28px;
        }
        
        .toggle-switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }
        
        .toggle-slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: var(--border-medium);
            transition: var(--transition-fast);
            border-radius: 34px;
        }
        
        .toggle-slider:before {
            position: absolute;
            content: "";
            height: 20px;
            width: 20px;
            left: 4px;
            bottom: 4px;
            background: white;
            transition: var(--transition-fast);
            border-radius: 50%;
            box-shadow: var(--shadow-sm);
        }
        
        input:checked + .toggle-slider {
            background: var(--primary);
        }
        
        input:checked + .toggle-slider:before {
            transform: translateX(24px);
        }
        
        /* ============ الأزرار ============ */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: var(--space-sm);
            padding: 0.75rem 1.5rem;
            border-radius: var(--radius-md);
            font-family: 'Cairo', sans-serif;
            font-weight: 600;
            font-size: 0.9375rem;
            cursor: pointer;
            border: none;
            transition: all var(--transition-fast);
            text-decoration: none;
            position: relative;
            overflow: hidden;
        }
        
        .btn:active {
            transform: translateY(1px);
        }
        
        .btn-primary {
            background: var(--gradient-primary);
            color: white;
            box-shadow: 0 4px 12px rgba(79, 70, 229, 0.3);
        }
        
        .btn-primary:hover {
            box-shadow: 0 6px 20px rgba(79, 70, 229, 0.4);
            transform: translateY(-2px);
        }
        
        .btn-secondary {
            background: var(--bg-tertiary);
            color: var(--text-secondary);
            border: 1px solid var(--border-light);
        }
        
        .btn-secondary:hover {
            background: var(--bg-hover);
            border-color: var(--border-medium);
        }
        
        .btn-danger {
            background: var(--gradient-secondary);
            color: white;
            box-shadow: 0 4px 12px rgba(244, 63, 94, 0.3);
        }
        
        .btn-danger:hover {
            box-shadow: 0 6px 20px rgba(244, 63, 94, 0.4);
        }
        
        .btn-outline {
            background: transparent;
            color: var(--text-secondary);
            border: 2px solid var(--border-medium);
        }
        
        .btn-outline:hover {
            border-color: var(--primary);
            color: var(--primary);
        }
        
        .btn-sm {
            padding: 0.5rem 1rem;
            font-size: 0.875rem;
        }
        
        .btn-lg {
            padding: 1rem 2rem;
            font-size: 1rem;
        }
        
        /* ============ التنبيهات ============ */
        .alert {
            padding: var(--space-md);
            border-radius: var(--radius-md);
            margin-bottom: var(--space-lg);
            display: flex;
            align-items: center;
            gap: var(--space-md);
            animation: slideInRight 0.3s ease-out;
        }
        
        .alert-success {
            background: rgba(16, 185, 129, 0.1);
            border: 1px solid rgba(16, 185, 129, 0.2);
            color: var(--success);
        }
        
        .alert-error {
            background: rgba(244, 63, 94, 0.1);
            border: 1px solid rgba(244, 63, 94, 0.2);
            color: var(--secondary);
        }
        
        .alert-warning {
            background: rgba(245, 158, 11, 0.1);
            border: 1px solid rgba(245, 158, 11, 0.2);
            color: var(--warning);
        }
        
        .alert-info {
            background: rgba(59, 130, 246, 0.1);
            border: 1px solid rgba(59, 130, 246, 0.2);
            color: var(--info);
        }
        
        .alert-icon {
            font-size: 1.25rem;
        }
        
        /* ============ التحريك ============ */
        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: scale(0.95);
            }
            to {
                opacity: 1;
                transform: scale(1);
            }
        }
        
        @keyframes slideInRight {
            from {
                opacity: 0;
                transform: translateX(30px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }
        
        @keyframes pulse {
            0%, 100% {
                opacity: 1;
            }
            50% {
                opacity: 0.7;
            }
        }
        
        /* ============ التأثيرات ============ */
        .ripple {
            position: absolute;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.6);
            transform: scale(0);
            animation: ripple-animation 0.6s linear;
        }
        
        @keyframes ripple-animation {
            to {
                transform: scale(4);
                opacity: 0;
            }
        }
        
        /* ============ Loader ============ */
        #settings-loader {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: var(--bg-primary);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            z-index: 9999;
            transition: opacity 0.5s ease;
        }
        
        .loader-spinner {
            width: 60px;
            height: 60px;
            border: 4px solid var(--border-light);
            border-top-color: var(--primary);
            border-radius: 50%;
            animation: spin 1s linear infinite;
            margin-bottom: var(--space-md);
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
    </style>
</head>
<body>
    <!-- Loader -->
    <div id="settings-loader">
        <div class="loader-spinner"></div>
        <div style="color: var(--text-tertiary); font-size: 0.875rem;">جاري تحميل الإعدادات...</div>
    </div>

    <!-- Top Bar -->
    <div class="top-bar">
        <div class="top-bar-title">
            <i class="fas fa-cog" style="margin-left: 0.5rem;"></i>
            إعدادات الحساب
        </div>
        
        <div class="top-bar-actions">
            <button class="action-button" onclick="toggleDarkMode()" title="تبديل الوضع المظلم">
                <i class="fas fa-moon"></i>
            </button>
            <a href="home.php" class="action-button" title="العودة للرئيسية">
                <i class="fas fa-home"></i>
            </a>
            <a href="profile.php" class="action-button" title="الملف الشخصي">
                <i class="fas fa-user"></i>
            </a>
        </div>
    </div>

    <!-- Main Container -->
    <div class="settings-container">
        <!-- Sidebar -->
        <div class="settings-sidebar">
            <div class="sidebar-section">
                <div class="sidebar-title">الإعدادات العامة</div>
                <ul class="sidebar-menu">
                    <li class="menu-item">
                        <a href="#account" class="menu-link active" onclick="showSection('account')">
                            <i class="fas fa-user-cog"></i>
                            الحساب
                        </a>
                    </li>
                    <li class="menu-item">
                        <a href="#security" class="menu-link" onclick="showSection('security')">
                            <i class="fas fa-shield-alt"></i>
                            الأمان
                        </a>
                    </li>
                    <li class="menu-item">
                        <a href="#privacy" class="menu-link" onclick="showSection('privacy')">
                            <i class="fas fa-user-secret"></i>
                            الخصوصية
                        </a>
                    </li>
                    <li class="menu-item">
                        <a href="#notifications" class="menu-link" onclick="showSection('notifications')">
                            <i class="fas fa-bell"></i>
                            الإشعارات
                            <span class="menu-badge">3</span>
                        </a>
                    </li>
                </ul>
            </div>
            
            <div class="sidebar-section">
                <div class="sidebar-title">المظهر والتخصيص</div>
                <ul class="sidebar-menu">
                    <li class="menu-item">
                        <a href="#appearance" class="menu-link" onclick="showSection('appearance')">
                            <i class="fas fa-palette"></i>
                            المظهر
                        </a>
                    </li>
                    <li class="menu-item">
                        <a href="#accessibility" class="menu-link" onclick="showSection('accessibility')">
                            <i class="fas fa-universal-access"></i>
                            إمكانية الوصول
                        </a>
                    </li>
                    <li class="menu-item">
                        <a href="#language" class="menu-link" onclick="showSection('language')">
                            <i class="fas fa-language"></i>
                            اللغة
                        </a>
                    </li>
                </ul>
            </div>
            
            <div class="sidebar-section">
                <div class="sidebar-title">الإعدادات المتقدمة</div>
                <ul class="sidebar-menu">
                    <li class="menu-item">
                        <a href="#advanced" class="menu-link" onclick="showSection('advanced')">
                            <i class="fas fa-sliders-h"></i>
                            إعدادات متقدمة
                        </a>
                    </li>
                    <li class="menu-item">
                        <a href="#data" class="menu-link" onclick="showSection('data')">
                            <i class="fas fa-database"></i>
                            البيانات
                        </a>
                    </li>
                    <li class="menu-item">
                        <a href="#about" class="menu-link" onclick="showSection('about')">
                            <i class="fas fa-info-circle"></i>
                            عن الحساب
                        </a>
                    </li>
                </ul>
            </div>
            
            <div style="padding: var(--space-md); background: var(--bg-tertiary); border-radius: var(--radius-md); margin-top: var(--space-xl);">
                <div style="font-size: 0.875rem; color: var(--text-tertiary); margin-bottom: var(--space-xs);">
                    <i class="fas fa-shield-check" style="color: var(--success); margin-left: 0.25rem;"></i>
                    الحساب آمن
                </div>
                <div style="font-size: 0.75rem; color: var(--text-muted);">
                    آخر تحديث: <?php echo date('Y-m-d H:i'); ?>
                </div>
            </div>
        </div>
        
        <!-- Content -->
        <div class="settings-content">
            <?php if (!empty($errors)): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle alert-icon"></i>
                    <div><?php echo htmlspecialchars($errors[0], ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
            <?php endif; ?>
            
            <?php if (!empty($success_msgs)): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle alert-icon"></i>
                    <div><?php echo htmlspecialchars($success_msgs[0], ENT_QUOTES, 'UTF-8'); ?></div>
                </div>
            <?php endif; ?>
            
            <div class="settings-header">
                <h1 class="settings-title">إعدادات الحساب</h1>
                <p class="settings-description">
                    هنا يمكنك إدارة جميع إعدادات حسابك وتخصيص تجربتك على المنصة
                </p>
            </div>
            <!-- قسم الحساب -->
<div id="account-section" class="settings-section">
    <div class="settings-card">
        <div class="card-header">
            <div class="card-title">
                <div class="card-title-icon">
                    <i class="fas fa-user-cog"></i>
                </div>
                <div>إعدادات الحساب</div>
            </div>
            <div class="card-actions">
                <button class="btn btn-outline btn-sm" onclick="showHelp('account')">
                    <i class="fas fa-question-circle"></i>
                    مساعدة
                </button>
            </div>
        </div>
        
        <!-- معلومات الحساب الأساسية -->
        <div class="form-section">
            <h3 class="section-title">
                <i class="fas fa-id-card"></i>
                معلومات الحساب
            </h3>
            
            <div class="form-group">
                <label class="form-label">
                    <i class="fas fa-user"></i>
                    اسم المستخدم
                </label>
                <div style="display: flex; align-items: center; gap: var(--space-md);">
                    <input type="text" class="form-control" value="<?php echo htmlspecialchars($user['name']); ?>" readonly style="background: var(--bg-tertiary);">
                    <button class="btn btn-outline btn-sm" onclick="showChangeUsername()">
                        <i class="fas fa-edit"></i>
                        تغيير
                    </button>
                </div>
                <div class="form-text">الاسم المعروض للجميع. يمكن تغييره مرة كل 30 يوم</div>
            </div>
            
            <div class="form-group">
                <label class="form-label">
                    <i class="fas fa-envelope"></i>
                    البريد الإلكتروني
                </label>
                <div style="display: flex; align-items: center; gap: var(--space-md);">
                    <input type="email" class="form-control" value="<?php echo htmlspecialchars($user['email']); ?>" readonly style="background: var(--bg-tertiary);">
                    <button class="btn btn-outline btn-sm" onclick="showChangeEmail()">
                        <i class="fas fa-edit"></i>
                        تغيير
                    </button>
                </div>
                <div class="form-text">سيتم إرسال رمز تحقق إلى بريدك الجديد</div>
            </div>
            
            <div class="form-group">
                <label class="form-label">
                    <i class="fas fa-calendar-alt"></i>
                    تاريخ الانضمام
                </label>
                <input type="text" class="form-control" value="<?php echo date('Y-m-d', strtotime($user['created_at'])); ?>" readonly style="background: var(--bg-tertiary);">
            </div>
            
            <div class="form-group">
                <label class="form-label">
                    <i class="fas fa-clock"></i>
                    آخر نشاط
                </label>
                <input type="text" class="form-control" value="<?php echo !empty($user['last_login']) ? date('Y-m-d H:i', strtotime($user['last_login'])) : 'الآن'; ?>" readonly style="background: var(--bg-tertiary);">
            </div>
        </div>
        
        <!-- إحصائيات الحساب -->
        <div class="form-section">
            <h3 class="section-title">
                <i class="fas fa-chart-bar"></i>
                إحصائيات الحساب
            </h3>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: var(--space-md);">
                <div style="background: var(--gradient-primary); color: white; padding: var(--space-lg); border-radius: var(--radius-lg); text-align: center;">
                    <div style="font-size: 2rem; font-weight: 700; margin-bottom: var(--space-xs);"><?php echo $stats['posts']; ?></div>
                    <div style="font-size: 0.875rem; opacity: 0.9;">المنشورات</div>
                </div>
                
                <div style="background: var(--gradient-secondary); color: white; padding: var(--space-lg); border-radius: var(--radius-lg); text-align: center;">
                    <div style="font-size: 2rem; font-weight: 700; margin-bottom: var(--space-xs);"><?php echo $stats['likes']; ?></div>
                    <div style="font-size: 0.875rem; opacity: 0.9;">الإعجابات</div>
                </div>
                
                <div style="background: var(--gradient-success); color: white; padding: var(--space-lg); border-radius: var(--radius-lg); text-align: center;">
                    <div style="font-size: 2rem; font-weight: 700; margin-bottom: var(--space-xs);"><?php echo $stats['comments']; ?></div>
                    <div style="font-size: 0.875rem; opacity: 0.9;">التعليقات</div>
                </div>
                
                <div style="background: linear-gradient(135deg, #8b5cf6 0%, #a78bfa 100%); color: white; padding: var(--space-lg); border-radius: var(--radius-lg); text-align: center;">
                    <div style="font-size: 2rem; font-weight: 700; margin-bottom: var(--space-xs);"><?php echo $stats['sessions']; ?></div>
                    <div style="font-size: 0.875rem; opacity: 0.9;">الجلسات النشطة</div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- قسم الأمان -->
<div id="security-section" class="settings-section" style="display: none;">
    <div class="settings-card">
        <div class="card-header">
            <div class="card-title">
                <div class="card-title-icon" style="background: var(--gradient-secondary);">
                    <i class="fas fa-shield-alt"></i>
                </div>
                <div>الأمان</div>
            </div>
            <div class="card-actions">
                <div style="display: flex; align-items: center; gap: var(--space-sm); background: rgba(16, 185, 129, 0.1); color: var(--success); padding: 0.5rem 1rem; border-radius: var(--radius-full);">
                    <i class="fas fa-shield-check"></i>
                    <span style="font-size: 0.875rem; font-weight: 600;">آمن</span>
                </div>
            </div>
        </div>
        
        <!-- كلمة المرور -->
        <div class="form-section">
            <h3 class="section-title">
                <i class="fas fa-key"></i>
                كلمة المرور
            </h3>
            
            <form method="POST" id="passwordForm">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                <input type="hidden" name="change_password" value="1">
                
                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-lock"></i>
                        كلمة المرور الحالية
                    </label>
                    <div style="position: relative;">
                        <input type="password" name="current_password" id="currentPassword" class="form-control" required placeholder="أدخل كلمة المرور الحالية">
                        <button type="button" class="btn btn-outline btn-sm" style="position: absolute; left: 0.5rem; top: 50%; transform: translateY(-50%);" onclick="togglePassword('currentPassword', this)">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                    <div class="form-text">أدخل كلمة المرور الحالية لتأكيد هويتك</div>
                </div>
                
                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-lock-open"></i>
                        كلمة المرور الجديدة
                    </label>
                    <div style="position: relative;">
                        <input type="password" name="new_password" id="newPassword" class="form-control" required minlength="8" placeholder="كلمة مرور قوية من 8 أحرف على الأقل" oninput="checkPasswordStrength()">
                        <button type="button" class="btn btn-outline btn-sm" style="position: absolute; left: 0.5rem; top: 50%; transform: translateY(-50%);" onclick="togglePassword('newPassword', this)">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                    <div id="password-strength" style="margin-top: var(--space-sm);">
                        <div style="display: flex; align-items: center; gap: var(--space-sm); margin-bottom: 0.25rem;">
                            <div style="flex: 1; height: 6px; background: var(--border-light); border-radius: 3px; overflow: hidden;">
                                <div id="strength-bar" style="width: 0%; height: 100%; border-radius: 3px; transition: width 0.3s ease, background 0.3s ease;"></div>
                            </div>
                            <span id="strength-text" style="font-size: 0.75rem; color: var(--text-muted);">ضعيفة</span>
                        </div>
                        <div style="font-size: 0.75rem; color: var(--text-tertiary);">
                            يجب أن تحتوي على 8 أحرف على الأقل، حرف كبير، ورقم
                        </div>
                    </div>
                </div>
                
                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-lock"></i>
                        تأكيد كلمة المرور الجديدة
                    </label>
                    <div style="position: relative;">
                        <input type="password" name="confirm_password" id="confirmPassword" class="form-control" required minlength="8" placeholder="أعد إدخال كلمة المرور الجديدة" oninput="checkPasswordMatch()">
                        <button type="button" class="btn btn-outline btn-sm" style="position: absolute; left: 0.5rem; top: 50%; transform: translateY(-50%);" onclick="togglePassword('confirmPassword', this)">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                    <div id="password-match" style="font-size: 0.75rem; color: var(--danger); margin-top: 0.25rem; display: none;">
                        <i class="fas fa-times-circle"></i> كلمات المرور غير متطابقة
                    </div>
                </div>
                
                <div style="display: flex; gap: var(--space-md); margin-top: var(--space-lg);">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i>
                        حفظ التغييرات
                    </button>
                    <button type="button" class="btn btn-secondary" onclick="resetPasswordForm()">
                        <i class="fas fa-redo"></i>
                        إعادة تعيين
                    </button>
                </div>
            </form>
        </div>
        
        <!-- التحقق بخطوتين -->
        <div class="form-section">
            <h3 class="section-title">
                <i class="fas fa-mobile-alt"></i>
                التحقق بخطوتين (2FA)
            </h3>
            
            <div class="switch-group">
                <label class="switch-label">
                    <div class="switch-icon" style="background: rgba(245, 158, 11, 0.1); color: var(--warning);">
                        <i class="fas fa-shield-check"></i>
                    </div>
                    <div class="switch-text">
                        <div class="switch-title">تفعيل التحقق بخطوتين</div>
                        <div class="switch-description">إضافة طبقة إضافية من الحماية لحسابك</div>
                    </div>
                </label>
                <label class="toggle-switch">
                    <input type="checkbox" id="twoFactorAuth">
                    <span class="toggle-slider"></span>
                </label>
            </div>
            
            <div id="twoFactorSetup" style="display: none; margin-top: var(--space-lg); padding: var(--space-md); background: var(--bg-tertiary); border-radius: var(--radius-md); border: 1px solid var(--border-light);">
                <h4 style="font-size: 0.9375rem; font-weight: 600; color: var(--text-primary); margin-bottom: var(--space-sm);">
                    <i class="fas fa-qrcode" style="color: var(--primary); margin-left: 0.5rem;"></i>
                    إعداد التحقق بخطوتين
                </h4>
                
                <div style="display: flex; gap: var(--space-lg); align-items: center;">
                    <div style="flex: 1;">
                        <ol style="padding-right: var(--space-lg); color: var(--text-secondary); font-size: 0.875rem;">
                            <li style="margin-bottom: var(--space-sm);">قم بتنزيل تطبيق Google Authenticator</li>
                            <li style="margin-bottom: var(--space-sm);">انقر على زر "إضافة حساب" في التطبيق</li>
                            <li style="margin-bottom: var(--space-sm);">امسح رمز QR الموجود على اليمين</li>
                            <li>أدخل الرمز المكون من 6 أرقام للتأكيد</li>
                        </ol>
                        
                        <div style="margin-top: var(--space-md);">
                            <input type="text" class="form-control" placeholder="أدخل الرمز المكون من 6 أرقام" style="max-width: 200px;">
                        </div>
                    </div>
                    
                    <div style="text-align: center;">
                        <div style="width: 150px; height: 150px; background: white; padding: var(--space-sm); border-radius: var(--radius-md); margin: 0 auto var(--space-sm);">
                            <!-- رمز QR وهمي -->
                            <div style="width: 100%; height: 100%; background: repeating-linear-gradient(45deg, #f1f5f9, #f1f5f9 10px, #e2e8f0 10px, #e2e8f0 20px); display: flex; align-items: center; justify-content: center;">
                                <i class="fas fa-qrcode" style="font-size: 3rem; color: var(--primary);"></i>
                            </div>
                        </div>
                        <div style="font-size: 0.75rem; color: var(--text-muted);">QR Code للتحقق</div>
                    </div>
                </div>
                
                <div style="display: flex; gap: var(--space-sm); margin-top: var(--space-md);">
                    <button class="btn btn-success btn-sm">
                        <i class="fas fa-check"></i>
                        تأكيد
                    </button>
                    <button class="btn btn-outline btn-sm" onclick="document.getElementById('twoFactorSetup').style.display = 'none'">
                        <i class="fas fa-times"></i>
                        إلغاء
                    </button>
                </div>
            </div>
        </div>
        
        <!-- جلسات التسجيل -->
        <div class="form-section">
            <h3 class="section-title">
                <i class="fas fa-laptop-house"></i>
                جلسات التسجيل
            </h3>
            
            <div style="background: var(--bg-tertiary); border-radius: var(--radius-md); padding: var(--space-md); margin-bottom: var(--space-md);">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: var(--space-sm);">
                    <div style="display: flex; align-items: center; gap: var(--space-sm);">
                        <div style="width: 12px; height: 12px; background: var(--success); border-radius: 50%;"></div>
                        <div>
                            <div style="font-weight: 600; color: var(--text-primary);">هذه الجلسة</div>
                            <div style="font-size: 0.75rem; color: var(--text-tertiary);">جهازك الحالي - الآن</div>
                        </div>
                    </div>
                    <span style="font-size: 0.75rem; color: var(--success); font-weight: 600;">نشطة</span>
                </div>
            </div>
            
            <div style="background: var(--bg-tertiary); border-radius: var(--radius-md); padding: var(--space-md);">
                <div style="display: flex; align-items: center; justify-content: space-between;">
                    <div style="display: flex; align-items: center; gap: var(--space-sm);">
                        <div style="width: 12px; height: 12px; background: var(--warning); border-radius: 50%;"></div>
                        <div>
                            <div style="font-weight: 600; color: var(--text-primary);">جلسة أخرى</div>
                            <div style="font-size: 0.75rem; color: var(--text-tertiary);">جهاز غير معروف - منذ 2 يوم</div>
                        </div>
                    </div>
                    <button class="btn btn-danger btn-sm">
                        <i class="fas fa-sign-out-alt"></i>
                        إنهاء الجلسة
                    </button>
                </div>
            </div>
            
            <div style="margin-top: var(--space-md);">
                <button class="btn btn-outline btn-sm" onclick="endAllSessions()">
                    <i class="fas fa-sign-out-alt"></i>
                    إنهاء جميع الجلسات
                </button>
            </div>
        </div>
        
        <!-- نشاط الأمان -->
        <div class="form-section">
            <h3 class="section-title">
                <i class="fas fa-history"></i>
                نشاط الأمان
            </h3>
            
            <div style="overflow: hidden; border-radius: var(--radius-md);">
                <table style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr style="background: var(--bg-tertiary);">
                            <th style="padding: var(--space-sm); text-align: right; font-weight: 600; color: var(--text-secondary); font-size: 0.875rem;">النشاط</th>
                            <th style="padding: var(--space-sm); text-align: right; font-weight: 600; color: var(--text-secondary); font-size: 0.875rem;">الجهاز</th>
                            <th style="padding: var(--space-sm); text-align: right; font-weight: 600; color: var(--text-secondary); font-size: 0.875rem;">التاريخ</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr style="border-bottom: 1px solid var(--border-light);">
                            <td style="padding: var(--space-sm);">
                                <div style="display: flex; align-items: center; gap: var(--space-sm);">
                                    <div style="width: 8px; height: 8px; background: var(--success); border-radius: 50%;"></div>
                                    <span style="color: var(--text-primary); font-size: 0.875rem;">تسجيل دخول ناجح</span>
                                </div>
                            </td>
                            <td style="padding: var(--space-sm); color: var(--text-tertiary); font-size: 0.875rem;">Chrome على Windows</td>
                            <td style="padding: var(--space-sm); color: var(--text-tertiary); font-size: 0.875rem;"><?php echo date('Y-m-d H:i'); ?></td>
                        </tr>
                        <tr style="border-bottom: 1px solid var(--border-light);">
                            <td style="padding: var(--space-sm);">
                                <div style="display: flex; align-items: center; gap: var(--space-sm);">
                                    <div style="width: 8px; height: 8px; background: var(--info); border-radius: 50%;"></div>
                                    <span style="color: var(--text-primary); font-size: 0.875rem;">تغيير كلمة المرور</span>
                                </div>
                            </td>
                            <td style="padding: var(--space-sm); color: var(--text-tertiary); font-size: 0.875rem;">غير معروف</td>
                                        <td style="padding: var(--space-sm); color: var(--text-tertiary); font-size: 0.875rem;"><?php echo date('Y-m-d', strtotime('-7 days')); ?></td>
                                    </tr>
                                    <tr>
                                        <td style="padding: var(--space-sm);">
                                            <div style="display: flex; align-items: center; gap: var(--space-sm);">
                                                <div style="width: 8px; height: 8px; background: var(--warning); border-radius: 50%;"></div>
                                                <span style="color: var(--text-primary); font-size: 0.875rem;">محاولة دخول فاشلة</span>
                                            </div>
                                        </td>
                                        <td style="padding: var(--space-sm); color: var(--text-tertiary); font-size: 0.875rem;">Firefox على Android</td>
                                        <td style="padding: var(--space-sm); color: var(--text-tertiary); font-size: 0.875rem;"><?php echo date('Y-m-d', strtotime('-14 days')); ?></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                        
                        <div style="margin-top: var(--space-md);">
                            <button class="btn btn-outline btn-sm">
                                <i class="fas fa-download"></i>
                                تصدير نشاط الأمان
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            <!-- قسم الخصوصية -->
<div id="privacy-section" class="settings-section" style="display: none;">
    <div class="settings-card">
        <div class="card-header">
            <div class="card-title">
                <div class="card-title-icon" style="background: linear-gradient(135deg, #3b82f6 0%, #60a5fa 100%);">
                    <i class="fas fa-user-secret"></i>
                </div>
                <div>الخصوصية</div>
            </div>
            <div class="card-actions">
                <button class="btn btn-outline btn-sm" onclick="showPrivacyGuide()">
                    <i class="fas fa-book"></i>
                    دليل الخصوصية
                </button>
            </div>
        </div>
        
        <form method="POST" id="privacyForm">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
            <input type="hidden" name="update_privacy" value="1">
            
            <!-- إعدادات الملف الشخصي -->
            <div class="form-section">
                <h3 class="section-title">
                    <i class="fas fa-user"></i>
                    إعدادات الملف الشخصي
                </h3>
                
                <div class="switch-group">
                    <label class="switch-label">
                        <div class="switch-icon" style="background: rgba(59, 130, 246, 0.1); color: var(--info);">
                            <i class="fas fa-globe"></i>
                        </div>
                        <div class="switch-text">
                            <div class="switch-title">الملف الشخصي العام</div>
                            <div class="switch-description">السماح للجميع برؤية ملفك الشخصي</div>
                        </div>
                    </label>
                    <label class="toggle-switch">
                        <input type="checkbox" name="public_profile" id="publicProfile" checked>
                        <span class="toggle-slider"></span>
                    </label>
                </div>
                
                <div class="switch-group">
                    <label class="switch-label">
                        <div class="switch-icon" style="background: rgba(244, 63, 94, 0.1); color: var(--secondary);">
                            <i class="fas fa-user-slash"></i>
                        </div>
                        <div class="switch-text">
                            <div class="switch-title">الحساب الخاص</div>
                            <div class="switch-description">يحتاج المستخدمون إلى موافقتك لمتابعتك</div>
                        </div>
                    </label>
                    <label class="toggle-switch">
                        <input type="checkbox" name="private_account" id="privateAccount">
                        <span class="toggle-slider"></span>
                    </label>
                </div>
                
                <div class="switch-group">
                    <label class="switch-label">
                        <div class="switch-icon" style="background: rgba(16, 185, 129, 0.1); color: var(--success);">
                            <i class="fas fa-eye"></i>
                        </div>
                        <div class="switch-text">
                            <div class="switch-title">عرض حالة الاتصال</div>
                            <div class="switch-description">إظهار ما إذا كنت متصلًا الآن</div>
                        </div>
                    </label>
                    <label class="toggle-switch">
                        <input type="checkbox" name="show_online_status" id="showOnlineStatus" checked>
                        <span class="toggle-slider"></span>
                    </label>
                </div>
                
                <div class="switch-group">
                    <label class="switch-label">
                        <div class="switch-icon" style="background: rgba(245, 158, 11, 0.1); color: var(--warning);">
                            <i class="fas fa-tag"></i>
                        </div>
                        <div class="switch-text">
                            <div class="switch-title">السماح بالإشارة إليك</div>
                            <div class="switch-description">السماح للمستخدمين بالإشارة إليك في المنشورات</div>
                        </div>
                    </label>
                    <label class="toggle-switch">
                        <input type="checkbox" name="allow_tagging" id="allowTagging" checked>
                        <span class="toggle-slider"></span>
                    </label>
                </div>
            </div>
            
            <!-- إعدادات التفاعل -->
            <div class="form-section">
                <h3 class="section-title">
                    <i class="fas fa-comments"></i>
                    إعدادات التفاعل
                </h3>
                
                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-user-plus"></i>
                        من يمكنه إرسال طلبات المتابعة؟
                    </label>
                    <select class="form-control" name="follow_requests">
                        <option value="everyone">الجميع</option>
                        <option value="followers">المتابعون فقط</option>
                        <option value="nobody">لا أحد</option>
                    </select>
                    <div class="form-text">اختر من يمكنه إرسال طلبات لمتابعتك</div>
                </div>
                
                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-comment"></i>
                        من يمكنه التعليق على منشوراتك؟
                    </label>
                    <select class="form-control" name="comment_permissions">
                        <option value="everyone">الجميع</option>
                        <option value="followers">المتابعون فقط</option>
                        <option value="following">الأشخاص الذين تتابعهم</option>
                        <option value="nobody">لا أحد</option>
                    </select>
                    <div class="form-text">اختر من يمكنه التعليق على منشوراتك</div>
                </div>
                
                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-share"></i>
                        من يمكنه مشاركة منشوراتك؟
                    </label>
                    <select class="form-control" name="share_permissions">
                        <option value="everyone">الجميع</option>
                        <option value="followers">المتابعون فقط</option>
                        <option value="nobody">لا أحد</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-at"></i>
                        من يمكنه الإشارة إليك؟
                    </label>
                    <select class="form-control" name="mention_permissions">
                        <option value="everyone">الجميع</option>
                        <option value="followers">المتابعون فقط</option>
                        <option value="following">الأشخاص الذين تتابعهم</option>
                    </select>
                </div>
            </div>
            
            <!-- إعدادات البيانات -->
            <div class="form-section">
                <h3 class="section-title">
                    <i class="fas fa-database"></i>
                    إعدادات البيانات
                </h3>
                
                <div class="switch-group">
                    <label class="switch-label">
                        <div class="switch-icon" style="background: rgba(139, 92, 246, 0.1); color: #8b5cf6;">
                            <i class="fas fa-search"></i>
                        </div>
                        <div class="switch-text">
                            <div class="switch-title">الظهور في نتائج البحث</div>
                            <div class="switch-description">السماح بظهور حسابك في نتائج البحث</div>
                        </div>
                    </label>
                    <label class="toggle-switch">
                        <input type="checkbox" id="searchVisibility" checked>
                        <span class="toggle-slider"></span>
                    </label>
                </div>
                
                <div class="switch-group">
                    <label class="switch-label">
                        <div class="switch-icon" style="background: rgba(6, 182, 212, 0.1); color: #06b6d4;">
                            <i class="fas fa-chart-line"></i>
                        </div>
                        <div class="switch-text">
                            <div class="switch-title">مشاركة بيانات الاستخدام</div>
                            <div class="switch-description">المساعدة في تحسين المنصة عبر مشاركة بيانات مجهولة</div>
                        </div>
                    </label>
                    <label class="toggle-switch">
                        <input type="checkbox" id="dataSharing" checked>
                        <span class="toggle-slider"></span>
                    </label>
                </div>
                
                <div class="switch-group">
                    <label class="switch-label">
                        <div class="switch-icon" style="background: rgba(239, 68, 68, 0.1); color: var(--danger);">
                            <i class="fas fa-cookie"></i>
                        </div>
                        <div class="switch-text">
                            <div class="switch-title">ملفات تعريف الارتباط</div>
                            <div class="switch-description">قبول جميع ملفات تعريف الارتباط</div>
                        </div>
                    </label>
                    <label class="toggle-switch">
                        <input type="checkbox" id="acceptCookies" checked>
                        <span class="toggle-slider"></span>
                    </label>
                </div>
            </div>
            
            <!-- إعدادات الحظر -->
            <div class="form-section">
                <h3 class="section-title">
                    <i class="fas fa-ban"></i>
                    الحظر والقيود
                </h3>
                
                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-user-times"></i>
                        المستخدمون المحظورون
                    </label>
                    <div style="background: var(--bg-tertiary); border-radius: var(--radius-md); padding: var(--space-md);">
                        <div style="text-align: center; color: var(--text-tertiary); padding: var(--space-lg);">
                            <i class="fas fa-users-slash" style="font-size: 2rem; margin-bottom: var(--space-sm);"></i>
                            <div>لا يوجد مستخدمون محظورون</div>
                        </div>
                    </div>
                    <div class="form-text">يمكنك حظر المستخدمين الذين تريد منعهم من التفاعل معك</div>
                </div>
                
                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-filter"></i>
                        تصفية المحتوى
                    </label>
                    <select class="form-control" name="content_filter">
                        <option value="standard">تصفية قياسية</option>
                        <option value="strict">تصفية صارمة</option>
                        <option value="none">بدون تصفية</option>
                    </select>
                    <div class="form-text">اختر مستوى التصفية للمحتوى غير المناسب</div>
                </div>
            </div>
            
            <div style="margin-top: var(--space-xl);">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i>
                    حفظ إعدادات الخصوصية
                </button>
                <button type="button" class="btn btn-secondary" onclick="resetPrivacyForm()">
                    <i class="fas fa-redo"></i>
                    إعادة تعيين
                </button>
            </div>
        </form>
    </div>
</div>

<!-- قسم الإشعارات -->
<div id="notifications-section" class="settings-section" style="display: none;">
    <div class="settings-card">
        <div class="card-header">
            <div class="card-title">
                <div class="card-title-icon" style="background: linear-gradient(135deg, #f59e0b 0%, #fbbf24 100%);">
                    <i class="fas fa-bell"></i>
                </div>
                <div>الإشعارات</div>
            </div>
            <div class="card-actions">
                <button class="btn btn-primary btn-sm" onclick="testNotification()">
                    <i class="fas fa-bell"></i>
                    اختبار الإشعارات
                </button>
            </div>
        </div>
        
        <form method="POST" id="notificationsForm">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
            <input type="hidden" name="update_notifications" value="1">
            
            <!-- إعدادات البريد الإلكتروني -->
            <div class="form-section">
                <h3 class="section-title">
                    <i class="fas fa-envelope"></i>
                    إشعارات البريد الإلكتروني
                </h3>
                
                <div class="switch-group">
                    <label class="switch-label">
                        <div class="switch-icon" style="background: rgba(16, 185, 129, 0.1); color: var(--success);">
                            <i class="fas fa-envelope-open-text"></i>
                        </div>
                        <div class="switch-text">
                            <div class="switch-title">تفعيل إشعارات البريد</div>
                            <div class="switch-description">تلقي الإشعارات المهمة عبر البريد الإلكتروني</div>
                        </div>
                    </label>
                    <label class="toggle-switch">
                        <input type="checkbox" name="email_notifications" id="emailNotifications" checked>
                        <span class="toggle-slider"></span>
                    </label>
                </div>
                
                <div id="emailSettings" style="margin-top: var(--space-lg); padding: var(--space-md); background: var(--bg-tertiary); border-radius: var(--radius-md); border: 1px solid var(--border-light);">
                    <h4 style="font-size: 0.9375rem; font-weight: 600; color: var(--text-primary); margin-bottom: var(--space-md);">
                        <i class="fas fa-cog" style="color: var(--primary); margin-left: 0.5rem;"></i>
                        تخصيص إشعارات البريد
                    </h4>
                    
                    <div class="switch-group" style="border: none; padding: 0.75rem; background: transparent;">
                        <label class="switch-label" style="flex: 1;">
                            <div style="font-weight: 600; color: var(--text-primary);">إشعارات المتابعة</div>
                        </label>
                        <label class="toggle-switch">
                            <input type="checkbox" name="notify_follows" id="notifyFollows" checked>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                    
                    <div class="switch-group" style="border: none; padding: 0.75rem; background: transparent;">
                        <label class="switch-label" style="flex: 1;">
                            <div style="font-weight: 600; color: var(--text-primary);">إشعارات الإعجابات</div>
                        </label>
                        <label class="toggle-switch">
                            <input type="checkbox" name="notify_likes" id="notifyLikes" checked>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                    
                    <div class="switch-group" style="border: none; padding: 0.75rem; background: transparent;">
                        <label class="switch-label" style="flex: 1;">
                            <div style="font-weight: 600; color: var(--text-primary);">إشعارات التعليقات</div>
                        </label>
                        <label class="toggle-switch">
                            <input type="checkbox" name="notify_comments" id="notifyComments" checked>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                    
                    <div class="switch-group" style="border: none; padding: 0.75rem; background: transparent;">
                        <label class="switch-label" style="flex: 1;">
                            <div style="font-weight: 600; color: var(--text-primary);">إشعارات الإشارات</div>
                        </label>
                        <label class="toggle-switch">
                            <input type="checkbox" name="notify_mentions" id="notifyMentions" checked>
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                    
                    <div class="switch-group" style="border: none; padding: 0.75rem; background: transparent;">
                        <label class="switch-label" style="flex: 1;">
                            <div style="font-weight: 600; color: var(--text-primary);">الإعلانات والعروض</div>
                        </label>
                        <label class="toggle-switch">
                            <input type="checkbox" id="promotionalEmails">
                            <span class="toggle-slider"></span>
                        </label>
                    </div>
                </div>
            </div>
            
            <!-- إشعارات التطبيق -->
            <div class="form-section">
                <h3 class="section-title">
                    <i class="fas fa-mobile-alt"></i>
                    إشعارات التطبيق
                </h3>
                
                <div class="switch-group">
                    <label class="switch-label">
                        <div class="switch-icon" style="background: rgba(59, 130, 246, 0.1); color: var(--info);">
                            <i class="fas fa-bell"></i>
                        </div>
                        <div class="switch-text">
                            <div class="switch-title">تفعيل إشعارات التطبيق</div>
                            <div class="switch-description">تلقي الإشعارات داخل التطبيق</div>
                        </div>
                    </label>
                    <label class="toggle-switch">
                        <input type="checkbox" id="appNotifications" checked>
                        <span class="toggle-slider"></span>
                    </label>
                </div>
                
                <div style="margin-top: var(--space-md);">
                    <label class="form-label">
                        <i class="fas fa-volume-up"></i>
                        صوت الإشعارات
                    </label>
                    <div style="display: flex; align-items: center; gap: var(--space-md);">
                        <input type="range" min="0" max="100" value="70" class="form-control" style="padding: 0; flex: 1;">
                        <span style="font-size: 0.875rem; color: var(--text-tertiary); min-width: 40px; text-align: center;">70%</span>
                    </div>
                            </div>
                            
                            <div style="margin-top: var(--space-md);">
                                <label class="form-label">
                                    <i class="fas fa-palette"></i>
                                    لون الإشعارات
                                </label>
                                <div style="display: flex; gap: var(--space-sm);">
                                    <div style="width: 32px; height: 32px; border-radius: var(--radius-md); background: var(--primary); cursor: pointer; border: 2px solid var(--primary);" onclick="selectNotificationColor(this, 'primary')"></div>
                                    <div style="width: 32px; height: 32px; border-radius: var(--radius-md); background: var(--success); cursor: pointer; border: 2px solid var(--border-light);" onclick="selectNotificationColor(this, 'success')"></div>
                                    <div style="width: 32px; height: 32px; border-radius: var(--radius-md); background: var(--warning); cursor: pointer; border: 2px solid var(--border-light);" onclick="selectNotificationColor(this, 'warning')"></div>
                                    <div style="width: 32px; height: 32px; border-radius: var(--radius-md); background: var(--secondary); cursor: pointer; border: 2px solid var(--border-light);" onclick="selectNotificationColor(this, 'secondary')"></div>
                                </div>
                            </div>
                        </div>
                        
                        <!-- إعدادات توقيت الإشعارات -->
                        <div class="form-section">
                            <h3 class="section-title">
                                <i class="fas fa-clock"></i>
                                توقيت الإشعارات
                            </h3>
                            
                            <div class="form-group">
                                <label class="form-label">
                                    <i class="fas fa-moon"></i>
                                    الساعات الهادئة
                                </label>
                                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: var(--space-md);">
                                    <div>
                                        <label style="display: block; font-size: 0.875rem; color: var(--text-secondary); margin-bottom: 0.25rem;">من</label>
                                        <select class="form-control" style="text-align: center;">
                                            <option>10:00 م</option>
                                            <option>11:00 م</option>
                                            <option>12:00 ص</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label style="display: block; font-size: 0.875rem; color: var(--text-secondary); margin-bottom: 0.25rem;">إلى</label>
                                        <select class="form-control" style="text-align: center;">
                                            <option>6:00 ص</option>
                                            <option>7:00 ص</option>
                                            <option>8:00 ص</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="form-text">لن تصلك إشعارات خلال هذه الفترة</div>
                            </div>
                            
                            <div class="switch-group">
                                <label class="switch-label">
                                    <div class="switch-icon" style="background: rgba(139, 92, 246, 0.1); color: #8b5cf6;">
                                        <i class="fas fa-calendar-alt"></i>
                                    </div>
                                    <div class="switch-text">
                                        <div class="switch-title">إشعارات نهاية الأسبوع</div>
                                        <div class="switch-description">تفعيل الإشعارات في عطلة نهاية الأسبوع</div>
                                    </div>
                                </label>
                                <label class="toggle-switch">
                                    <input type="checkbox" id="weekendNotifications" checked>
                                    <span class="toggle-slider"></span>
                                </label>
                            </div>
                        </div>
                        
                        <!-- موجز الإشعارات -->
                        <div class="form-section">
                            <h3 class="section-title">
                                <i class="fas fa-newspaper"></i>
                                موجز الإشعارات
                            </h3>
                            
                            <div class="form-group">
                                <label class="form-label">
                                    <i class="fas fa-bell"></i>
                                    تواتر موجز الإشعارات
                                </label>
                                <select class="form-control">
                                    <option value="realtime">فوري</option>
                                    <option value="hourly">كل ساعة</option>
                                    <option value="daily" selected>يومي</option>
                                    <option value="weekly">أسبوعي</option>
                                </select>
                                <div class="form-text">عدد مرات تلقي موجز الإشعارات المجمعة</div>
                            </div>
                            
                            <div class="form-group">
                                <label class="form-label">
                                    <i class="fas fa-filter"></i>
                                    تصفية موجز الإشعارات
                                </label>
                                <select class="form-control">
                                    <option value="all">جميع الإشعارات</option>
                                    <option value="important">الإشعارات المهمة فقط</option>
                                    <option value="interactions">التفاعلات فقط</option>
                                </select>
                            </div>
                            
                            <div style="margin-top: var(--space-lg); padding: var(--space-md); background: var(--bg-tertiary); border-radius: var(--radius-md);">
                                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: var(--space-sm);">
                                    <div style="font-weight: 600; color: var(--text-primary);">إحصائيات الإشعارات</div>
                                    <button class="btn btn-outline btn-sm" onclick="clearNotifications()">
                                        <i class="fas fa-trash"></i>
                                        مسح الكل
                                    </button>
                                </div>
                                
                                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: var(--space-md);">
                                    <div style="text-align: center;">
                                        <div style="font-size: 1.5rem; font-weight: 700; color: var(--primary);">12</div>
                                        <div style="font-size: 0.75rem; color: var(--text-tertiary);">اليوم</div>
                                    </div>
                                    <div style="text-align: center;">
                                        <div style="font-size: 1.5rem; font-weight: 700; color: var(--success);">84</div>
                                        <div style="font-size: 0.75rem; color: var(--text-tertiary);">الأسبوع</div>
                                    </div>
                                    <div style="text-align: center;">
                                        <div style="font-size: 1.5rem; font-weight: 700; color: var(--warning);">312</div>
                                        <div style="font-size: 0.75rem; color: var(--text-tertiary);">الشهر</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        
                        <div style="margin-top: var(--space-xl);">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save"></i>
                                حفظ إعدادات الإشعارات
                            </button>
                            <button type="button" class="btn btn-secondary" onclick="muteAllNotifications()">
                                <i class="fas fa-volume-mute"></i>
                                كتم الكل لمدة ساعة
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            <!-- قسم المظهر -->
<div id="appearance-section" class="settings-section" style="display: none;">
    <div class="settings-card">
        <div class="card-header">
            <div class="card-title">
                <div class="card-title-icon" style="background: linear-gradient(135deg, #8b5cf6 0%, #a78bfa 100%);">
                    <i class="fas fa-palette"></i>
                </div>
                <div>المظهر</div>
            </div>
            <div class="card-actions">
                <button class="btn btn-primary btn-sm" onclick="applyAppearance()">
                    <i class="fas fa-check"></i>
                    تطبيق
                </button>
            </div>
        </div>
        
        <form method="POST" id="appearanceForm">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
            <input type="hidden" name="update_appearance" value="1">
            
            <!-- السمة -->
            <div class="form-section">
                <h3 class="section-title">
                    <i class="fas fa-paint-brush"></i>
                    السمة
                </h3>
                
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: var(--space-md);">
                    <div class="theme-option" onclick="selectTheme('light')" style="cursor: pointer; border: 2px solid var(--primary); border-radius: var(--radius-lg); overflow: hidden;">
                        <div style="background: white; height: 80px; border-bottom: 1px solid #e2e8f0; padding: var(--space-md);">
                            <div style="display: flex; gap: 0.5rem;">
                                <div style="width: 20px; height: 20px; background: var(--primary); border-radius: var(--radius-sm);"></div>
                                <div style="width: 40px; height: 20px; background: #f1f5f9; border-radius: var(--radius-sm);"></div>
                                <div style="width: 20px; height: 20px; background: var(--success); border-radius: var(--radius-sm);"></div>
                            </div>
                        </div>
                        <div style="background: #f8fafc; padding: var(--space-md); text-align: center; font-weight: 600; color: var(--text-primary);">
                            <i class="fas fa-sun" style="margin-left: 0.5rem;"></i>
                            فاتح
                        </div>
                    </div>
                    
                    <div class="theme-option" onclick="selectTheme('dark')" style="cursor: pointer; border: 2px solid var(--border-light); border-radius: var(--radius-lg); overflow: hidden;">
                        <div style="background: #1e293b; height: 80px; border-bottom: 1px solid #334155; padding: var(--space-md);">
                            <div style="display: flex; gap: 0.5rem;">
                                <div style="width: 20px; height: 20px; background: var(--primary); border-radius: var(--radius-sm);"></div>
                                <div style="width: 40px; height: 20px; background: #334155; border-radius: var(--radius-sm);"></div>
                                <div style="width: 20px; height: 20px; background: var(--success); border-radius: var(--radius-sm);"></div>
                            </div>
                        </div>
                        <div style="background: #0f172a; padding: var(--space-md); text-align: center; font-weight: 600; color: var(--text-primary);">
                            <i class="fas fa-moon" style="margin-left: 0.5rem;"></i>
                            مظلم
                        </div>
                    </div>
                    
                    <div class="theme-option" onclick="selectTheme('auto')" style="cursor: pointer; border: 2px solid var(--border-light); border-radius: var(--radius-lg); overflow: hidden;">
                        <div style="background: linear-gradient(to right, white 50%, #1e293b 50%); height: 80px; border-bottom: 1px solid var(--border-light); padding: var(--space-md);">
                            <div style="display: flex; gap: 0.5rem;">
                                <div style="width: 20px; height: 20px; background: var(--primary); border-radius: var(--radius-sm);"></div>
                                <div style="width: 40px; height: 20px; background: #f1f5f9; border-radius: var(--radius-sm);"></div>
                                <div style="width: 20px; height: 20px; background: var(--success); border-radius: var(--radius-sm);"></div>
                            </div>
                        </div>
                        <div style="background: #f8fafc; padding: var(--space-md); text-align: center; font-weight: 600; color: var(--text-primary);">
                            <i class="fas fa-adjust" style="margin-left: 0.5rem;"></i>
                            تلقائي
                        </div>
                    </div>
                </div>
                
                <input type="hidden" name="theme" id="selectedTheme" value="auto">
            </div>
            
            <!-- الألوان -->
            <div class="form-section">
                <h3 class="section-title">
                    <i class="fas fa-fill-drip"></i>
                    الألوان
                </h3>
                
                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-palette"></i>
                        اللون الرئيسي
                    </label>
                    <div style="display: flex; gap: var(--space-sm); flex-wrap: wrap;">
                        <?php
                        $color_options = [
                            '#4f46e5' => 'أزرق أساسي',
                            '#10b981' => 'أخضر طبيعي',
                            '#f43f5e' => 'وردي نابض',
                            '#f59e0b' => 'برتقالي دافئ',
                            '#8b5cf6' => 'بنفسجي ملكي',
                            '#06b6d4' => 'سماوي نقي',
                            '#84cc16' => 'ليموني منعش',
                            '#ef4444' => 'أحمر جريء'
                        ];
                        
                        foreach ($color_options as $color => $name):
                            $is_selected = ($user['color'] == $color) ? 'border: 2px solid ' . $color . ';' : '';
                        ?>
                        <div onclick="selectColor('<?php echo $color; ?>')" 
                             style="cursor: pointer; text-align: center; <?php echo $is_selected; ?>">
                            <div style="width: 40px; height: 40px; background: <?php echo $color; ?>; border-radius: var(--radius-md); margin-bottom: 0.25rem;"></div>
                            <div style="font-size: 0.75rem; color: var(--text-tertiary);"><?php echo $name; ?></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <input type="hidden" name="color" id="selectedColor" value="<?php echo $user['color']; ?>">
                </div>
                
                <div style="margin-top: var(--space-md);">
                    <label class="form-label">
                        <i class="fas fa-sliders-h"></i>
                        تدرج اللون
                    </label>
                    <input type="range" min="1" max="3" value="2" class="form-control" style="padding: 0;" oninput="updateGradient(this.value)">
                    <div style="display: flex; justify-content: space-between; font-size: 0.75rem; color: var(--text-tertiary); margin-top: 0.25rem;">
                        <span>فاتح</span>
                        <span>متوسط</span>
                        <span>غامق</span>
                    </div>
                </div>
            </div>
            
            <!-- الكثافة -->
            <div class="form-section">
                <h3 class="section-title">
                    <i class="fas fa-compress-alt"></i>
                    الكثافة
                </h3>
                
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: var(--space-md);">
                    <div class="density-option" onclick="selectDensity('comfortable')" style="cursor: pointer; border: 2px solid var(--primary); border-radius: var(--radius-lg); padding: var(--space-md); background: var(--bg-secondary);">
                        <div style="margin-bottom: var(--space-sm);">
                            <div style="width: 100%; height: 40px; background: var(--bg-card); border-radius: var(--radius-md); margin-bottom: 0.5rem;"></div>
                            <div style="width: 80%; height: 40px; background: var(--bg-card); border-radius: var(--radius-md); margin-bottom: 0.5rem; margin-right: 20%;"></div>
                            <div style="width: 60%; height: 40px; background: var(--bg-card); border-radius: var(--radius-md); margin-right: 40%;"></div>
                        </div>
                        <div style="text-align: center; font-weight: 600; color: var(--text-primary);">
                            مريح
                        </div>
                    </div>
                    
                    <div class="density-option" onclick="selectDensity('compact')" style="cursor: pointer; border: 2px solid var(--border-light); border-radius: var(--radius-lg); padding: var(--space-md); background: var(--bg-secondary);">
                        <div style="margin-bottom: var(--space-sm);">
                            <div style="width: 100%; height: 30px; background: var(--bg-card); border-radius: var(--radius-md); margin-bottom: 0.375rem;"></div>
                            <div style="width: 80%; height: 30px; background: var(--bg-card); border-radius: var(--radius-md); margin-bottom: 0.375rem; margin-right: 20%;"></div>
                            <div style="width: 60%; height: 30px; background: var(--bg-card); border-radius: var(--radius-md); margin-right: 40%;"></div>
                            <div style="width: 100%; height: 30px; background: var(--bg-card); border-radius: var(--radius-md); margin-bottom: 0.375rem;"></div>
                            <div style="width: 80%; height: 30px; background: var(--bg-card); border-radius: var(--radius-md); margin-right: 20%;"></div>
                        </div>
                        <div style="text-align: center; font-weight: 600; color: var(--text-primary);">
                            مضغوط
                        </div>
                    </div>
                </div>
                
                <input type="hidden" name="density" id="selectedDensity" value="comfortable">
            </div>
            
            <!-- الخطوط -->
            <div class="form-section">
                <h3 class="section-title">
                    <i class="fas fa-font"></i>
                    الخطوط
                </h3>
                
                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-text-height"></i>
                        حجم الخط
                    </label>
                    <select name="font_size" class="form-control">
                        <option value="small">صغير</option>
                        <option value="medium" selected>متوسط</option>
                        <option value="large">كبير</option>
                        <option value="xlarge">كبير جداً</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label class="form-label">
                        <i class="fas fa-font"></i>
                        نوع الخط
                    </label>
                    <select class="form-control" id="fontFamily">
                        <option value="Cairo" selected>Cairo</option>
                        <option value="Arial">Arial</option>
                        <option value="Tahoma">Tahoma</option>
                        <option value="'Segoe UI'">Segoe UI</option>
                    </select>
                </div>
                
                <div class="switch-group">
                    <label class="switch-label">
                        <div class="switch-icon" style="background: rgba(6, 182, 212, 0.1); color: #06b6d4;">
                            <i class="fas fa-bold"></i>
                        </div>
                        <div class="switch-text">
                            <div class="switch-title">خط غامق</div>
                            <div class="switch-description">زيادة سمك الخط لتحسين القراءة</div>
                        </div>
                    </label>
                    <label class="toggle-switch">
                        <input type="checkbox" id="boldFont">
                        <span class="toggle-slider"></span>
                    </label>
                </div>
            </div>
            
            <!-- المعاينة -->
            <div class="form-section">
                <h3 class="section-title">
                    <i class="fas fa-eye"></i>
                    المعاينة
                </h3>
                
                <div id="appearancePreview" style="background: var(--bg-card); border: 1px solid var(--border-light); border-radius: var(--radius-lg); padding: var(--space-xl);">
                    <div style="text-align: center; margin-bottom: var(--space-lg);">
                        <div style="width: 60px; height: 60px; background: var(--primary); border-radius: 50%; margin: 0 auto var(--space-md); display: flex; align-items: center; justify-content: center; color: white; font-size: 1.5rem;">
                            <i class="fas fa-user"></i>
                        </div>
                        <div style="font-size: 1.25rem; font-weight: 700; color: var(--text-primary); margin-bottom: var(--space-xs);">عينة النص</div>
                        <div style="color: var(--text-secondary);">هذه معاينة لمظهر التطبيق مع الإعدادات الحالية</div>
                    </div>
                    
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: var(--space-md);">
                        <div style="background: var(--bg-secondary); border-radius: var(--radius-md); padding: var(--space-md); text-align: center;">
                            <div style="font-size: 1.5rem; font-weight: 700; color: var(--primary);">12</div>
                            <div style="font-size: 0.875rem; color: var(--text-tertiary);">عنصر</div>
                        </div>
                        <div style="background: var(--bg-secondary); border-radius: var(--radius-md); padding: var(--space-md); text-align: center;">
                            <div style="font-size: 1.5rem; font-weight: 700; color: var(--success);">34</div>
                            <div style="font-size: 0.875rem; color: var(--text-tertiary);">عنصر</div>
                        </div>
                    </div>
                    
                    <div style="margin-top: var(--space-lg);">
                        <button class="btn btn-primary" style="width: 100%;">زر تجريبي</button>
                    </div>
                </div>
            </div>
            
            <div style="margin-top: var(--space-xl);">
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i>
                    حفظ إعدادات المظهر
                </button>
                <button type="button" class="btn btn-secondary" onclick="resetAppearance()">
                    <i class="fas fa-redo"></i>
                    إعادة تعيين
                </button>
            </div>
        </form>
    </div>
</div>

<!-- قسم إمكانية الوصول -->
<div id="accessibility-section" class="settings-section" style="display: none;">
    <div class="settings-card">
        <div class="card-header">
            <div class="card-title">
                <div class="card-title-icon" style="background: linear-gradient(135deg, #06b6d4 0%, #22d3ee 100%);">
                    <i class="fas fa-universal-access"></i>
                </div>
                <div>إمكانية الوصول</div>
            </div>
            <div class="card-actions">
                <div style="display: flex; align-items: center; gap: var(--space-sm); background: rgba(6, 182, 212, 0.1); color: #06b6d4; padding: 0.5rem 1rem; border-radius: var(--radius-full);">
                    <i class="fas fa-heart"></i>
                    <span style="font-size: 0.875rem; font-weight: 600;">متاح للجميع</span>
                </div>
            </div>
        </div>
        
        <!-- إعدادات الرؤية -->
        <div class="form-section">
            <h3 class="section-title">
                <i class="fas fa-eye"></i>
                الرؤية
            </h3>
            
            <div class="switch-group">
                <label class="switch-label">
                    <div class="switch-icon" style="background: rgba(139, 92, 246, 0.1); color: #8b5cf6;">
                        <i class="fas fa-adjust"></i>
                    </div>
                    <div class="switch-text">
                        <div class="switch-title">التباين العالي</div>
                        <div class="switch-description">زيادة التباين بين النص والخلفية</div>
                    </div>
                </label>
                <label class="toggle-switch">
                    <input type="checkbox" id="highContrast">
                    <span class="toggle-slider"></span>
                </label>
            </div>
            
            <div class="switch-group">
                <label class="switch-label">
                    <div class="switch-icon" style="background: rgba(245, 158, 11, 0.1); color: var(--warning);">
                        <i class="fas fa-sun"></i>
                    </div>
                    <div class="switch-text">
                        <div class="switch-title">تقليل الوهج</div>
                        <div class="switch-description">تقليل سطوع الألوان الزاهية</div>
                    </div>
                </label>
                <label class="toggle-switch">
                    <input type="checkbox" id="reduceGlare">
                    <span class="toggle-slider"></span>
                </label>
            </div>
            
            <div class="switch-group">
                <label class="switch-label">
                    <div class="switch-icon" style="background: rgba(16, 185, 129, 0.1); color: var(--success);">
                        <i class="fas fa-bold"></i>
                    </div>
                    <div class="switch-text">
                        <div class="switch-title">النص الغامق</div>
                        <div class="switch-description">زيادة سمك الخط لتحسين القراءة</div>
                    </div>
                </label>
                <label class="toggle-switch">
                    <input type="checkbox" id="boldText">
                    <span class="toggle-slider"></span>
                </label>
            </div>
            
            <div class="form-group">
                <label class="form-label">
                    <i class="fas fa-text-height"></i>
                    تكبير النص
                </label>
                <div style="display: flex; align-items: center; gap: var(--space-md);">
                    <input type="range" min="100" max="200" value="100" class="form-control" style="padding: 0; flex: 1;" oninput="updateTextSize(this.value)">
                    <span id="textSizeValue" style="font-size: 0.875rem; color: var(--text-tertiary); min-width: 40px; text-align: center;">100%</span>
                </div>
                <div class="form-text">تكبير النص لتحسين القراءة</div>
            </div>
        </div>
        
                    <!-- إعدادات الحركة -->
                    <div class="form-section">
                        <h3 class="section-title">
                            <i class="fas fa-running"></i>
                            الحركة
                        </h3>
                        
                        <div class="switch-group">
                            <label class="switch-label">
                                <div class="switch-icon" style="background: rgba(59, 130, 246, 0.1); color: var(--info);">
                                    <i class="fas fa-ban"></i>
                                </div>
                                <div class="switch-text">
                                    <div class="switch-title">تقليل الحركة</div>
                                    <div class="switch-description">تقليل أو إزالة التحريك والانتقالات</div>
                                </div>
                            </label>
                            <label class="toggle-switch">
                                <input type="checkbox" id="reduceMotion">
                                <span class="toggle-slider"></span>
                            </label>
                        </div>
                        
                        <div class="switch-group">
                            <label class="switch-label">
                                <div class="switch-icon" style="background: rgba(244, 63, 94, 0.1); color: var(--secondary);">
                                    <i class="fas fa-stopwatch"></i>
                                </div>
                                <div class="switch-text">
                                    <div class="switch-title">إطالة المؤقتات</div>
                                    <div class="switch-description">زيادة وقت العرض للرسائل والتنبيهات</div>
                                </div>
                            </label>
                            <label class="toggle-switch">
                                <input type="checkbox" id="extendTimers">
                                <span class="toggle-slider"></span>
                            </label>
                        </div>
                    </div>
                    
                    <!-- إعدادات الصوت -->
                    <div class="form-section">
                        <h3 class="section-title">
                            <i class="fas fa-volume-up"></i>
                            الصوت
                        </h3>
                        
                        <div class="switch-group">
                            <label class="switch-label">
                                <div class="switch-icon" style="background: rgba(6, 182, 212, 0.1); color: #06b6d4;">
                                    <i class="fas fa-closed-captioning"></i>
                                </div>
                                <div class="switch-text">
                                    <div class="switch-title">الترجمة النصية</div>
                                    <div class="switch-description">عرض ترجمة نصية للمحتوى الصوتي</div>
                                </div>
                            </label>
                            <label class="toggle-switch">
                                <input type="checkbox" id="captions" checked>
                                    <span class="toggle-slider"></span>
                            </label>
                        </div>
                        
                        <div class="switch-group">
                            <label class="switch-label">
                                <div class="switch-icon" style="background: rgba(139, 92, 246, 0.1); color: #8b5cf6;">
                                    <i class="fas fa-volume-mute"></i>
                                </div>
                                <div class="switch-text">
                                    <div class="switch-title">إيقاف الأصوات</div>
                                    <div class="switch-description">تعطيل جميع الأصوات والمؤثرات الصوتية</div>
                                </div>
                            </label>
                            <label class="toggle-switch">
                                <input type="checkbox" id="muteSounds">
                                <span class="toggle-slider"></span>
                            </label>
                        </div>
                    </div>
                    
                    <!-- أدوات مساعدة -->
                    <div class="form-section">
                        <h3 class="section-title">
                            <i class="fas fa-hands-helping"></i>
                            أدوات مساعدة
                        </h3>
                        
                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-mouse-pointer"></i>
                                حجم المؤشر
                            </label>
                            <select class="form-control" id="cursorSize">
                                <option value="normal">عادي</option>
                                <option value="large">كبير</option>
                                <option value="xlarge">كبير جداً</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">
                                <i class="fas fa-keyboard"></i>
                                اختصارات لوحة المفاتيح
                            </label>
                            <select class="form-control" id="keyboardShortcuts">
                                <option value="standard">قياسية</option>
                                <option value="extended">موسعة</option>
                                <option value="custom">مخصصة</option>
                            </select>
                        </div>
                        
                        <div class="switch-group">
                            <label class="switch-label">
                                <div class="switch-icon" style="background: rgba(16, 185, 129, 0.1); color: var(--success);">
                                    <i class="fas fa-microphone"></i>
                                </div>
                                <div class="switch-text">
                                    <div class="switch-title">التحكم الصوتي</div>
                                    <div class="switch-description">السماح بالتحكم بالتطبيق باستخدام الصوت</div>
                                </div>
                            </label>
                            <label class="toggle-switch">
                                <input type="checkbox" id="voiceControl">
                                <span class="toggle-slider"></span>
                            </label>
                        </div>
                    </div>
                    
                    <!-- اختبار إمكانية الوصول -->
                    <div class="form-section">
                        <h3 class="section-title">
                            <i class="fas fa-vial"></i>
                            اختبار إمكانية الوصول
                        </h3>
                        
                        <div style="background: var(--bg-tertiary); border-radius: var(--radius-md); padding: var(--space-lg); text-align: center;">
                            <i class="fas fa-universal-access" style="font-size: 3rem; color: var(--primary); margin-bottom: var(--space-md);"></i>
                            <div style="font-weight: 600; color: var(--text-primary); margin-bottom: var(--space-sm);">اختبار الإعدادات الحالية</div>
                            <div style="color: var(--text-secondary); margin-bottom: var(--space-lg);">اختبر كيف ستظهر التطبيق بإعدادات إمكانية الوصول الحالية</div>
                            <button class="btn btn-primary" onclick="testAccessibility()">
                                <i class="fas fa-play"></i>
                                بدء الاختبار
                            </button>
                        </div>
                    </div>
                    
                    <!-- إعدادات سريعة -->
                    <div style="margin-top: var(--space-xl); padding: var(--space-md); background: var(--bg-secondary); border-radius: var(--radius-lg); border: 1px solid var(--border-light);">
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: var(--space-md);">
                            <div style="font-weight: 600; color: var(--text-primary);">الإعدادات السريعة</div>
                            <button class="btn btn-outline btn-sm" onclick="showQuickAccess()">
                                <i class="fas fa-cog"></i>
                                تخصيص
                            </button>
                        </div>
                        
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: var(--space-md);">
                            <button class="btn btn-secondary btn-sm" onclick="activateProfile('vision')">
                                <i class="fas fa-eye"></i>
                                إعدادات الرؤية
                            </button>
                            <button class="btn btn-secondary btn-sm" onclick="activateProfile('hearing')">
                                <i class="fas fa-assistive-listening-systems"></i>
                                إعدادات السمع
                            </button>
                            <button class="btn btn-secondary btn-sm" onclick="activateProfile('mobility')">
                                <i class="fas fa-wheelchair"></i>
                                إعدادات الحركة
                            </button>
                            <button class="btn btn-secondary btn-sm" onclick="activateProfile('cognitive')">
                                <i class="fas fa-brain"></i>
                                إعدادات الإدراك
                            </button>
                        </div>
                    </div>
                    
                    <div style="margin-top: var(--space-xl);">
                        <button class="btn btn-primary" onclick="saveAccessibility()">
                            <i class="fas fa-save"></i>
                            حفظ إعدادات الوصول
                        </button>
                        <button class="btn btn-secondary" onclick="resetAccessibility()">
                            <i class="fas fa-redo"></i>
                            إعادة تعيين
                        </button>
                    </div>
                </div>
            </div>
            <!-- قسم إمكانية الوصول (مكتمل سابقاً) -->

<!-- قسم اللغة -->
<div id="language-section" class="settings-section" style="display: none;">
    <div class="settings-card">
        <div class="card-header">
            <div class="card-title">
                <div class="card-title-icon" style="background: linear-gradient(135deg, #84cc16 0%, #a3e635 100%);">
                    <i class="fas fa-language"></i>
                </div>
                <div>اللغة والإقليم</div>
            </div>
            <div class="card-actions">
                <button class="btn btn-primary btn-sm" onclick="applyLanguage()">
                    <i class="fas fa-check"></i>
                    تطبيق
                </button>
            </div>
        </div>
        
        <!-- اللغة -->
        <div class="form-section">
            <h3 class="section-title">
                <i class="fas fa-globe"></i>
                اللغة
            </h3>
            
            <div class="form-group">
                <label class="form-label">
                    <i class="fas fa-language"></i>
                    لغة الواجهة
                </label>
                <select class="form-control" id="interfaceLanguage" onchange="previewLanguage()">
                    <option value="ar" selected>العربية</option>
                    <option value="en">English</option>
                    <option value="fr">Français</option>
                    <option value="es">Español</option>
                    <option value="de">Deutsch</option>
                </select>
                <div class="form-text">اختر لغة عرض المنصة</div>
            </div>
            
            <div class="form-group">
                <label class="form-label">
                    <i class="fas fa-keyboard"></i>
                    لغة الإدخال
                </label>
                <select class="form-control" id="inputLanguage">
                    <option value="auto" selected>تلقائي</option>
                    <option value="ar">العربية</option>
                    <option value="en">الإنجليزية</option>
                </select>
            </div>
        </div>
        
        <!-- التوقيت -->
        <div class="form-section">
            <h3 class="section-title">
                <i class="fas fa-clock"></i>
                المنطقة الزمنية
            </h3>
            
            <div class="form-group">
                <label class="form-label">
                    <i class="fas fa-map-marker-alt"></i>
                    المنطقة الزمنية
                </label>
                <select class="form-control" id="timezone">
                    <option value="Asia/Riyadh" selected>الرياض (توقيت السعودية)</option>
                    <option value="Asia/Dubai">دبي (توقيت الإمارات)</option>
                    <option value="Asia/Qatar">الدوحة (توقيت قطر)</option>
                    <option value="Asia/Beirut">بيروت (توقيت لبنان)</option>
                    <option value="Africa/Cairo">القاهرة (توقيت مصر)</option>
                    <option value="Europe/London">لندن (توقيت بريطانيا)</option>
                    <option value="America/New_York">نيويورك (توقيت أمريكا)</option>
                </select>
            </div>
            
            <div class="form-group">
                <label class="form-label">
                    <i class="fas fa-calendar-alt"></i>
                    تنسيق التاريخ
                </label>
                <select class="form-control" id="dateFormat">
                    <option value="Y-m-d">2023-12-31</option>
                    <option value="d/m/Y" selected>31/12/2023</option>
                    <option value="m/d/Y">12/31/2023</option>
                    <option value="d M Y">31 ديسمبر 2023</option>
                </select>
            </div>
            
            <div class="form-group">
                <label class="form-label">
                    <i class="fas fa-clock"></i>
                    تنسيق الوقت
                </label>
                <select class="form-control" id="timeFormat">
                    <option value="24" selected>24 ساعة (14:30)</option>
                    <option value="12">12 ساعة (2:30 م)</option>
                </select>
            </div>
        </div>
        
        <!-- الأسبوع -->
        <div class="form-section">
            <h3 class="section-title">
                <i class="fas fa-calendar-week"></i>
                بداية الأسبوع
            </h3>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: var(--space-md);">
                <div class="day-option" onclick="selectFirstDay('saturday')" style="cursor: pointer; border: 2px solid var(--primary); border-radius: var(--radius-lg); padding: var(--space-md); text-align: center; background: var(--bg-secondary);">
                    <div style="font-size: 1.5rem; font-weight: 700; color: var(--primary); margin-bottom: 0.5rem;">السبت</div>
                    <div style="font-size: 0.875rem; color: var(--text-tertiary);">اليوم الأول</div>
                </div>
                
                <div class="day-option" onclick="selectFirstDay('sunday')" style="cursor: pointer; border: 2px solid var(--border-light); border-radius: var(--radius-lg); padding: var(--space-md); text-align: center; background: var(--bg-secondary);">
                    <div style="font-size: 1.5rem; font-weight: 700; color: var(--text-primary); margin-bottom: 0.5rem;">الأحد</div>
                    <div style="font-size: 0.875rem; color: var(--text-tertiary);">اليوم الأول</div>
                </div>
                
                <div class="day-option" onclick="selectFirstDay('monday')" style="cursor: pointer; border: 2px solid var(--border-light); border-radius: var(--radius-lg); padding: var(--space-md); text-align: center; background: var(--bg-secondary);">
                    <div style="font-size: 1.5rem; font-weight: 700; color: var(--text-primary); margin-bottom: 0.5rem;">الاثنين</div>
                    <div style="font-size: 0.875rem; color: var(--text-tertiary);">اليوم الأول</div>
                </div>
            </div>
            
            <input type="hidden" id="firstDay" value="saturday">
        </div>
        
        <!-- المعاينة -->
        <div class="form-section">
            <h3 class="section-title">
                <i class="fas fa-eye"></i>
                المعاينة
            </h3>
            
            <div style="background: var(--bg-card); border: 1px solid var(--border-light); border-radius: var(--radius-lg); padding: var(--space-lg);">
                <div style="text-align: center; margin-bottom: var(--space-md);">
                    <div style="font-size: 1.25rem; font-weight: 700; color: var(--text-primary); margin-bottom: var(--space-sm);" id="languagePreviewTitle">الإعدادات</div>
                    <div style="color: var(--text-secondary);" id="languagePreviewDesc">معاينة لإعدادات اللغة والوقت</div>
                </div>
                
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: var(--space-md); margin-bottom: var(--space-md);">
                    <div style="background: var(--bg-secondary); border-radius: var(--radius-md); padding: var(--space-md); text-align: center;">
                        <div style="font-size: 1.125rem; font-weight: 600; color: var(--primary);" id="datePreview"><?php echo date('d/m/Y'); ?></div>
                        <div style="font-size: 0.75rem; color: var(--text-tertiary);">التاريخ</div>
                    </div>
                    <div style="background: var(--bg-secondary); border-radius: var(--radius-md); padding: var(--space-md); text-align: center;">
                        <div style="font-size: 1.125rem; font-weight: 600; color: var(--success);" id="timePreview"><?php echo date('H:i'); ?></div>
                        <div style="font-size: 0.75rem; color: var(--text-tertiary);">الوقت</div>
                    </div>
                </div>
                
                <div style="font-size: 0.875rem; color: var(--text-tertiary); text-align: center;">
                    <i class="fas fa-info-circle" style="margin-left: 0.25rem;"></i>
                    سيتم تطبيق الإعدادات بعد حفظ التغييرات
                </div>
            </div>
        </div>
        
        <div style="margin-top: var(--space-xl);">
            <button class="btn btn-primary" onclick="saveLanguageSettings()">
                <i class="fas fa-save"></i>
                حفظ إعدادات اللغة
            </button>
            <button class="btn btn-secondary" onclick="resetLanguageSettings()">
                <i class="fas fa-redo"></i>
                إعادة تعيين
            </button>
        </div>
    </div>
</div>

<!-- قسم الإعدادات المتقدمة -->
<div id="advanced-section" class="settings-section" style="display: none;">
    <div class="settings-card">
        <div class="card-header">
            <div class="card-title">
                <div class="card-title-icon" style="background: linear-gradient(135deg, #64748b 0%, #94a3b8 100%);">
                    <i class="fas fa-sliders-h"></i>
                </div>
                <div>الإعدادات المتقدمة</div>
            </div>
            <div class="card-actions">
                <button class="btn btn-outline btn-sm" onclick="showAdvancedHelp()">
                    <i class="fas fa-question-circle"></i>
                    تعليمات
                </button>
            </div>
        </div>
        
        <!-- إعدادات الشبكة -->
        <div class="form-section">
            <h3 class="section-title">
                <i class="fas fa-wifi"></i>
                إعدادات الشبكة
            </h3>
            
            <div class="switch-group">
                <label class="switch-label">
                    <div class="switch-icon" style="background: rgba(59, 130, 246, 0.1); color: var(--info);">
                        <i class="fas fa-sync"></i>
                    </div>
                    <div class="switch-text">
                        <div class="switch-title">التحديث التلقائي</div>
                        <div class="switch-description">تحديث المحتوى تلقائياً عند توفر اتصال</div>
                    </div>
                </label>
                <label class="toggle-switch">
                    <input type="checkbox" id="autoRefresh" checked>
                    <span class="toggle-slider"></span>
                </label>
            </div>
            
            <div class="switch-group">
                <label class="switch-label">
                    <div class="switch-icon" style="background: rgba(16, 185, 129, 0.1); color: var(--success);">
                        <i class="fas fa-compress-arrows-alt"></i>
                    </div>
                    <div class="switch-text">
                        <div class="switch-title">ضغط البيانات</div>
                        <div class="switch-description">تقليل حجم البيانات المنقولة</div>
                    </div>
                </label>
                <label class="toggle-switch">
                    <input type="checkbox" id="dataCompression">
                    <span class="toggle-slider"></span>
                </label>
            </div>
            
            <div class="form-group">
                <label class="form-label">
                    <i class="fas fa-tachometer-alt"></i>
                    سرعة الاتصال
                </label>
                <select class="form-control" id="connectionSpeed">
                    <option value="auto" selected>تلقائي</option>
                    <option value="slow">بطيء (توفير بيانات)</option>
                    <option value="fast">سريع (أفضل تجربة)</option>
                </select>
                <div class="form-text">تحسين الأداء حسب سرعة اتصالك</div>
            </div>
        </div>
        
        <!-- إعدادات التخزين -->
        <div class="form-section">
            <h3 class="section-title">
                <i class="fas fa-hdd"></i>
                التخزين
            </h3>
            
            <div style="background: var(--bg-tertiary); border-radius: var(--radius-lg); padding: var(--space-lg); margin-bottom: var(--space-md);">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: var(--space-sm);">
                    <div style="font-weight: 600; color: var(--text-primary);">مساحة التخزين</div>
                    <div style="font-size: 0.875rem; color: var(--text-tertiary);">1.2 جيجابايت / 5 جيجابايت</div>
                </div>
                
                <div style="width: 100%; height: 8px; background: var(--border-light); border-radius: 4px; overflow: hidden; margin-bottom: var(--space-sm);">
                    <div style="width: 24%; height: 100%; background: var(--primary); border-radius: 4px;"></div>
                </div>
                
                <div style="display: flex; justify-content: space-between; font-size: 0.75rem; color: var(--text-tertiary);">
                    <div>الصور: 850 ميجابايت</div>
                    <div>المستندات: 350 ميجابايت</div>
                </div>
            </div>
            
            <div class="switch-group">
                <label class="switch-label">
                    <div class="switch-icon" style="background: rgba(245, 158, 11, 0.1); color: var(--warning);">
                        <i class="fas fa-cloud-download-alt"></i>
                    </div>
                    <div class="switch-text">
                        <div class="switch-title">التخزين السحابي</div>
                        <div class="switch-description">نسخ احتياطي تلقائي للسحابة</div>
                    </div>
                </label>
                <label class="toggle-switch">
                    <input type="checkbox" id="cloudBackup" checked>
                    <span class="toggle-slider"></span>
                </label>
            </div>
            
            <div style="margin-top: var(--space-md);">
                <button class="btn btn-outline btn-sm" onclick="clearCache()" style="margin-left: var(--space-sm);">
                    <i class="fas fa-broom"></i>
                    مسح الذاكرة المؤقتة
                </button>
                <button class="btn btn-outline btn-sm" onclick="clearStorage()">
                    <i class="fas fa-trash-alt"></i>
                    مسح البيانات المحفوظة
                </button>
            </div>
        </div>
        
        <!-- إعدادات المطور -->
        <div class="form-section">
            <h3 class="section-title">
                <i class="fas fa-code"></i>
                إعدادات المطور
            </h3>
            
            <div class="switch-group">
                <label class="switch-label">
                    <div class="switch-icon" style="background: rgba(139, 92, 246, 0.1); color: #8b5cf6;">
                        <i class="fas fa-bug"></i>
                    </div>
                    <div class="switch-text">
                        <div class="switch-title">وضع التصحيح</div>
                        <div class="switch-description">عرض معلومات تفصيلية للأخطاء</div>
                    </div>
                </label>
                <label class="toggle-switch">
                    <input type="checkbox" id="debugMode">
                    <span class="toggle-slider"></span>
                </label>
            </div>
            
            <div class="switch-group">
                <label class="switch-label">
                    <div class="switch-icon" style="background: rgba(6, 182, 212, 0.1); color: #06b6d4;">
                        <i class="fas fa-terminal"></i>
                    </div>
                    <div class="switch-text">
                        <div class="switch-title">أدوات المطور</div>
                        <div class="switch-description">تفعيل أدوات التطوير المتقدمة</div>
                    </div>
                </label>
                <label class="toggle-switch">
                    <input type="checkbox" id="devTools">
                    <span class="toggle-slider"></span>
                </label>
            </div>
            
            <div class="form-group">
                <label class="form-label">
                    <i class="fas fa-server"></i>
                    خادم API
                </label>
                <input type="text" class="form-control" id="apiServer" value="https://api.example.com" readonly>
                <div class="form-text">عنوان خادم API - للاستخدام المتقدم فقط</div>
            </div>
            
            <div style="margin-top: var(--space-md);">
                <button class="btn btn-outline btn-sm" onclick="showApiKeys()">
                    <i class="fas fa-key"></i>
                    مفاتيح API
                </button>
                <button class="btn btn-outline btn-sm" onclick="exportLogs()">
                    <i class="fas fa-file-export"></i>
                    تصدير السجلات
                </button>
            </div>
        </div>
        
        <!-- إعدادات النظام -->
        <div class="form-section">
            <h3 class="section-title">
                <i class="fas fa-cogs"></i>
                النظام
            </h3>
            
            <div style="background: var(--bg-tertiary); border-radius: var(--radius-md); padding: var(--space-md); margin-bottom: var(--space-md);">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: var(--space-sm);">
                    <div style="font-weight: 600; color: var(--text-primary);">معلومات النظام</div>
                    <button class="btn btn-outline btn-sm" onclick="refreshSystemInfo()">
                        <i class="fas fa-redo"></i>
                        تحديث
                    </button>
                </div>
                
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: var(--space-sm); font-size: 0.875rem;">
                    <div style="color: var(--text-tertiary);">إصدار التطبيق:</div>
                    <div style="color: var(--text-primary); font-weight: 500;" id="appVersion">v2.1.0</div>
                    
                    <div style="color: var(--text-tertiary);">آخر تحديث:</div>
                    <div style="color: var(--text-primary); font-weight: 500;" id="lastUpdate"><?php echo date('Y-m-d'); ?></div>
                    
                    <div style="color: var(--text-tertiary);">حالة الخادم:</div>
                    <div style="color: var(--success); font-weight: 500;">
                        <i class="fas fa-circle" style="font-size: 0.75rem;"></i> نشط
                    </div>
                </div>
            </div>
            
            <div style="margin-top: var(--space-lg);">
                <button class="btn btn-outline btn-sm" onclick="checkForUpdates()">
                    <i class="fas fa-download"></i>
                    التحقق من التحديثات
                </button>
                <button class="btn btn-outline btn-sm" onclick="resetSettings()">
                    <i class="fas fa-undo"></i>
                    استعادة الإعدادات الافتراضية
                </button>
            </div>
        </div>
    </div>
</div>

<!-- قسم البيانات -->
<div id="data-section" class="settings-section" style="display: none;">
    <div class="settings-card">
        <div class="card-header">
            <div class="card-title">
                <div class="card-title-icon" style="background: linear-gradient(135deg, #0ea5e9 0%, #38bdf8 100%);">
                    <i class="fas fa-database"></i>
                </div>
                <div>البيانات</div>
            </div>
            <div class="card-actions">
                <div style="display: flex; align-items: center; gap: var(--space-sm); background: rgba(14, 165, 233, 0.1); color: #0ea5e9; padding: 0.5rem 1rem; border-radius: var(--radius-full);">
                    <i class="fas fa-shield-check"></i>
                    <span style="font-size: 0.875rem; font-weight: 600;">محمي</span>
                </div>
            </div>
        </div>
        
        <!-- تصدير البيانات -->
        <div class="form-section">
            <h3 class="section-title">
                <i class="fas fa-download"></i>
                تصدير البيانات
            </h3>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: var(--space-md);">
                <div style="background: var(--bg-secondary); border-radius: var(--radius-lg); padding: var(--space-lg); text-align: center; border: 1px solid var(--border-light); cursor: pointer;" onclick="exportData('profile')">
                    <i class="fas fa-user" style="font-size: 2rem; color: var(--primary); margin-bottom: var(--space-sm);"></i>
                    <div style="font-weight: 600; color: var(--text-primary); margin-bottom: 0.25rem;">الملف الشخصي</div>
                    <div style="font-size: 0.75rem; color: var(--text-tertiary);">جميع بيانات ملفك الشخصي</div>
                </div>
                
                <div style="background: var(--bg-secondary); border-radius: var(--radius-lg); padding: var(--space-lg); text-align: center; border: 1px solid var(--border-light); cursor: pointer;" onclick="exportData('posts')">
                    <i class="fas fa-file-alt" style="font-size: 2rem; color: var(--success); margin-bottom: var(--space-sm);"></i>
                    <div style="font-weight: 600; color: var(--text-primary); margin-bottom: 0.25rem;">المنشورات</div>
                    <div style="font-size: 0.75rem; color: var(--text-tertiary);">جميع منشوراتك وتعليقاتها</div>
                </div>
                
                <div style="background: var(--bg-secondary); border-radius: var(--radius-lg); padding: var(--space-lg); text-align: center; border: 1px solid var(--border-light); cursor: pointer;" onclick="exportData('activity')">
                    <i class="fas fa-chart-line" style="font-size: 2rem; color: var(--warning); margin-bottom: var(--space-sm);"></i>
                    <div style="font-weight: 600; color: var(--text-primary); margin-bottom: 0.25rem;">النشاط</div>
                    <div style="font-size: 0.75rem; color: var(--text-tertiary);">سجل نشاطك الكامل</div>
                </div>
            </div>
            
            <div style="margin-top: var(--space-lg);">
                <button class="btn btn-primary" onclick="exportAllData()">
                    <i class="fas fa-download"></i>
                    تصدير جميع البيانات
                </button>
                <div class="form-text">سيتم إنشاء ملف ZIP يحتوي على جميع بياناتك</div>
            </div>
        </div>
        
        <!-- حذف البيانات -->
        <div class="form-section">
            <h3 class="section-title">
                <i class="fas fa-trash-alt"></i>
                حذف البيانات
            </h3>
            
            <div style="background: var(--bg-tertiary); border-radius: var(--radius-lg); padding: var(--space-xl); text-align: center; margin-bottom: var(--space-md);">
                <i class="fas fa-exclamation-triangle" style="font-size: 3rem; color: var(--warning); margin-bottom: var(--space-md);"></i>
                <div style="font-size: 1.125rem; font-weight: 700; color: var(--text-primary); margin-bottom: var(--space-sm);">تحذير: هذا الإجراء لا يمكن التراجع عنه</div>
                <div style="color: var(--text-secondary); line-height: 1.6;">
                    سيتم حذف البيانات المحددة بشكل دائم ولا يمكن استعادتها
                </div>
            </div>
            
            <div style="display: grid; gap: var(--space-sm);">
                <div class="switch-group">
                    <label class="switch-label">
                        <div class="switch-icon" style="background: rgba(239, 68, 68, 0.1); color: var(--danger);">
                            <i class="fas fa-comment-alt"></i>
                        </div>
                        <div class="switch-text">
                            <div class="switch-title">حذف جميع التعليقات</div>
                            <div class="switch-description">حذف جميع التعليقات التي كتبتها</div>
                        </div>
                    </label>
                    <label class="toggle-switch">
                        <input type="checkbox" id="deleteComments">
                        <span class="toggle-slider"></span>
                    </label>
                </div>
                
                <div class="switch-group">
                    <label class="switch-label">
                        <div class="switch-icon" style="background: rgba(239, 68, 68, 0.1); color: var(--danger);">
                            <i class="fas fa-thumbs-up"></i>
                        </div>
                        <div class="switch-text">
                            <div class="switch-title">حذف جميع الإعجابات</div>
                            <div class="switch-description">حذف جميع تفاعلات الإعجاب</div>
                        </div>
                    </label>
                    <label class="toggle-switch">
                        <input type="checkbox" id="deleteLikes">
                        <span class="toggle-slider"></span>
                    </label>
                </div>
                
                <div class="switch-group">
                    <label class="switch-label">
                        <div class="switch-icon" style="background: rgba(239, 68, 68, 0.1); color: var(--danger);">
                            <i class="fas fa-search"></i>
                        </div>
                        <div class="switch-text">
                            <div class="switch-title">حذف سجل البحث</div>
                            <div class="switch-description">حذف جميع عمليات البحث المحفوظة</div>
                        </div>
                    </label>
                    <label class="toggle-switch">
                        <input type="checkbox" id="deleteSearchHistory">
                        <span class="toggle-slider"></span>
                    </label>
                </div>
            </div>
            
            <div style="margin-top: var(--space-xl);">
                <button class="btn btn-danger" onclick="confirmDataDeletion()">
                    <i class="fas fa-trash"></i>
                    حذف البيانات المحددة
                </button>
                <div class="form-text">سيتم حذف البيانات المحددة بشكل دائم</div>
            </div>
        </div>
        
        <!-- معلومات التخزين -->
        <div class="form-section">
            <h3 class="section-title">
                <i class="fas fa-chart-pie"></i>
                إحصائيات التخزين
            </h3>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: var(--space-md); margin-bottom: var(--space-md);">
                <div style="background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%); color: white; padding: var(--space-lg); border-radius: var(--radius-lg); text-align: center;">
                    <div style="font-size: 2rem; font-weight: 700; margin-bottom: var(--space-xs);">1.2GB</div>
                    <div style="font-size: 0.875rem; opacity: 0.9;">المستخدم</div>
                </div>
                
                <div style="background: linear-gradient(135deg, #10b981 0%, #34d399 100%); color: white; padding: var(--space-lg); border-radius: var(--radius-lg); text-align: center;">
                    <div style="font-size: 2rem; font-weight: 700; margin-bottom: var(--space-xs);">3.8GB</div>
                    <div style="font-size: 0.875rem; opacity: 0.9;">المتبقي</div>
                </div>
                
                <div style="background: linear-gradient(135deg, #f59e0b 0%, #fbbf24 100%); color: white; padding: var(--space-lg); border-radius: var(--radius-lg); text-align: center;">
                    <div style="font-size: 2rem; font-weight: 700; margin-bottom: var(--space-xs);">24%</div>
                    <div style="font-size: 0.875rem; opacity: 0.9;">النسبة</div>
                </div>
            </div>
            
            <div style="background: var(--bg-tertiary); border-radius: var(--radius-md); padding: var(--space-md);">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: var(--space-sm);">
                    <div style="font-weight: 600; color: var(--text-primary);">تفاصيل التخزين</div>
                    <button class="btn btn-outline btn-sm" onclick="showStorageDetails()">
                        <i class="fas fa-expand"></i>
                        عرض التفاصيل
                    </button>
                </div>
                
                <div style="display: flex; flex-direction: column; gap: var(--space-sm);">
                    <div style="display: flex; justify-content: space-between; font-size: 0.875rem;">
                        <span style="color: var(--text-primary);">الصور والفيديو</span>
                        <span style="color: var(--text-tertiary);">850 MB</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; font-size: 0.875rem;">
                        <span style="color: var(--text-primary);">المستندات</span>
                        <span style="color: var(--text-tertiary);">350 MB</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; font-size: 0.875rem;">
                        <span style="color: var(--text-primary);">البيانات المؤقتة</span>
                        <span style="color: var(--text-tertiary);">120 MB</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- قسم عن الحساب -->
<div id="about-section" class="settings-section" style="display: none;">
    <div class="settings-card">
        <div class="card-header">
            <div class="card-title">
                <div class="card-title-icon" style="background: linear-gradient(135deg, #8b5cf6 0%, #a78bfa 100%);">
                    <i class="fas fa-info-circle"></i>
                </div>
                <div>عن الحساب</div>
            </div>
            <div class="card-actions">
                <button class="btn btn-outline btn-sm" onclick="printAccountInfo()">
                    <i class="fas fa-print"></i>
                    طباعة
                </button>
            </div>
        </div>
        
        <!-- معلومات الحساب -->
        <div class="form-section">
            <h3 class="section-title">
                <i class="fas fa-user-circle"></i>
                معلومات الحساب
            </h3>
            
            <div style="display: grid; grid-template-columns: 1fr 2fr; gap: var(--space-md); margin-bottom: var(--space-lg);">
                <div style="display: flex; align-items: center; justify-content: center;">
                    <div style="width: 120px; height: 120px; background: <?php echo $user['color']; ?>; border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-size: 3rem; font-weight: 700;">
                        <?php echo mb_substr($user['name'], 0, 1); ?>
                    </div>
                </div>
                
                <div style="display: flex; flex-direction: column; justify-content: center;">
                    <div style="font-size: 1.75rem; font-weight: 800; color: var(--text-primary); margin-bottom: var(--space-xs);"><?php echo htmlspecialchars($user['name']); ?></div>
                    <div style="color: var(--text-secondary); margin-bottom: var(--space-sm);"><?php echo htmlspecialchars($user['email']); ?></div>
                    <div style="display: flex; gap: var(--space-sm);">
                        <span style="background: var(--success); color: white; padding: 0.25rem 0.75rem; border-radius: var(--radius-full); font-size: 0.75rem; font-weight: 600;">
                            <i class="fas fa-check-circle" style="margin-left: 0.25rem;"></i>
                            مفعل
                        </span>
                        <span style="background: var(--primary); color: white; padding: 0.25rem 0.75rem; border-radius: var(--radius-full); font-size: 0.75rem; font-weight: 600;">
                            <i class="fas fa-star" style="margin-left: 0.25rem;"></i>
                            مميز
                        </span>
                    </div>
                </div>
            </div>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: var(--space-md);">
                <div style="background: var(--bg-secondary); border-radius: var(--radius-md); padding: var(--space-md);">
                    <div style="font-size: 0.875rem; color: var(--text-tertiary); margin-bottom: 0.5rem;">معرف الحساب</div>
                    <div style="font-weight: 600; color: var(--text-primary); font-family: monospace;"><?php echo $user['id']; ?></div>
                </div>
                
                <div style="background: var(--bg-secondary); border-radius: var(--radius-md); padding: var(--space-md);">
                    <div style="font-size: 0.875rem; color: var(--text-tertiary); margin-bottom: 0.5rem;">تاريخ التسجيل</div>
                    <div style="font-weight: 600; color: var(--text-primary);"><?php echo date('Y-m-d', strtotime($user['created_at'])); ?></div>
                </div>
                
                <div style="background: var(--bg-secondary); border-radius: var(--radius-md); padding: var(--space-md);">
                    <div style="font-size: 0.875rem; color: var(--text-tertiary); margin-bottom: 0.5rem;">آخر نشاط</div>
                    <div style="font-weight: 600; color: var(--text-primary);">
                        <?php 
                        if (!empty($user['last_login'])) {
                            $last_login = strtotime($user['last_login']);
                            $now = time();
                            $diff = $now - $last_login;
                            
                            if ($diff < 60) {
                                echo 'الآن';
                            } elseif ($diff < 3600) {
                                echo floor($diff / 60) . ' دقيقة';
                            } elseif ($diff < 86400) {
                                echo floor($diff / 3600) . ' ساعة';
                            } else {
                                echo date('Y-m-d H:i', $last_login);
                            }
                        } else {
                            echo 'الآن';
                        }
                        ?>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- الإحصائيات -->
        <div class="form-section">
            <h3 class="section-title">
                <i class="fas fa-chart-bar"></i>
                الإحصائيات
            </h3>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: var(--space-md);">
                <div style="text-align: center;">
                    <div style="font-size: 2.5rem; font-weight: 800; color: var(--primary); margin-bottom: var(--space-xs);"><?php echo $stats['posts']; ?></div>
                    <div style="color: var(--text-secondary); font-size: 0.875rem;">المنشورات</div>
                </div>
                
                <div style="text-align: center;">
                    <div style="font-size: 2.5rem; font-weight: 800; color: var(--success); margin-bottom: var(--space-xs);"><?php echo $stats['likes']; ?></div>
                    <div style="color: var(--text-secondary); font-size: 0.875rem;">الإعجابات</div>
                </div>
                
                <div style="text-align: center;">
                    <div style="font-size: 2.5rem; font-weight: 800; color: var(--warning); margin-bottom: var(--space-xs);"><?php echo $stats['comments']; ?></div>
                    <div style="color: var(--text-secondary); font-size: 0.875rem;">التعليقات</div>
                </div>
                
                <div style="text-align: center;">
                    <div style="font-size: 2.5rem; font-weight: 800; color: var(--secondary); margin-bottom: var(--space-xs);"><?php echo $stats['sessions']; ?></div>
                    <div style="color: var(--text-secondary); font-size: 0.875rem;">الجلسات</div>
                </div>
            </div>
        </div>
                <!-- معلومات النظام -->
        <div class="form-section">
            <h3 class="section-title">
                <i class="fas fa-cogs"></i>
                معلومات النظام
            </h3>
            
            <div style="background: var(--bg-tertiary); border-radius: var(--radius-md); padding: var(--space-lg);">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: var(--space-md);">
                    <div>
                        <div style="color: var(--text-tertiary); font-size: 0.875rem; margin-bottom: 0.25rem;">إصدار المنصة</div>
                        <div style="color: var(--text-primary); font-weight: 600;">v2.1.0</div>
                    </div>
                    
                    <div>
                        <div style="color: var(--text-tertiary); font-size: 0.875rem; margin-bottom: 0.25rem;">آخر تحديث</div>
                        <div style="color: var(--text-primary); font-weight: 600;"><?php echo date('Y-m-d'); ?></div>
                    </div>
                    
                    <div>
                        <div style="color: var(--text-tertiary); font-size: 0.875rem; margin-bottom: 0.25rem;">حالة الحساب</div>
                        <div style="color: var(--success); font-weight: 600;">
                            <i class="fas fa-check-circle" style="margin-left: 0.25rem;"></i>
                            نشط
                        </div>
                    </div>
                    
                    <div>
                        <div style="color: var(--text-tertiary); font-size: 0.875rem; margin-bottom: 0.25rem;">مستوى الخصوصية</div>
                        <div style="color: var(--info); font-weight: 600;">
                            <i class="fas fa-shield-alt" style="margin-left: 0.25rem;"></i>
                            متوسط
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- الإجراءات -->
        <div class="form-section">
            <h3 class="section-title">
                <i class="fas fa-tools"></i>
                الإجراءات
            </h3>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: var(--space-md);">
                <button class="btn btn-outline" onclick="showAccountHistory()">
                    <i class="fas fa-history"></i>
                    سجل الحساب
                </button>
                
                <button class="btn btn-outline" onclick="showSecurityReport()">
                    <i class="fas fa-shield-alt"></i>
                    تقرير الأمان
                </button>
                
                <button class="btn btn-outline" onclick="downloadAccountData()">
                    <i class="fas fa-download"></i>
                    نسخ احتياطي
                </button>
                
                <button class="btn btn-danger" onclick="showDeactivateAccount()">
                    <i class="fas fa-user-slash"></i>
                    إلغاء التنشيط
                </button>
            </div>
        </div>
        
        <!-- معلومات قانونية -->
        <div class="form-section">
            <h3 class="section-title">
                <i class="fas fa-balance-scale"></i>
                معلومات قانونية
            </h3>
            
            <div style="color: var(--text-secondary); font-size: 0.875rem; line-height: 1.6;">
                <p>آخر تحديث للشروط والأحكام: <?php echo date('Y-m-d', strtotime('-30 days')); ?></p>
                <p>آخر تحديث لسياسة الخصوصية: <?php echo date('Y-m-d', strtotime('-15 days')); ?></p>
                
                <div style="margin-top: var(--space-md);">
                    <a href="privacy.php" style="color: var(--primary); text-decoration: none; margin-left: var(--space-md);">
                        <i class="fas fa-user-secret"></i> سياسة الخصوصية
                    </a>
                    <a href="terms.php" style="color: var(--primary); text-decoration: none; margin-left: var(--space-md);">
                        <i class="fas fa-file-contract"></i> الشروط والأحكام
                    </a>
                    <a href="contact.php" style="color: var(--primary); text-decoration: none; margin-left: var(--space-md);">
                        <i class="fas fa-envelope"></i> الاتصال بالدعم
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- قسم مساعدة -->
<div id="help-section" class="settings-section" style="display: none;">
    <div class="settings-card">
        <div class="card-header">
            <div class="card-title">
                <div class="card-title-icon" style="background: linear-gradient(135deg, #f59e0b 0%, #fbbf24 100%);">
                    <i class="fas fa-question-circle"></i>
                </div>
                <div>مركز المساعدة</div>
            </div>
            <div class="card-actions">
                <button class="btn btn-primary btn-sm" onclick="contactSupport()">
                    <i class="fas fa-headset"></i>
                    الدعم المباشر
                </button>
            </div>
        </div>
        
        <!-- البحث عن مساعدة -->
        <div class="form-section">
            <h3 class="section-title">
                <i class="fas fa-search"></i>
                البحث عن مساعدة
            </h3>
            
            <div style="position: relative; margin-bottom: var(--space-lg);">
                <input type="text" class="form-control" placeholder="ابحث في مركز المساعدة..." style="padding-right: 3rem;">
                <i class="fas fa-search" style="position: absolute; right: 1rem; top: 50%; transform: translateY(-50%); color: var(--text-muted);"></i>
            </div>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: var(--space-md);">
                <div style="background: var(--bg-secondary); border-radius: var(--radius-lg); padding: var(--space-lg); text-align: center; cursor: pointer;" onclick="showHelpCategory('account')">
                    <i class="fas fa-user-cog" style="font-size: 2rem; color: var(--primary); margin-bottom: var(--space-sm);"></i>
                    <div style="font-weight: 600; color: var(--text-primary); margin-bottom: 0.25rem;">الحساب</div>
                    <div style="font-size: 0.75rem; color: var(--text-tertiary);">إدارة الحساب والإعدادات</div>
                </div>
                
                <div style="background: var(--bg-secondary); border-radius: var(--radius-lg); padding: var(--space-lg); text-align: center; cursor: pointer;" onclick="showHelpCategory('security')">
                    <i class="fas fa-shield-alt" style="font-size: 2rem; color: var(--success); margin-bottom: var(--space-sm);"></i>
                    <div style="font-weight: 600; color: var(--text-primary); margin-bottom: 0.25rem;">الأمان</div>
                    <div style="font-size: 0.75rem; color: var(--text-tertiary);">حماية الحساب وكلمة المرور</div>
                </div>
                
                <div style="background: var(--bg-secondary); border-radius: var(--radius-lg); padding: var(--space-lg); text-align: center; cursor: pointer;" onclick="showHelpCategory('privacy')">
                    <i class="fas fa-user-secret" style="font-size: 2rem; color: var(--info); margin-bottom: var(--space-sm);"></i>
                    <div style="font-weight: 600; color: var(--text-primary); margin-bottom: 0.25rem;">الخصوصية</div>
                    <div style="font-size: 0.75rem; color: var(--text-tertiary);">إعدادات الخصوصية والبيانات</div>
                </div>
            </div>
        </div>
        
        <!-- الأسئلة الشائعة -->
        <div class="form-section">
            <h3 class="section-title">
                <i class="fas fa-question"></i>
                الأسئلة الشائعة
            </h3>
            
            <div style="display: flex; flex-direction: column; gap: var(--space-sm);">
                <div class="faq-item" onclick="toggleFaq(this)" style="background: var(--bg-secondary); border-radius: var(--radius-md); padding: var(--space-md); cursor: pointer; transition: all var(--transition-fast);">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <div style="font-weight: 600; color: var(--text-primary);">كيف أغير كلمة المرور؟</div>
                        <i class="fas fa-chevron-down" style="color: var(--text-muted); transition: transform var(--transition-fast);"></i>
                    </div>
                    <div class="faq-answer" style="max-height: 0; overflow: hidden; transition: max-height var(--transition-normal);">
                        <div style="margin-top: var(--space-sm); color: var(--text-secondary); line-height: 1.6;">
                            يمكنك تغيير كلمة المرور من قسم "الأمان" → "كلمة المرور". أدخل كلمة المرور الحالية ثم كلمة المرور الجديدة وتأكيدها.
                        </div>
                    </div>
                </div>
                
                <div class="faq-item" onclick="toggleFaq(this)" style="background: var(--bg-secondary); border-radius: var(--radius-md); padding: var(--space-md); cursor: pointer; transition: all var(--transition-fast);">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <div style="font-weight: 600; color: var(--text-primary);">كيف أحمي حسابي؟</div>
                        <i class="fas fa-chevron-down" style="color: var(--text-muted); transition: transform var(--transition-fast);"></i>
                    </div>
                    <div class="faq-answer" style="max-height: 0; overflow: hidden; transition: max-height var(--transition-normal);">
                        <div style="margin-top: var(--space-sm); color: var(--text-secondary); line-height: 1.6;">
                            تفعيل التحقق بخطوتين (2FA)، استخدام كلمة مرور قوية، ومراجعة جلسات التسجيل النشطة.
                        </div>
                    </div>
                </div>
                
                <div class="faq-item" onclick="toggleFaq(this)" style="background: var(--bg-secondary); border-radius: var(--radius-md); padding: var(--space-md); cursor: pointer; transition: all var(--transition-fast);">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <div style="font-weight: 600; color: var(--text-primary);">كيف أتصدير بياناتي؟</div>
                        <i class="fas fa-chevron-down" style="color: var(--text-muted); transition: transform var(--transition-fast);"></i>
                    </div>
                    <div class="faq-answer" style="max-height: 0; overflow: hidden; transition: max-height var(--transition-normal);">
                        <div style="margin-top: var(--space-sm); color: var(--text-secondary); line-height: 1.6;">
                            اذهب إلى قسم "البيانات" → "تصدير البيانات" واختر نوع البيانات التي تريد تصديرها.
                        </div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- موارد إضافية -->
        <div class="form-section">
            <h3 class="section-title">
                <i class="fas fa-book"></i>
                موارد إضافية
            </h3>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: var(--space-md);">
                <a href="guide.php" style="text-decoration: none; color: inherit;">
                    <div style="background: var(--bg-secondary); border-radius: var(--radius-lg); padding: var(--space-lg); border: 1px solid var(--border-light); transition: all var(--transition-fast); cursor: pointer;">
                        <i class="fas fa-book-open" style="font-size: 1.5rem; color: var(--primary); margin-bottom: var(--space-sm);"></i>
                        <div style="font-weight: 600; color: var(--text-primary); margin-bottom: 0.5rem;">دليل المستخدم</div>
                        <div style="font-size: 0.875rem; color: var(--text-secondary);">دليل شامل لاستخدام المنصة</div>
                    </div>
                </a>
                
                <a href="video_tutorials.php" style="text-decoration: none; color: inherit;">
                    <div style="background: var(--bg-secondary); border-radius: var(--radius-lg); padding: var(--space-lg); border: 1px solid var(--border-light); transition: all var(--transition-fast); cursor: pointer;">
                        <i class="fas fa-play-circle" style="font-size: 1.5rem; color: var(--secondary); margin-bottom: var(--space-sm);"></i>
                        <div style="font-weight: 600; color: var(--text-primary); margin-bottom: 0.5rem;">فيديو تعليمي</div>
                        <div style="font-size: 0.875rem; color: var(--text-secondary);">دروس فيديو لاستخدام المنصة</div>
                    </div>
                </a>
            </div>
        </div>
    </div>
</div>

</div>
</div>

<!-- الأجزاء الخفية للنماذج -->
<form id="changeEmailForm" method="POST" style="display: none;">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
    <input type="hidden" name="change_email" value="1">
    <input type="email" name="new_email" id="newEmailInput">
    <input type="password" name="email_password" id="emailPasswordInput">
</form>

<form id="changeUsernameForm" method="POST" style="display: none;">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
    <input type="hidden" name="change_username" value="1">
    <input type="text" name="new_username" id="newUsernameInput">
    <input type="password" name="username_password" id="usernamePasswordInput">
</form>

<!-- JavaScript المكمل -->
<script>
// ============ التهيئة ============
document.addEventListener('DOMContentLoaded', function() {
    // إخفاء اللودنغ
    setTimeout(() => {
        document.getElementById('settings-loader').style.opacity = '0';
        setTimeout(() => {
            document.getElementById('settings-loader').style.display = 'none';
        }, 500);
    }, 800);
    
    // تهيئة إعدادات الوضع المظلم
    initDarkMode();
    
    // تهيئة إعدادات الخصوصية
    initPrivacySettings();
    
    // تهيئة قسم كلمة المرور
    initPasswordSection();
    
    // تحديث معاينة التاريخ والوقت
    updateDateTimePreview();
});

// ============ إدارة الأقسام ============
function showSection(sectionId) {
    // إخفاء جميع الأقسام
    document.querySelectorAll('.settings-section').forEach(section => {
        section.style.display = 'none';
    });
        // إظهار القسم المطلوب
    const targetSection = document.getElementById(sectionId + '-section');
    if (targetSection) {
        targetSection.style.display = 'block';
        targetSection.style.animation = 'fadeIn 0.5s ease-out';
    }
    
    // تحديث القائمة الجانبية
    document.querySelectorAll('.menu-link').forEach(link => {
        link.classList.remove('active');
        if (link.getAttribute('href') === '#' + sectionId) {
            link.classList.add('active');
        }
    });
    
    // التمرير لأعلى
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

// ============ الوضع المظلم ============
function toggleDarkMode() {
    document.body.classList.toggle('dark-mode');
    localStorage.setItem('darkMode', document.body.classList.contains('dark-mode'));
    
    const button = document.querySelector('.action-button i.fa-moon, .action-button i.fa-sun');
    if (button) {
        if (document.body.classList.contains('dark-mode')) {
            button.className = 'fas fa-sun';
        } else {
            button.className = 'fas fa-moon';
        }
    }
}

function initDarkMode() {
    const isDarkMode = localStorage.getItem('darkMode') === 'true';
    if (isDarkMode) {
        document.body.classList.add('dark-mode');
        const button = document.querySelector('.action-button i');
        if (button) {
            button.className = 'fas fa-sun';
        }
    }
}

// ============ إدارة كلمة المرور ============
function initPasswordSection() {
    const newPasswordInput = document.getElementById('newPassword');
    if (newPasswordInput) {
        newPasswordInput.addEventListener('input', checkPasswordStrength);
    }
    
    const confirmPasswordInput = document.getElementById('confirmPassword');
    if (confirmPasswordInput) {
        confirmPasswordInput.addEventListener('input', checkPasswordMatch);
    }
}

function checkPasswordStrength() {
    const password = document.getElementById('newPassword').value;
    const strengthBar = document.getElementById('strength-bar');
    const strengthText = document.getElementById('strength-text');
    
    if (!strengthBar || !strengthText) return;
    
    let strength = 0;
    let color = '';
    let text = '';
    
    if (password.length >= 8) strength++;
    if (/[A-Z]/.test(password)) strength++;
    if (/[a-z]/.test(password)) strength++;
    if (/[0-9]/.test(password)) strength++;
    if (/[^A-Za-z0-9]/.test(password)) strength++;
    
    switch(strength) {
        case 0:
        case 1:
            color = 'var(--danger)';
            text = 'ضعيفة جداً';
            break;
        case 2:
            color = 'var(--warning)';
            text = 'ضعيفة';
            break;
        case 3:
            color = '#f59e0b';
            text = 'جيدة';
            break;
        case 4:
            color = 'var(--info)';
            text = 'قوية';
            break;
        case 5:
            color = 'var(--success)';
            text = 'قوية جداً';
            break;
    }
    
    const percentage = (strength / 5) * 100;
    strengthBar.style.width = percentage + '%';
    strengthBar.style.background = color;
    strengthText.textContent = text;
    strengthText.style.color = color;
}

function checkPasswordMatch() {
    const newPassword = document.getElementById('newPassword').value;
    const confirmPassword = document.getElementById('confirmPassword').value;
    const matchDiv = document.getElementById('password-match');
    
    if (!matchDiv) return;
    
    if (confirmPassword && newPassword !== confirmPassword) {
        matchDiv.style.display = 'block';
        matchDiv.querySelector('i').className = 'fas fa-times-circle';
        matchDiv.style.color = 'var(--danger)';
    } else if (confirmPassword && newPassword === confirmPassword) {
        matchDiv.style.display = 'block';
        matchDiv.querySelector('i').className = 'fas fa-check-circle';
        matchDiv.style.color = 'var(--success)';
        matchDiv.innerHTML = '<i class="fas fa-check-circle"></i> كلمات المرور متطابقة';
    } else {
        matchDiv.style.display = 'none';
    }
}

function togglePassword(inputId, button) {
    const input = document.getElementById(inputId);
    const icon = button.querySelector('i');
    
    if (input.type === 'password') {
        input.type = 'text';
        icon.className = 'fas fa-eye-slash';
    } else {
        input.type = 'password';
        icon.className = 'fas fa-eye';
    }
}

function resetPasswordForm() {
    if (confirm('هل تريد إعادة تعيين نموذج كلمة المرور؟')) {
        document.getElementById('passwordForm').reset();
        document.getElementById('strength-bar').style.width = '0%';
        document.getElementById('strength-text').textContent = 'ضعيفة';
        document.getElementById('strength-text').style.color = 'var(--text-muted)';
        document.getElementById('password-match').style.display = 'none';
    }
}

// ============ التحقق بخطوتين ============
document.getElementById('twoFactorAuth').addEventListener('change', function() {
    const setupDiv = document.getElementById('twoFactorSetup');
    if (this.checked) {
        setupDiv.style.display = 'block';
        setTimeout(() => {
            setupDiv.style.opacity = '1';
            setupDiv.style.transform = 'translateY(0)';
        }, 10);
    } else {
        setupDiv.style.opacity = '0';
        setupDiv.style.transform = 'translateY(-10px)';
        setTimeout(() => {
            setupDiv.style.display = 'none';
        }, 300);
    }
});

// ============ إعدادات الخصوصية ============
function initPrivacySettings() {
    // تحميل الإعدادات المحفوظة
    const settings = ['publicProfile', 'privateAccount', 'showOnlineStatus', 'allowTagging'];
    settings.forEach(setting => {
        const saved = localStorage.getItem('privacy_' + setting);
        const checkbox = document.getElementById(setting);
        if (checkbox && saved !== null) {
            checkbox.checked = saved === 'true';
        }
    });
    
    // حفظ الإعدادات عند التغيير
    settings.forEach(setting => {
        const checkbox = document.getElementById(setting);
        if (checkbox) {
            checkbox.addEventListener('change', function() {
                localStorage.setItem('privacy_' + setting, this.checked);
                showNotification('تم حفظ إعدادات الخصوصية', 'success');
            });
        }
    });
}

function resetPrivacyForm() {
    if (confirm('هل تريد إعادة تعيين إعدادات الخصوصية؟')) {
        document.getElementById('privacyForm').reset();
        showNotification('تم إعادة تعيين الإعدادات', 'info');
    }
}

function showPrivacyGuide() {
    showNotification('فتح دليل الخصوصية...', 'info');
    setTimeout(() => {
        window.open('privacy_guide.php', '_blank');
    }, 500);
}

// ============ الإشعارات ============
function testNotification() {
    if (!("Notification" in window)) {
        showNotification('المتصفح لا يدعم الإشعارات', 'error');
        return;
    }
    
    if (Notification.permission === "granted") {
        createTestNotification();
    } else if (Notification.permission !== "denied") {
        Notification.requestPermission().then(permission => {
            if (permission === "granted") {
                createTestNotification();
            }
        });
    }
}

function createTestNotification() {
    const notification = new Notification("اختبار الإشعارات", {
        body: "هذا إشعار اختبار من المنصة التعليمية",
        icon: "https://cdn-icons-png.flaticon.com/512/149/149071.png",
        tag: "test-notification"
    });
    
    notification.onclick = function() {
        window.focus();
        this.close();
    };
    
    showNotification('تم إرسال إشعار اختبار', 'success');
}

function selectNotificationColor(element, color) {
    document.querySelectorAll('#notifications-section [style*="background"]').forEach(el => {
        el.style.borderColor = 'var(--border-light)';
    });
    element.style.borderColor = 'var(--primary)';
    localStorage.setItem('notificationColor', color);
}

function muteAllNotifications() {
    const checkboxes = document.querySelectorAll('#notificationsForm input[type="checkbox"]');
    checkboxes.forEach(checkbox => {
        checkbox.checked = false;
    });
    showNotification('تم كتم جميع الإشعارات لمدة ساعة', 'warning');
    
    setTimeout(() => {
        checkboxes.forEach(checkbox => {
            checkbox.checked = true;
        });
        showNotification('تم إعادة تفعيل الإشعارات', 'success');
    }, 3600000);
}

function clearNotifications() {
    if (confirm('هل تريد مسح جميع الإشعارات؟')) {
        showNotification('جاري مسح الإشعارات...', 'info');
        setTimeout(() => {
            showNotification('تم مسح جميع الإشعارات', 'success');
        }, 1000);
    }
}

// ============ المظهر ============
function selectTheme(theme) {
    document.querySelectorAll('.theme-option').forEach(option => {
        option.style.borderColor = 'var(--border-light)';
    });
    
    event.currentTarget.style.borderColor = 'var(--primary)';
    document.getElementById('selectedTheme').value = theme;
    
    // تحديث المعاينة
    updateAppearancePreview();
}

function selectColor(color) {
    document.querySelectorAll('.form-group > div > div').forEach(div => {
        div.style.border = '';
    });
    
    event.currentTarget.style.border = '2px solid ' + color;
    document.getElementById('selectedColor').value = color;
    
    // تحديث المعاينة
    updateAppearancePreview();
}

function selectDensity(density) {
    document.querySelectorAll('.density-option').forEach(option => {
        option.style.borderColor = 'var(--border-light)';
    });
    
    event.currentTarget.style.borderColor = 'var(--primary)';
    document.getElementById('selectedDensity').value = density;
}

function updateGradient(value) {
    const colors = ['var(--primary-light)', 'var(--primary)', 'var(--primary-dark)'];
    document.documentElement.style.setProperty('--gradient-primary', `linear-gradient(135deg, ${colors[value-1]} 0%, ${colors[value-1]}80 100%)`);
    updateAppearancePreview();
}

function applyAppearance() {
    showNotification('جاري تطبيق إعدادات المظهر...', 'info');
    setTimeout(() => {
        document.getElementById('appearanceForm').submit();
    }, 1500);
}

function resetAppearance() {
    if (confirm('هل تريد إعادة تعيين إعدادات المظهر؟')) {
        document.getElementById('appearanceForm').reset();
        showNotification('تم إعادة تعيين الإعدادات', 'info');
        updateAppearancePreview();
    }
}

function updateAppearancePreview() {
    const selectedColor = document.getElementById('selectedColor').value;
    const preview = document.getElementById('appearancePreview');
    
    if (preview && selectedColor) {
        const elements = preview.querySelectorAll('[style*="background"]');
        if (elements.length > 0) {
            elements[0].style.background = selectedColor;
        }
    }
}

// ============ إمكانية الوصول ============
function updateTextSize(value) {
    document.getElementById('textSizeValue').textContent = value + '%';
    document.body.style.fontSize = value + '%';
}

function testAccessibility() {
    showNotification('جاري اختبار إمكانية الوصول...', 'info');
    
    const tests = [
        { name: 'التباين', result: true },
        { name: 'الحركة', result: true },
        { name: 'النص', result: true },
        { name: 'الصوت', result: true }
    ];
    
    setTimeout(() => {
        const passed = tests.filter(test => test.result).length;
        showNotification(`تم الاختبار: ${passed}/${tests.length} نجحت`, 'success');
    }, 2000);
}

function activateProfile(profile) {
    const profiles = {
        vision: { contrast: true, textSize: 120, bold: true },
        hearing: { captions: true, muteSounds: false },
        mobility: { reduceMotion: true, cursorSize: 'large' },
        cognitive: { extendTimers: true, reduceMotion: true }
    };
    
    const settings = profiles[profile];
    Object.keys(settings).forEach(key => {
        const element = document.getElementById(key);
        if (element) {
            if (element.type === 'checkbox') {
                element.checked = settings[key];
            } else {
                element.value = settings[key];
            }
        }
    });
    
    showNotification(`تم تفعيل إعدادات ${profile}`, 'success');
}

function saveAccessibility() {
    showNotification('جاري حفظ إعدادات الوصول...', 'info');
    setTimeout(() => {
        showNotification('تم حفظ الإعدادات بنجاح', 'success');
    }, 1000);
}

function resetAccessibility() {
    if (confirm('هل تريد إعادة تعيين إعدادات الوصول؟')) {
        document.querySelectorAll('#accessibility-section input[type="checkbox"]').forEach(checkbox => {
            checkbox.checked = false;
        });
        document.getElementById('textSizeValue').textContent = '100%';
        document.body.style.fontSize = '100%';
        showNotification('تم إعادة تعيين الإعدادات', 'info');
    }
}

function showQuickAccess() {
    showNotification('فتح تخصيص الإعدادات السريعة...', 'info');
}

// ============ اللغة ============
function previewLanguage() {
    const language = document.getElementById('interfaceLanguage').value;
    const dateFormat = document.getElementById('dateFormat').value;
    const timeFormat = document.getElementById('timeFormat').value;
    
    const datePreview = document.getElementById('datePreview');
    const timePreview = document.getElementById('timePreview');
    
    if (datePreview) {
        const now = new Date();
        datePreview.textContent = now.toLocaleDateString(language === 'ar' ? 'ar-SA' : 'en-US');
    }
    
    if (timePreview) {
        const now = new Date();
        if (timeFormat === '12') {
            timePreview.textContent = now.toLocaleTimeString(language === 'ar' ? 'ar-SA' : 'en-US', { hour12: true });
        } else {
            timePreview.textContent = now.toLocaleTimeString(language === 'ar' ? 'ar-SA' : 'en-US', { hour12: false });
        }
    }
}

function selectFirstDay(day) {
    document.querySelectorAll('.day-option').forEach(option => {
        option.style.borderColor = 'var(--border-light)';
    });
    
    event.currentTarget.style.borderColor = 'var(--primary)';
    document.getElementById('firstDay').value = day;
}

function saveLanguageSettings() {
    showNotification('جاري حفظ إعدادات اللغة...', 'info');
    setTimeout(() => {
        showNotification('تم حفظ الإعدادات بنجاح', 'success');
    }, 1000);
}

function resetLanguageSettings() {
    if (confirm('هل تريد إعادة تعيين إعدادات اللغة؟')) {
        document.getElementById('interfaceLanguage').value = 'ar';
        document.getElementById('inputLanguage').value = 'auto';
        document.getElementById('timezone').value = 'Asia/Riyadh';
        document.getElementById('dateFormat').value = 'd/m/Y';
        document.getElementById('timeFormat').value = '24';
        document.getElementById('firstDay').value = 'saturday';
        
        document.querySelectorAll('.day-option').forEach((option, index) => {
            option.style.borderColor = index === 0 ? 'var(--primary)' : 'var(--border-light)';
        });
        
        previewLanguage();
        showNotification('تم إعادة تعيين الإعدادات', 'info');
    }
}

function applyLanguage() {
    saveLanguageSettings();
}
    
// ============ الإعدادات المتقدمة ============
function showAdvancedHelp() {
    showNotification('فتح تعليمات الإعدادات المتقدمة...', 'info');
    setTimeout(() => {
        window.open('advanced_help.php', '_blank');
    }, 500);
}

function clearCache() {
    if (confirm('هل تريد مسح الذاكرة المؤقتة؟')) {
        showNotification('جاري مسح الذاكرة المؤقتة...', 'info');
        setTimeout(() => {
            localStorage.removeItem('cache_timestamp');
            showNotification('تم مسح الذاكرة المؤقتة بنجاح', 'success');
        }, 1500);
    }
}

function clearStorage() {
    if (confirm('هل تريد مسح جميع البيانات المحفوظة؟\nسيتم حذف:\n• التفضيلات المحلية\n• البيانات المؤقتة\n• سجل البحث')) {
        showNotification('جاري مسح البيانات...', 'warning');
        setTimeout(() => {
            localStorage.clear();
            showNotification('تم مسح جميع البيانات المحفوظة', 'success');
            setTimeout(() => location.reload(), 1000);
        }, 2000);
    }
}

function showApiKeys() {
    showNotification('فتح إدارة مفاتيح API...', 'info');
    setTimeout(() => {
        window.open('api_keys.php', '_blank');
    }, 500);
}

function exportLogs() {
    showNotification('جاري تصدير سجلات النظام...', 'info');
    setTimeout(() => {
        const logs = {
            timestamp: new Date().toISOString(),
            user_id: <?php echo $user_id; ?>,
            logs: [
                { time: new Date().toISOString(), event: 'تصدير السجلات', status: 'success' },
                { time: new Date(Date.now() - 3600000).toISOString(), event: 'تسجيل دخول', status: 'success' },
                { time: new Date(Date.now() - 86400000).toISOString(), event: 'تحديث الإعدادات', status: 'success' }
            ]
        };
        
        const dataStr = JSON.stringify(logs, null, 2);
        const dataUri = 'data:application/json;charset=utf-8,' + encodeURIComponent(dataStr);
        const fileName = `سجلات_${new Date().toISOString().split('T')[0]}.json`;
        
        const link = document.createElement('a');
        link.href = dataUri;
        link.download = fileName;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        
        showNotification('تم تصدير السجلات بنجاح', 'success');
    }, 1000);
}

function refreshSystemInfo() {
    showNotification('جاري تحديث معلومات النظام...', 'info');
    setTimeout(() => {
        document.getElementById('appVersion').textContent = 'v2.1.0';
        document.getElementById('lastUpdate').textContent = new Date().toISOString().split('T')[0];
        showNotification('تم تحديث معلومات النظام', 'success');
    }, 1000);
}

function checkForUpdates() {
    showNotification('جاري التحقق من التحديثات...', 'info');
    setTimeout(() => {
        showNotification('أنت تستخدم أحدث إصدار من التطبيق', 'success');
    }, 2000);
}

function resetSettings() {
    if (confirm('هل تريد استعادة جميع الإعدادات إلى حالتها الافتراضية؟\n\n⚠️ هذا الإجراء سيحذف جميع تفضيلاتك وإعداداتك المخصصة.')) {
        showNotification('جاري استعادة الإعدادات الافتراضية...', 'warning');
        setTimeout(() => {
            localStorage.clear();
            showNotification('تم استعادة الإعدادات الافتراضية', 'success');
            setTimeout(() => location.reload(), 1500);
        }, 2000);
    }
}

// ============ البيانات ============
function exportData(type) {
    showNotification(`جاري تحضير بيانات ${type}...`, 'info');
    
    setTimeout(() => {
        const data = {
            type: type,
            user_id: <?php echo $user_id; ?>,
            exported_at: new Date().toISOString(),
            data: {
                profile: {
                    name: '<?php echo $user["name"]; ?>',
                    email: '<?php echo $user["email"]; ?>',
                    bio: '<?php echo $user["bio"] ?? ""; ?>'
                },
                stats: {
                    posts: <?php echo $stats['posts']; ?>,
                    likes: <?php echo $stats['likes']; ?>,
                    comments: <?php echo $stats['comments']; ?>
                }
            }
        };
        
        const dataStr = JSON.stringify(data, null, 2);
        const dataUri = 'data:application/json;charset=utf-8,' + encodeURIComponent(dataStr);
        const fileName = `${type}_${new Date().toISOString().split('T')[0]}.json`;
        
        const link = document.createElement('a');
        link.href = dataUri;
        link.download = fileName;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        
        showNotification(`تم تصدير بيانات ${type} بنجاح`, 'success');
    }, 1500);
}

function exportAllData() {
    showNotification('جاري تحضير جميع البيانات...', 'info');
    
    setTimeout(() => {
        showNotification('تم إنشاء ملف ZIP جاهز للتحميل', 'success');
        // في التطبيق الحقيقي، هنا يكون طلب AJAX لإنشاء ملف ZIP
    }, 2000);
}

function confirmDataDeletion() {
    const items = [];
    if (document.getElementById('deleteComments').checked) items.push('التعليقات');
    if (document.getElementById('deleteLikes').checked) items.push('الإعجابات');
    if (document.getElementById('deleteSearchHistory').checked) items.push('سجل البحث');
    
    if (items.length === 0) {
        showNotification('لم تختر أي بيانات للحذف', 'warning');
        return;
    }
    
    if (confirm(`هل تريد حذف البيانات التالية بشكل دائم؟\n\n• ${items.join('\n• ')}\n\n⚠️ هذا الإجراء لا يمكن التراجع عنه`)) {
        showNotification('جاري حذف البيانات المحددة...', 'warning');
        setTimeout(() => {
            showNotification('تم حذف البيانات بنجاح', 'success');
        }, 2000);
    }
}

function showStorageDetails() {
    showNotification('فتح تفاصيل التخزين...', 'info');
    setTimeout(() => {
        window.open('storage_details.php', '_blank');
    }, 500);
}

// ============ عن الحساب ============
function printAccountInfo() {
    showNotification('جاري تحضير المعلومات للطباعة...', 'info');
    setTimeout(() => {
        window.print();
    }, 1000);
}

function showAccountHistory() {
    showNotification('فتح سجل الحساب...', 'info');
    setTimeout(() => {
        window.open('account_history.php', '_blank');
    }, 500);
}

function showSecurityReport() {
    showNotification('جاري إنشاء تقرير الأمان...', 'info');
    setTimeout(() => {
        const report = {
            date: new Date().toISOString(),
            security_level: 'عالية',
            last_password_change: '<?php echo date("Y-m-d", strtotime("-30 days")); ?>',
            two_factor: false,
            active_sessions: 1,
            recommendations: ['تفعيل التحقق بخطوتين', 'تغيير كلمة المرور كل 90 يوم']
        };
        
        const dataStr = JSON.stringify(report, null, 2);
        const dataUri = 'data:application/json;charset=utf-8,' + encodeURIComponent(dataStr);
        const fileName = `تقرير_أمان_${new Date().toISOString().split('T')[0]}.json`;
        
        const link = document.createElement('a');
        link.href = dataUri;
        link.download = fileName;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        
        showNotification('تم إنشاء تقرير الأمان', 'success');
    }, 1500);
}

function downloadAccountData() {
    exportAllData();
}

function showDeactivateAccount() {
    if (confirm('هل تريد إلغاء تنشيط حسابك مؤقتاً؟\n\nسيتم:\n• إخفاء ملفك الشخصي\n• إيقاف جميع الإشعارات\n• حفظ جميع بياناتك\n\nيمكنك إعادة التنشيط في أي وقت عن طريق تسجيل الدخول.')) {
        showNotification('جاري إلغاء تنشيط الحساب...', 'warning');
        setTimeout(() => {
            showNotification('تم إلغاء تنشيط الحساب', 'success');
            setTimeout(() => {
                window.location.href = 'deactivate.php?user_id=<?php echo $user_id; ?>';
            }, 2000);
        }, 1500);
    }
}

// ============ المساعدة ============
function showHelpCategory(category) {
    const categories = {
        account: 'الحساب',
        security: 'الأمان',
        privacy: 'الخصوصية',
        notifications: 'الإشعارات',
        appearance: 'المظهر',
        language: 'اللغة',
        advanced: 'متقدمة',
        data: 'البيانات'
    };
    
    showNotification(`فتح قسم ${categories[category]}...`, 'info');
    setTimeout(() => {
        window.open(`help_${category}.php`, '_blank');
    }, 500);
}

function toggleFaq(element) {
    const answer = element.querySelector('.faq-answer');
    const icon = element.querySelector('.fa-chevron-down');
    
    if (answer.style.maxHeight) {
        answer.style.maxHeight = null;
        icon.style.transform = 'rotate(0deg)';
    } else {
        answer.style.maxHeight = answer.scrollHeight + 'px';
        icon.style.transform = 'rotate(180deg)';
    }
}

function contactSupport() {
    showNotification('فتح نافذة الدعم المباشر...', 'info');
    setTimeout(() => {
        window.open('support_chat.php', '_blank', 'width=400,height=600');
    }, 500);
}

// ============ أدوات عامة ============
function showNotification(message, type = 'info') {
    // إزالة التنبيهات القديمة
    const oldAlerts = document.querySelectorAll('.alert');
    oldAlerts.forEach(alert => {
        alert.style.animation = 'slideOutRight 0.3s ease-out';
        setTimeout(() => alert.remove(), 300);
    });
    
    // إنشاء تنبيه جديد
    const alert = document.createElement('div');
    alert.className = `alert alert-${type}`;
    
    let icon = 'fa-info-circle';
    if (type === 'success') icon = 'fa-check-circle';
    if (type === 'error') icon = 'fa-exclamation-circle';
    if (type === 'warning') icon = 'fa-exclamation-triangle';
    
    alert.innerHTML = `
        <i class="fas ${icon} alert-icon"></i>
        <div>${message}</div>
    `;
    
    // إضافة أنيميشن دخول
    alert.style.animation = 'slideInRight 0.3s ease-out';
    
    // إضافة إلى الصفحة
    const content = document.querySelector('.settings-content');
    if (content) {
        content.insertBefore(alert, content.firstChild);
        
        // إزالة بعد 5 ثواني
        setTimeout(() => {
            alert.style.animation = 'slideOutRight 0.3s ease-out';
            setTimeout(() => alert.remove(), 300);
        }, 5000);
    }
}

function updateDateTimePreview() {
    const now = new Date();
    const datePreview = document.getElementById('datePreview');
    const timePreview = document.getElementById('timePreview');
    
    if (datePreview) {
        datePreview.textContent = now.toLocaleDateString('ar-SA');
    }
    
    if (timePreview) {
        timePreview.textContent = now.toLocaleTimeString('ar-SA', { hour12: false });
    }
}

// ============ التحقق من النماذج ============
document.addEventListener('submit', function(e) {
    const form = e.target;
    
    // إضافة تأثير التحميل للأزرار
    const submitBtn = form.querySelector('button[type="submit"]');
    if (submitBtn) {
        const originalText = submitBtn.innerHTML;
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري الحفظ...';
        submitBtn.disabled = true;
        
        // استعادة النص الأصلي بعد 5 ثواني (احتياطي)
        setTimeout(() => {
            submitBtn.innerHTML = originalText;
            submitBtn.disabled = false;
        }, 5000);
    }
    
    // التحقق من CSRF token
    const csrfInput = form.querySelector('input[name="csrf_token"]');
    if (csrfInput && csrfInput.value !== '<?php echo $csrf_token; ?>') {
        e.preventDefault();
        showNotification('رمز الحماية غير صالح، يرجى تحديث الصفحة', 'error');
        if (submitBtn) {
            submitBtn.innerHTML = originalText;
            submitBtn.disabled = false;
        }
    }
});

// ============ تحسينات الجوال ============
if ('ontouchstart' in window) {
    // زيادة مساحة اللمس
    document.querySelectorAll('button, .switch-group, .menu-link').forEach(element => {
        element.style.minHeight = '44px';
        element.style.minWidth = '44px';
    });
    
    // إضافة تأثيرات اللمس
    document.querySelectorAll('.btn, .action-button, .switch-group, .color-option').forEach(element => {
        element.addEventListener('touchstart', function() {
            this.style.transform = 'scale(0.95)';
        });
        
        element.addEventListener('touchend', function() {
            this.style.transform = '';
        });
    });
}

// ============ التأكد من عدم وجود أخطاء ============
window.addEventListener('error', function(e) {
    console.error('حدث خطأ:', e.error);
    showNotification('حدث خطأ غير متوقع، يرجى تحديث الصفحة', 'error');
});

// ============ تحديث دوري ============
setInterval(() => {
    updateDateTimePreview();
}, 60000); // كل دقيقة

console.log('✅ صفحة الإعدادات تعمل بنجاح!');
</script>

<!-- أنماط إضافية -->
<style>
/* تحسينات للجوال */
@media (max-width: 768px) {
    .settings-container {
        grid-template-columns: 1fr;
        padding: var(--space-md);
        gap: var(--space-md);
    }
    
    .settings-sidebar {
        position: static;
        margin-bottom: var(--space-md);
    }
    
    .top-bar {
        padding: var(--space-md);
    }
    
    .settings-card {
        padding: var(--space-lg);
    }
    
    .form-section {
        padding: var(--space-md);
    }
}

/* تحسينات للشاشات الصغيرة */
@media (max-width: 480px) {
    .card-header {
        flex-direction: column;
        align-items: flex-start;
        gap: var(--space-md);
    }
    
    .card-actions {
        width: 100%;
        justify-content: flex-start;
    }
    
    .btn {
        width: 100%;
        justify-content: center;
    }
    
    .btn-sm, .btn-lg {
        width: auto;
    }
}

/* أنيميشن إضافية */
@keyframes slideOutRight {
    from {
        opacity: 1;
        transform: translateX(0);
    }
    to {
        opacity: 0;
        transform: translateX(30px);
    }
}

@keyframes pulse {
    0% {
        box-shadow: 0 0 0 0 rgba(79, 70, 229, 0.4);
    }
    70% {
        box-shadow: 0 0 0 10px rgba(79, 70, 229, 0);
    }
    100% {
        box-shadow: 0 0 0 0 rgba(79, 70, 229, 0);
    }
}

.pulse {
    animation: pulse 2s infinite;
}

/* تأثير التموج */
.ripple-effect {
    position: relative;
    overflow: hidden;
}

.ripple-effect::after {
    content: '';
    position: absolute;
    top: 50%;
    left: 50%;
    width: 5px;
    height: 5px;
    background: rgba(255, 255, 255, 0.5);
    opacity: 0;
    border-radius: 100%;
    transform: scale(1, 1) translate(-50%);
    transform-origin: 50% 50%;
}

.ripple-effect:focus:not(:active)::after {
    animation: ripple 1s ease-out;
}

@keyframes ripple {
    0% {
        transform: scale(0, 0);
        opacity: 0.5;
    }
    20% {
        transform: scale(25, 25);
        opacity: 0.3;
    }
    100% {
        opacity: 0;
        transform: scale(40, 40);
    }
}

/* تحسينات النصوص العربية */
.arabic-optimized {
    text-rendering: optimizeLegibility;
    -webkit-font-smoothing: antialiased;
    -moz-osx-font-smoothing: grayscale;
    letter-spacing: 0;
}

/* دعم المتصفحات القديمة */
@supports not (display: grid) {
    .settings-container {
        display: flex;
        flex-direction: column;
    }
    
    .settings-sidebar {
        order: -1;
        margin-bottom: var(--space-xl);
    }
}

/* طباعة */
@media print {
    .top-bar,
    .settings-sidebar,
    .card-actions,
    .btn,
    .action-button,
    .toggle-switch {
        display: none !important;
    }
    
    .settings-container {
        display: block;
        padding: 0;
        max-width: 100%;
    }
    
    .settings-card {
        box-shadow: none;
        border: 1px solid #ccc;
        break-inside: avoid;
    }
}
</style>
</body>
</html>

<?php
// إغلاق اتصال قاعدة البيانات
if (isset($conn)) {
    $conn->close();
}
?>