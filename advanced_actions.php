<?php
session_start();
include 'db.php';

// CSRF حماية
if (!isset($_SESSION['csrf'])) {
    $_SESSION['csrf'] = session_id();
}

if (!isset($_SESSION['user_id'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'غير مصرح لك']);
    exit;
}

$user_id = $_SESSION['user_id'];

// التحقق من CSRF
if (!isset($_POST['csrf']) || $_POST['csrf'] != $_SESSION['csrf']) {
    echo json_encode(['success' => false, 'message' => 'رمز الحماية غير صالح']);
    exit;
}

// تحديد الإجراء المطلوب
$action = $_POST['action'] ?? '';

switch($action) {
    case 'delete_all_posts':
        // حذف جميع منشورات المستخدم
        $conn->begin_transaction();
        
        try {
            // حذف صور المنشورات أولاً
            $posts_result = $conn->query("SELECT id FROM posts WHERE user_id = $user_id");
            while($post = $posts_result->fetch_assoc()) {
                $img_res = $conn->query("SELECT image_path FROM post_images WHERE post_id = {$post['id']}");
                while($img = $img_res->fetch_assoc()) {
                    if (file_exists($img['image_path'])) {
                        @unlink($img['image_path']);
                    }
                }
                $conn->query("DELETE FROM post_images WHERE post_id = {$post['id']}");
            }
            
            // حذف المنشورات
            $conn->query("DELETE FROM posts WHERE user_id = $user_id");
            
            $conn->commit();
            echo json_encode(['success' => true, 'message' => 'تم حذف جميع المنشورات']);
        } catch (Exception $e) {
            $conn->rollback();
            echo json_encode(['success' => false, 'message' => 'حدث خطأ أثناء الحذف']);
        }
        break;
        
    case 'deactivate_account':
        // إلغاء تنشيط الحساب
        $stmt = $conn->prepare("UPDATE users SET account_status = 'deactivated' WHERE id = ?");
        $stmt->bind_param("i", $user_id);
        
        if ($stmt->execute()) {
            session_destroy();
            echo json_encode(['success' => true, 'message' => 'تم إلغاء تنشيط الحساب']);
        } else {
            echo json_encode(['success' => false, 'message' => 'حدث خطأ']);
        }
        break;
        
    case 'update_privacy':
        // تحديث إعدادات الخصوصية
        $private_mode = isset($_POST['private_mode']) ? 1 : 0;
        $email_notifications = isset($_POST['email_notifications']) ? 1 : 0;
        $public_profile = isset($_POST['public_profile']) ? 1 : 0;
        
        $stmt = $conn->prepare("UPDATE users SET is_private = ?, email_notifications = ?, public_profile = ? WHERE id = ?");
        $stmt->bind_param("iiii", $private_mode, $email_notifications, $public_profile, $user_id);
        
        if ($stmt->execute()) {
            echo json_encode(['success' => true, 'message' => 'تم تحديث الإعدادات']);
        } else {
            echo json_encode(['success' => false, 'message' => 'حدث خطأ']);
        }
        break;
        
    default:
        echo json_encode(['success' => false, 'message' => 'إجراء غير معروف']);
        break;
}
?>