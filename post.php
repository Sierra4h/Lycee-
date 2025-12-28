<?php
session_start();
include 'db.php';

date_default_timezone_set('Africa/Algiers');

// CSRF بسيط - استخدم رقم الجلسة فقط للاستضافة المجانية
if (!isset($_SESSION['csrf'])) {
    $_SESSION['csrf'] = session_id();
}

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$dz_time = date("Y-m-d H:i:s", time() - 3600);

// --- 1. حذف المنشور ---
if (isset($_GET['delete_post_id'])) {
    $post_id = intval($_GET['delete_post_id']);
    
    // حذف الصور أولاً
    $img_res = $conn->query("SELECT image_path FROM post_images WHERE post_id = $post_id");
    while($img_row = $img_res->fetch_assoc()) {
        if (file_exists($img_row['image_path'])) {
            @unlink($img_row['image_path']);
        }
    }
    
    // حذف المنشور
    $sql = "DELETE FROM posts WHERE id = $post_id AND (user_id = $user_id OR $user_id = 1)";
    if ($conn->query($sql)) {
        header("Location: home.php?msg=deleted");
    } else {
        header("Location: home.php?msg=error");
    }
    exit;
}

// --- 2. نشر أو تعديل منشور ---
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    
    // التحقق الأساسي من CSRF
    if (isset($_POST['csrf']) && $_POST['csrf'] != $_SESSION['csrf']) {
        die("خطأ في التحقق من الأمان");
    }
    
    $content = trim($_POST['content'] ?? '');
    
    // التحقق من وجود محتوى أو صور
    if (empty($content) && empty($_FILES['images'])) {
        die("يرجى كتابة محتوى أو إضافة صورة");
    }
    
    // 2.1 تعديل منشور
    if (isset($_POST['update_post_id'])) {
        $post_id = intval($_POST['update_post_id']);
        $content = mysqli_real_escape_string($conn, $content);
        
        $sql = "UPDATE posts SET content = '$content' WHERE id = $post_id AND user_id = $user_id";
        if ($conn->query($sql)) {
            header("Location: home.php?msg=updated");
        } else {
            header("Location: home.php?msg=error");
        }
        exit;
    }
    
    // 2.2 نشر منشور جديد
    $content = mysqli_real_escape_string($conn, $content);
    $sql = "INSERT INTO posts (user_id, content, created_at) VALUES ('$user_id', '$content', '$dz_time')";
    
    if ($conn->query($sql)) {
        $post_id = $conn->insert_id;
        
        // معالجة الصور
        if (!empty($_FILES['images']['name'][0])) {
            if (!is_dir('uploads/posts')) {
                mkdir('uploads/posts', 0777, true);
            }
            
            foreach ($_FILES['images']['tmp_name'] as $key => $tmp_name) {
                if ($_FILES['images']['error'][$key] == 0) {
                    $file_name = 'post_' . $post_id . '_' . time() . '_' . $key . '.jpg';
                    $file_path = 'uploads/posts/' . $file_name;
                    
                    // نقل الملف مباشرة بدون ضغط
                    if (move_uploaded_file($tmp_name, $file_path)) {
                        $conn->query("INSERT INTO post_images (post_id, image_path) VALUES ('$post_id', '$file_path')");
                    }
                }
            }
        }
        
        header("Location: home.php?msg=published");
    } else {
        header("Location: home.php?msg=error");
    }
    exit;
}

// إذا لم يكن هناك طلب معروف
header("Location: home.php");
exit;
?>