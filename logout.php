<?php
session_start();
// تدمير الجلسة بالكامل
session_destroy();

// إلغاء كوكي المتصفح المرتبطة بالجلسة (مهم جداً لمنع التعليق)
if (isset($_COOKIE[session_name()])) {
    setcookie(session_name(), '', time() - 42000, '/');
    unset($_COOKIE[session_name()]);
}

// التوجيه للرئيسية
header("Location: home.php");
exit;
?>