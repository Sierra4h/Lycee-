<?php
// منع الوصول المباشر
if (basename($_SERVER['PHP_SELF']) === basename(__FILE__)) {
    http_response_code(403);
    exit('Access denied');
}

// معلومات الاتصال
$host = "sql310.infinityfree.com";
$user = "if0_40760990";
$pass = "killer4h";
$dbname = "if0_40760990_school";

// الاتصال
$conn = new mysqli($host, $user, $pass, $dbname);

// التحقق من الاتصال
if ($conn->connect_error) {
    error_log("Connection failed: " . $conn->connect_error);
    // استمرار العمل بدون اتصال بقاعدة البيانات
    $conn = null;
} else {
    // ضبط الترميز لدعم العربية
    $conn->set_charset("utf8mb4");
}

// دوال مساعدة بسيطة جداً للإعدادات
function get_user_setting($conn, $user_id, $category, $key) {
    if (!$conn || !$user_id) return null;
    
    $stmt = $conn->prepare("SELECT setting_value FROM user_settings WHERE user_id = ? AND category = ? AND setting_key = ?");
    $stmt->bind_param("iss", $user_id, $category, $key);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        return $row['setting_value'];
    }
    
    return null;
}

function save_user_setting($conn, $user_id, $category, $key, $value) {
    if (!$conn || !$user_id) return false;
    
    $stmt = $conn->prepare("INSERT INTO user_settings (user_id, category, setting_key, setting_value) 
                            VALUES (?, ?, ?, ?)
                            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    $stmt->bind_param("isss", $user_id, $category, $key, $value);
    return $stmt->execute();
}

function get_default_settings($conn, $category = null) {
    if (!$conn) return [];
    
    $sql = "SELECT * FROM default_settings";
    if ($category) {
        $sql .= " WHERE category = ? ORDER BY sort_order";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $category);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        $result = $conn->query($sql . " ORDER BY category, sort_order");
    }
    
    $settings = [];
    while ($row = $result->fetch_assoc()) {
        $settings[] = $row;
    }
    
    return $settings;
}
?>