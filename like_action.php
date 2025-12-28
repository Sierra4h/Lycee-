<?php
session_start();
include 'db.php';

// CSRF بسيط
if (!isset($_SESSION['csrf'])) {
    $_SESSION['csrf'] = session_id();
}

if (!isset($_SESSION['user_id'])) {
    die("error");
}

// التحقق من CSRF
if (!isset($_POST['csrf']) || $_POST['csrf'] != $_SESSION['csrf']) {
    die("error");
}

if (isset($_POST['post_id']) && isset($_POST['action'])) {
    $user_id = $_SESSION['user_id'];
    $post_id = intval($_POST['post_id']);
    $action = $_POST['action']; // 'add' or 'remove'

    if ($action === 'add') {
        // التحقق من عدم الإعجاب مسبقاً
        $check = $conn->query("SELECT id FROM likes WHERE user_id = $user_id AND post_id = $post_id");
        if ($check->num_rows == 0) {
            $conn->query("INSERT INTO likes (user_id, post_id) VALUES ($user_id, $post_id)");
            echo "success";
        } else {
            echo "already_liked";
        }
        
    } elseif ($action === 'remove') {
        // حذف الإعجاب
        $conn->query("DELETE FROM likes WHERE user_id = $user_id AND post_id = $post_id");
        echo "success";
    }
    exit;
}

echo "error";
?>