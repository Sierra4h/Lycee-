<?php
// test_settings.php
session_start();
include 'db.php';

echo "<h3>اختبار نظام الإعدادات</h3>";

// 1. التحقق من الجداول
$tables = ['user_settings', 'settings_activity_log', 'ai_recommendations'];
foreach ($tables as $table) {
    $result = $conn->query("SHOW TABLES LIKE '$table'");
    echo $result->num_rows > 0 ? "✅ $table" : "❌ $table";
    echo "<br>";
}

// 2. اختبار حفظ إعداد
if (isset($_GET['test_save'])) {
    $user_id = 1; // غير هذا لرقم المستخدم الفعلي
    $key = 'test_setting';
    $value = 'test_value_' . time();
    
    $stmt = $conn->prepare("INSERT INTO user_settings (user_id, setting_key, setting_value) 
                           VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    $stmt->bind_param("isss", $user_id, $key, $value, $value);
    
    if ($stmt->execute()) {
        echo "✅ تم اختبار الحفظ بنجاح<br>";
    }
}

// 3. رابط الاختبار
echo '<br><a href="test_settings.php?test_save=1">اختبار حفظ إعداد</a>';
?>