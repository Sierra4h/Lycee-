<?php
// install.php - ملف إنشاء الجداول
// البيانات مستخرجة من الصورة بدقة

 $host = "sql310.infinityfree.com";
 $user = "if0_40760990";
 $pass = "killer4h";
 $dbname = "if0_40760990_school";

// الاتصال بقاعدة البيانات
 $conn = new mysqli($host, $user, $pass, $dbname);

// التحقق من الاتصال
if ($conn->connect_error) {
    die("فشل الاتصال بقاعدة البيانات: " . $conn->connect_error);
}

// 1. إنشاء جدول المستخدمين (users)
 $sql_users = "CREATE TABLE IF NOT EXISTS users (
    id INT(6) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    reg_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)";

// 2. إنشاء جدول المنشورات (posts)
 $sql_posts = "CREATE TABLE IF NOT EXISTS posts (
    id INT(6) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT(6) UNSIGNED,
    content TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
)";

// تنفيذ الأوامر
if ($conn->query($sql_users) === TRUE && $conn->query($sql_posts) === TRUE) {
    echo "<h1 style='color:green; font-family:sans-serif; text-align:center; direction:rtl;'>
    ✅ تم إنشاء قاعدة البيانات بنجاح!
    </h1>
    <p style='text-align:center; font-family:sans-serif;'>
    الجداول جاهزة الآن، يمكنك الذهاب للصفحة الرئيسية.
    </p>
    <div style='text-align:center;'>
    <a href='index.php' style='background:#1877f2; color:white; padding:10px 20px; text-decoration:none; border-radius:5px;'>الذهاب للرئيسية</a>
    </div>
    <hr>
    <p style='text-align:center; color:red; font-size:12px;'>نصيحة: احذف ملف install.php من الموقع بعد الانتهاء.</p>
";
} else {
    echo "خطأ في إنشاء الجداول: " . $conn->error;
}

 $conn->close();
?>