<?php
// create_folders.php
echo "جاري إنشاء المجلدات...<br>";

$folders = [
    'backups',
    'backups/settings',
    'uploads/avatars',
    'temp'
];

foreach ($folders as $folder) {
    if (!is_dir($folder)) {
        mkdir($folder, 0755, true);
        echo "✅ تم إنشاء: $folder<br>";
    } else {
        echo "📁 موجود مسبقاً: $folder<br>";
    }
}

echo "<br>اكتمل! يمكنك حذف هذا الملف الآن.";
?>