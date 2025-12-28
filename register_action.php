<?php
session_start();
require 'db.php';

header('Content-Type: application/json');

// دالة موحدة للرد
function sendJson($status, $message = '') {
    echo json_encode([
        'status' => $status,
        'message' => $message
    ]);
    exit;
}

// قراءة البيانات (JSON أو POST)
$data = json_decode(file_get_contents('php://input'), true);
if (!$data) {
    $data = $_POST;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendJson('error', 'طلب غير صالح');
}

/* =========================
   1) التحقق السريع (AJAX)
========================= */
if (isset($data['check_only'], $data['val'])) {

    $field = $data['check_only'];
    $val   = trim($data['val']);
    
    // استعلام محمي باستخدام prepared statements
    if ($field === 'name') {
        $stmt = $conn->prepare("SELECT id FROM users WHERE name = ? LIMIT 1");
        $stmt->bind_param("s", $val);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) sendJson('exists');
    }

    if ($field === 'email') {
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $val);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) sendJson('exists');
    }

    sendJson('ok');
}

/* =========================
   2) التسجيل الفعلي
========================= */
if (
    empty($data['name']) ||
    empty($data['email']) ||
    empty($data['password'])
) {
    sendJson('error', 'جميع الحقول مطلوبة');
}

$name     = trim($data['name']);
$email    = trim($data['email']);
$password = $data['password'];

// التحقق من صحة البريد الإلكتروني
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    sendJson('email_invalid', 'صيغة البريد الإلكتروني غير صحيحة');
}

// التحقق من قوة كلمة المرور (8 أحرف على الأقل، حرف كبير ورقم)
if (!preg_match('/^(?=.*[A-Z])(?=.*\d).{8,}$/', $password)) {
    sendJson('weak_password', 'كلمة المرور لا تستوفي الشروط المطلوبة');
}

// فحص طول الاسم
if (strlen($name) < 6) {
    sendJson('name_short', 'الاسم يجب أن يكون 6 أحرف على الأقل');
}

// منع التكرار باستخدام prepared statements
$stmt = $conn->prepare("SELECT id FROM users WHERE name = ? LIMIT 1");
$stmt->bind_param("s", $name);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows > 0) {
    sendJson('name_exists', 'هذا الاسم مستخدم بالفعل');
}

$stmt = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
$stmt->bind_param("s", $email);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows > 0) {
    sendJson('email_exists', 'هذا البريد مسجل مسبقًا');
}

// إعداد البيانات
$color  = '#2563eb';
$default_avatar = 'default.png';

// تشفير كلمة المرور
$hashed = password_hash($password, PASSWORD_BCRYPT);

// الإدخال باستخدام prepared statement
$stmt = $conn->prepare("INSERT INTO users (name, email, password, color, avatar) VALUES (?, ?, ?, ?, ?)");
$stmt->bind_param("sssss", $name, $email, $hashed, $color, $default_avatar);

if (!$stmt->execute()) {
    // تسجيل الخطأ للتصحيح
    error_log("خطأ في التسجيل: " . $stmt->error);
    sendJson('error', 'فشل إدخال البيانات: ' . $stmt->error);
}

// تسجيل دخول مباشر
$_SESSION['user_id'] = $stmt->insert_id;
$_SESSION['user_name'] = $name;
$_SESSION['user_email'] = $email;

sendJson('success', 'تم التسجيل بنجاح');