<?php
session_start();
include 'db.php';

function sendJson($status, $message = '') {
    header('Content-Type: application/json');
    echo json_encode(['status' => $status, 'message' => $message]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // قراءة البيانات (JSON أو POST التقليدي)
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);
    
    if (!$data) {
        $data = $_POST;
    }

    if (isset($data['email']) && isset($data['password'])) {
        $email = trim($conn->real_escape_string($data['email']));
        $password = $data['password'];

        if (empty($email) || empty($password)) {
            sendJson('error', 'جميع الحقول مطلوبة');
        }

        // البحث عن المستخدم
        $stmt = $conn->prepare("SELECT id, password, name FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $user = $result->fetch_assoc();
            
            // التحقق من كلمة المرور
            if (password_verify($password, $user['password'])) {
                // تسجيل الدخول
                $_SESSION['user_id'] = $user['id'];
                sendJson('success', 'تم تسجيل الدخول بنجاح');
            } else {
                sendJson('error', 'كلمة المرور غير صحيحة');
            }
        } else {
            sendJson('error', 'البريد الإلكتروني أو كلمة المرور غير صحيحة');
        }
    } else {
        sendJson('error', 'بيانات غير صحيحة');
    }
}
?>