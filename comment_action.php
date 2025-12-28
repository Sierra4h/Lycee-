<?php
session_start();
include 'db.php';
header('Content-Type: application/json');
// CSRF بسيط
if (!isset($_SESSION['csrf'])) {
    $_SESSION['csrf'] = session_id();
}

if (!isset($_SESSION['user_id'])) {
    die("غير مصرح لك");
}

$user_id = $_SESSION['user_id'];

// --- 1. جلب التعليقات ---
if (isset($_POST['get_comments'])) {
    $post_id = intval($_POST['get_comments']);
    
    $sql = "SELECT c.*, u.name, u.avatar 
            FROM comments c 
            JOIN users u ON c.user_id = u.id 
            WHERE c.post_id = $post_id 
            ORDER BY c.id ASC";
    
    $result = $conn->query($sql);
    $comments = array();
    
    while ($row = $result->fetch_assoc()) {
        $comments[] = $row;
    }
    
    echo json_encode(array('comments' => $comments));
    exit;
}

// --- 2. إضافة تعليق ---
if (isset($_POST['post_id']) && isset($_POST['content'])) {
    // التحقق من CSRF
    if (!isset($_POST['csrf']) || $_POST['csrf'] != $_SESSION['csrf']) {
        die("خطأ في التحقق من الأمان");
    }
    
    $post_id = intval($_POST['post_id']);
    $content = trim($_POST['content']);
    
    if (empty($content)) {
        die("يرجى كتابة تعليق");
    }
    
    $content = mysqli_real_escape_string($conn, $content);
    $sql = "INSERT INTO comments (user_id, post_id, content) VALUES ('$user_id', '$post_id', '$content')";
    
    if ($conn->query($sql)) {
        echo "success";
    } else {
        echo "error";
    }
    exit;
}

// --- 3. حذف تعليق ---
if (isset($_POST['delete_comment_id'])) {
    $comment_id = intval($_POST['delete_comment_id']);
    
    $sql = "DELETE FROM comments WHERE id = $comment_id AND user_id = $user_id";
    
    if ($conn->query($sql)) {
        echo "success";
    } else {
        echo "error";
    }
    exit;
}

// --- 4. تعديل تعليق ---
if (isset($_POST['edit_comment_id']) && isset($_POST['content'])) {
    $comment_id = intval($_POST['edit_comment_id']);
    $content = trim($_POST['content']);
    
    $content = mysqli_real_escape_string($conn, $content);
    $sql = "UPDATE comments SET content = '$content' WHERE id = $comment_id AND user_id = $user_id";
    
    if ($conn->query($sql)) {
        echo "success";
    } else {
        echo "error";
    }
    exit;
}

// إذا لم يكن هناك طلب معروف
echo "invalid_request";
exit;
?>