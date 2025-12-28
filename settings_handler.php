<?php
// settings_handler.php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id'])) {
    header('Content-Type: application/json');
    die(json_encode(['error' => 'Unauthorized']));
}

$user_id = $_SESSION['user_id'];
header('Content-Type: application/json');

// ============ دوال مساعدة ============
function saveUserSetting($conn, $user_id, $key, $value) {
    $value = is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : $value;
    
    $stmt = $conn->prepare("INSERT INTO user_settings (user_id, setting_key, setting_value) 
                           VALUES (?, ?, ?) 
                           ON DUPLICATE KEY UPDATE setting_value = ?, updated_at = NOW()");
    $stmt->bind_param("isss", $user_id, $key, $value, $value);
    return $stmt->execute();
}

function getUserSettings($conn, $user_id) {
    $settings = [];
    $stmt = $conn->prepare("SELECT setting_key, setting_value FROM user_settings WHERE user_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        // محاولة فك JSON إذا كانت القيمة مصفوفة
        $decoded = json_decode($row['setting_value'], true);
        $settings[$row['setting_key']] = json_last_error() === JSON_ERROR_NONE ? $decoded : $row['setting_value'];
    }
    
    return $settings;
}

function logActivity($conn, $user_id, $type, $details = '') {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    
    $stmt = $conn->prepare("INSERT INTO settings_activity_log 
                           (user_id, activity_type, ip_address, user_agent, details) 
                           VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param("issss", $user_id, $type, $ip, $user_agent, $details);
    return $stmt->execute();
}

// ============ معالجة الطلبات ============
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $response = ['success' => false, 'message' => ''];
    
    switch($action) {
        case 'save_settings':
            if (!isset($_POST['settings']) || !is_array($_POST['settings'])) {
                $response['message'] = 'بيانات غير صالحة';
                break;
            }
            
            $saved = 0;
            $changes = [];
            
            foreach ($_POST['settings'] as $key => $value) {
                // الحصول على القيمة القديمة
                $stmt = $conn->prepare("SELECT setting_value FROM user_settings WHERE user_id = ? AND setting_key = ?");
                $stmt->bind_param("is", $user_id, $key);
                $stmt->execute();
                $old_value = $stmt->get_result()->fetch_assoc()['setting_value'] ?? '';
                $stmt->close();
                
                // حفظ الإعداد
                if (saveUserSetting($conn, $user_id, $key, $value)) {
                    $saved++;
                    
                    // تسجيل التغيير إذا كان مختلفاً
                    if ($old_value != $value) {
                        $changes[] = [
                            'key' => $key,
                            'old' => $old_value,
                            'new' => $value
                        ];
                    }
                }
            }
            
            if ($saved > 0) {
                // تحديث وقت التعديل
                $conn->query("UPDATE users SET settings_updated_at = NOW() WHERE id = $user_id");
                
                // تسجيل النشاط
                $log_details = json_encode([
                    'count' => $saved,
                    'changes' => $changes
                ], JSON_UNESCAPED_UNICODE);
                
                logActivity($conn, $user_id, 'settings_saved', $log_details);
                
                $response['success'] = true;
                $response['message'] = "تم حفظ $saved إعدادات بنجاح";
                $response['saved_count'] = $saved;
                $response['changes'] = $changes;
            } else {
                $response['message'] = 'لم يتم حفظ أي إعدادات';
            }
            break;
            
        case 'export_settings':
            $settings = getUserSettings($conn, $user_id);
            
            $export_data = [
                'meta' => [
                    'exported_at' => date('Y-m-d H:i:s'),
                    'user_id' => $user_id,
                    'user_name' => $_SESSION['user_name'] ?? '',
                    'version' => '1.0'
                ],
                'settings' => $settings
            ];
            
            // تسجيل النشاط
            logActivity($conn, $user_id, 'settings_exported', json_encode(['count' => count($settings)]));
            
            $response['success'] = true;
            $response['message'] = 'تم تصدير الإعدادات';
            $response['data'] = $export_data;
            $response['download'] = [
                'filename' => 'settings_' . $user_id . '_' . date('Ymd_His') . '.json',
                'content' => json_encode($export_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            ];
            break;
            
        case 'import_settings':
            if (!isset($_FILES['settings_file']) || $_FILES['settings_file']['error'] !== UPLOAD_ERR_OK) {
                $response['message'] = 'لم يتم رفع الملف أو حدث خطأ';
                break;
            }
            
            $file_content = file_get_contents($_FILES['settings_file']['tmp_name']);
            $data = json_decode($file_content, true);
            
            if (!$data || !isset($data['settings'])) {
                $response['message'] = 'ملف غير صالح';
                break;
            }
            
            // حفظ نسخة احتياطية قبل الاستيراد
            $backup = getUserSettings($conn, $user_id);
            
            $conn->begin_transaction();
            $imported = 0;
            
            try {
                foreach ($data['settings'] as $key => $value) {
                    if (saveUserSetting($conn, $user_id, $key, $value)) {
                        $imported++;
                    }
                }
                
                $conn->commit();
                
                // تسجيل النشاط
                logActivity($conn, $user_id, 'settings_imported', json_encode([
                    'count' => $imported,
                    'backup_count' => count($backup)
                ]));
                
                $response['success'] = true;
                $response['message'] = "تم استيراد $imported إعدادات بنجاح";
                $response['imported_count'] = $imported;
                $response['backup'] = $backup;
                
            } catch (Exception $e) {
                $conn->rollback();
                $response['message'] = 'حدث خطأ أثناء الاستيراد: ' . $e->getMessage();
            }
            break;
            
        case 'reset_settings':
            if (!isset($_POST['confirm']) || $_POST['confirm'] !== 'yes') {
                $response['message'] = 'يجب تأكيد إعادة التعيين';
                break;
            }
            
            // حفظ نسخة احتياطية
            $backup = getUserSettings($conn, $user_id);
            
            // حذف جميع إعدادات المستخدم
            $stmt = $conn->prepare("DELETE FROM user_settings WHERE user_id = ?");
            $stmt->bind_param("i", $user_id);
            
            if ($stmt->execute()) {
                // تسجيل النشاط
                logActivity($conn, $user_id, 'settings_reset', json_encode([
                    'deleted_count' => count($backup),
                    'backup' => $backup
                ]));
                
                $response['success'] = true;
                $response['message'] = 'تم إعادة تعيين جميع الإعدادات';
                $response['deleted_count'] = count($backup);
                $response['backup'] = $backup;
            } else {
                $response['message'] = 'حدث خطأ أثناء إعادة التعيين';
            }
            break;
            
        case 'get_settings':
            $settings = getUserSettings($conn, $user_id);
            
            // جلب سجل النشاط الأخير
            $stmt = $conn->prepare("SELECT activity_type, details, created_at 
                                   FROM settings_activity_log 
                                   WHERE user_id = ? 
                                   ORDER BY created_at DESC 
                                   LIMIT 10");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $activities = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            
            $response['success'] = true;
            $response['settings'] = $settings;
            $response['activities'] = $activities;
            $response['count'] = count($settings);
            break;
            
        case 'get_stats':
            // عدد الإعدادات
            $stmt = $conn->prepare("SELECT COUNT(*) as count FROM user_settings WHERE user_id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $settings_count = $stmt->get_result()->fetch_assoc()['count'];
            
            // آخر تحديث
            $stmt = $conn->prepare("SELECT MAX(updated_at) as last_updated FROM user_settings WHERE user_id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $last_updated = $stmt->get_result()->fetch_assoc()['last_updated'];
            
            // عدد التوصيات النشطة
            $stmt = $conn->prepare("SELECT COUNT(*) as count FROM ai_recommendations 
                                   WHERE user_id = ? AND status = 'pending'");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $pending_recommendations = $stmt->get_result()->fetch_assoc()['count'];
            
            $response['success'] = true;
            $response['stats'] = [
                'settings_count' => (int)$settings_count,
                'last_updated' => $last_updated,
                'pending_recommendations' => (int)$pending_recommendations
            ];
            break;
            
        case 'apply_recommendation':
            if (!isset($_POST['recommendation_id']) || !isset($_POST['setting_key']) || !isset($_POST['value'])) {
                $response['message'] = 'بيانات غير مكتملة';
                break;
            }
            
            $recommendation_id = (int)$_POST['recommendation_id'];
            $setting_key = $_POST['setting_key'];
            $value = $_POST['value'];
            
            // تطبيق التوصية
            if (saveUserSetting($conn, $user_id, $setting_key, $value)) {
                // تحديث حالة التوصية
                $stmt = $conn->prepare("UPDATE ai_recommendations SET status = 'applied', applied_at = NOW() 
                                       WHERE id = ? AND user_id = ?");
                $stmt->bind_param("ii", $recommendation_id, $user_id);
                $stmt->execute();
                
                // تسجيل النشاط
                logActivity($conn, $user_id, 'recommendation_applied', json_encode([
                    'recommendation_id' => $recommendation_id,
                    'setting_key' => $setting_key,
                    'value' => $value
                ]));
                
                $response['success'] = true;
                $response['message'] = 'تم تطبيق التوصية بنجاح';
            } else {
                $response['message'] = 'فشل في تطبيق التوصية';
            }
            break;
            
        default:
            $response['message'] = 'إجراء غير معروف';
            break;
    }
    
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit;
}

// للطلبات GET
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = $_GET['action'] ?? '';
    
    switch($action) {
        case 'export_download':
            $settings = getUserSettings($conn, $user_id);
            
            $export_data = [
                'meta' => [
                    'exported_at' => date('Y-m-d H:i:s'),
                    'user_id' => $user_id,
                    'user_name' => $_SESSION['user_name'] ?? '',
                    'version' => '1.0'
                ],
                'settings' => $settings
            ];
            
            $filename = 'settings_' . $user_id . '_' . date('Ymd_His') . '.json';
            $content = json_encode($export_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
            
            // تسجيل النشاط
            logActivity($conn, $user_id, 'export_downloaded', json_encode(['count' => count($settings)]));
            
            // إرسال الملف للتحميل
            header('Content-Type: application/json');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Content-Length: ' . strlen($content));
            echo $content;
            exit;
            
        case 'backup':
            // إنشاء نسخة احتياطية تلقائية
            $settings = getUserSettings($conn, $user_id);
            $backup_data = [
                'created_at' => date('Y-m-d H:i:s'),
                'settings' => $settings
            ];
            
            // حفظ في مجلد النسخ الاحتياطية
            $backup_dir = 'backups/settings/';
            if (!is_dir($backup_dir)) {
                mkdir($backup_dir, 0755, true);
            }
            
            $filename = $backup_dir . 'user_' . $user_id . '_' . date('Ymd_His') . '.json';
            file_put_contents($filename, json_encode($backup_data, JSON_PRETTY_PRINT));
            
            echo json_encode([
                'success' => true,
                'message' => 'تم إنشاء نسخة احتياطية',
                'filename' => $filename,
                'settings_count' => count($settings)
            ]);
            exit;
    }
    
    echo json_encode(['error' => 'إجراء غير معروف']);
}
?>