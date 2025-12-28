<?php
session_start();
include 'db.php';

// ضبط المنطقة الزمنية للجزائر
date_default_timezone_set('Africa/Algiers');
$current_time_dz = time(); 

// --- نظام الحماية ---
$admin_id = 1; 
if (!isset($_SESSION['user_id']) || $_SESSION['user_id'] != $admin_id) {
    die("<div style='text-align:center; padding:50px; font-family:Cairo;'><h2>غير مصرح لك بدخول منطقة المطورين!</h2><a href='home.php'>العودة للرئيسية</a></div>");
}

// --- معالجة العمليات (Actions) ---

// حذف تعليق محدد
if (isset($_GET['del_comm'])) {
    $c_id = intval($_GET['del_comm']);
    $conn->query("DELETE FROM comments WHERE id = $c_id");
    header("Location: dashboard.php?msg=comm_deleted");
    exit;
}

// حذف حساب مستخدم شامل
if (isset($_GET['delete_user'])) {
    $target_id = intval($_GET['delete_user']);
    $conn->query("DELETE FROM comments WHERE user_id = $target_id");
    $conn->query("DELETE FROM likes WHERE user_id = $target_id");
    $conn->query("DELETE FROM posts WHERE user_id = $target_id");
    $conn->query("DELETE FROM users WHERE id = $target_id");
    header("Location: dashboard.php?msg=user_deleted");
    exit;
}

// حذف منشور
if (isset($_GET['delete_post'])) {
    $post_id = intval($_GET['delete_post']);
    $conn->query("DELETE FROM posts WHERE id = $post_id");
    header("Location: dashboard.php?msg=post_deleted");
    exit;
}

// جلب الإحصائيات
$total_users = $conn->query("SELECT COUNT(*) as count FROM users")->fetch_assoc()['count'];
$total_posts = $conn->query("SELECT COUNT(*) as count FROM posts")->fetch_assoc()['count'];
$total_comms = $conn->query("SELECT COUNT(*) as count FROM comments")->fetch_assoc()['count'];
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>لوحة التحكم الاحترافية | Developer Suite</title>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        :root {
            --dark: #0f172a;
            --accent: #3b82f6;
            --danger: #f43f5e;
            --success: #10b981;
            --bg: #f8fafc;
            --card: #ffffff;
        }

        * { box-sizing: border-box; transition: 0.3s; }
        body { font-family: 'Cairo', sans-serif; background: var(--bg); margin: 0; padding: 10px; color: var(--dark); overflow-x: hidden; }

        .header { 
            background: linear-gradient(135deg, var(--dark) 0%, #1e293b 100%); 
            color: white; padding: 25px; border-radius: 20px; 
            display: flex; justify-content: space-between; align-items: center; 
            margin-bottom: 25px; box-shadow: 0 10px 25px rgba(0,0,0,0.15);
        }

        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 15px; margin-bottom: 25px; }
        .stat-card { 
            background: var(--card); padding: 20px; border-radius: 18px; 
            box-shadow: 0 4px 15px rgba(0,0,0,0.05); border-bottom: 4px solid var(--accent);
            text-align: center;
        }
        .stat-card i { font-size: 1.5rem; margin-bottom: 10px; color: var(--accent); }
        .stat-card h3 { margin: 0; font-size: 0.8rem; color: #64748b; text-transform: uppercase; }
        .stat-card p { margin: 5px 0 0; font-size: 1.6rem; font-weight: 900; }

        .admin-section { 
            background: var(--card); border-radius: 20px; padding: 20px; 
            margin-bottom: 25px; box-shadow: 0 5px 20px rgba(0,0,0,0.03);
            border: 1px solid rgba(0,0,0,0.05);
        }
        .section-title { font-weight: 900; font-size: 1.1rem; margin-bottom: 20px; display: flex; align-items: center; gap: 10px; color: var(--dark); }

        .table-container { width: 100%; overflow-x: auto; border-radius: 12px; }
        table { width: 100%; border-collapse: collapse; min-width: 600px; }
        th { text-align: right; background: #f1f5f9; padding: 15px; font-size: 0.8rem; color: #475569; }
        td { padding: 15px; border-bottom: 1px solid #f1f5f9; font-size: 0.9rem; vertical-align: middle; }

        .search-box { 
            width: 100%; padding: 12px 20px; border: 2px solid #e2e8f0; 
            border-radius: 12px; margin-bottom: 20px; outline: none; font-family: inherit;
        }
        .search-box:focus { border-color: var(--accent); box-shadow: 0 0 0 4px rgba(59, 130, 246, 0.1); }

        .btn { padding: 8px 15px; border-radius: 10px; text-decoration: none; font-size: 0.8rem; font-weight: 700; cursor: pointer; border: none; display: inline-flex; align-items: center; gap: 5px; }
        .btn-del { background: #fff1f2; color: var(--danger); }
        .btn-del:hover { background: var(--danger); color: white; }
        .btn-view { background: #eff6ff; color: var(--accent); }
        .btn-comm { background: #f0fdf4; color: var(--success); }

        .comments-dropdown { display: none; background: #f8fafc; padding: 15px; border-radius: 10px; margin-top: 10px; border: 1px dashed #cbd5e1; }
        .comment-row { display: flex; justify-content: space-between; align-items: center; padding: 8px 0; border-bottom: 1px solid #e2e8f0; }
        .comment-row:last-child { border-bottom: none; }

        @media (max-width: 600px) {
            .header { flex-direction: column; text-align: center; gap: 15px; }
            .stat-card p { font-size: 1.3rem; }
        }
    </style>
</head>
<body>

<div class="header">
    <div>
        <h1 style="margin:0; font-size:1.4rem;"><i class="fa-solid fa-shield-halved"></i> لوحة التحكم المتقدمة</h1>
        <p style="margin:0; font-size:0.8rem; opacity:0.8;">توقيت الجزائر الحالي: <?php echo date("H:i", $current_time_dz); ?></p>
    </div>
    <div style="display:flex; gap:10px;">
        <a href="home.php" class="btn" style="background:rgba(255,255,255,0.2); color:white;"><i class="fa-solid fa-house"></i> الرئيسية</a>
    </div>
</div>

<div class="stats-grid">
    <div class="stat-card">
        <i class="fa-solid fa-users"></i>
        <h3>المستخدمين</h3>
        <p><?php echo $total_users; ?></p>
    </div>
    <div class="stat-card" style="border-bottom-color: var(--success);">
        <i class="fa-solid fa-file-pen"></i>
        <h3>المنشورات</h3>
        <p><?php echo $total_posts; ?></p>
    </div>
    <div class="stat-card" style="border-bottom-color: #f59e0b;">
        <i class="fa-solid fa-comments"></i>
        <h3>التعليقات</h3>
        <p><?php echo $total_comms; ?></p>
    </div>
</div>

<div class="admin-section">
    <div class="section-title"><i class="fa-solid fa-user-gear"></i> قاعدة بيانات الأعضاء</div>
    <input type="text" id="userSearch" class="search-box" placeholder="ابحث عن عضو بالاسم أو المعرف...">
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>المعرف</th>
                    <th>العضو</th>
                    <th>اللون</th>
                    <th>التاريخ</th>
                    <th>الإجراء</th>
                </tr>
            </thead>
            <tbody id="userTable">
                <?php
                $users = $conn->query("SELECT * FROM users ORDER BY id DESC");
                while($u = $users->fetch_assoc()):
                ?>
                <tr>
                    <td>#<?php echo $u['id']; ?></td>
                    <td>
                        <div style="display:flex; align-items:center; gap:10px;">
                            <?php 
                                // التعديل هنا: فحص الصورة الافتراضية
                                $u_img = (!empty($u['avatar']) && file_exists('uploads/avatars/'.$u['avatar'])) 
                                         ? 'uploads/avatars/'.$u['avatar'] 
                                         : 'default.png'; 
                            ?>
                            <img src="<?php echo $u_img; ?>" style="width:35px; height:35px; border-radius:50%; object-fit:cover; border: 1px solid #ddd;">
                            <strong><?php echo htmlspecialchars($u['name']); ?></strong>
                        </div>
                    </td>
                    <td><span style="display:inline-block; width:15px; height:15px; border-radius:50%; background:<?php echo $u['color']; ?>;"></span></td>
                    <td style="font-size:0.8rem;"><?php echo date('Y/m/d', strtotime($u['created_at'])); ?></td>
                    <td>
                        <a href="dashboard.php?delete_user=<?php echo $u['id']; ?>" class="btn btn-del" onclick="return confirm('هل أنت متأكد؟ هذا سيحذف كل شيء يخص المستخدم!')"><i class="fa-solid fa-trash"></i> طرد</a>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="admin-section">
    <div class="section-title"><i class="fa-solid fa-layer-group"></i> إدارة المحتوى والتعليقات</div>
    <input type="text" id="postSearch" class="search-box" placeholder="ابحث في محتوى المنشورات...">
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>الكاتب</th>
                    <th>المنشور</th>
                    <th>التوقيت</th>
                    <th>الإجراءات</th>
                </tr>
            </thead>
            <tbody id="postTable">
                <?php
                $posts = $conn->query("SELECT posts.*, users.name, users.avatar FROM posts JOIN users ON posts.user_id = users.id ORDER BY posts.created_at DESC");
                while($p = $posts->fetch_assoc()):
                    $post_id = $p['id'];
                    $comms = $conn->query("SELECT comments.*, users.name as c_name FROM comments JOIN users ON comments.user_id = users.id WHERE post_id = $post_id");
                ?>
                <tr>
                    <td>
                        <div style="display:flex; align-items:center; gap:8px;">
                            <?php 
                                // التعديل هنا: فحص الصورة لكاتب المنشور
                                $p_author_img = (!empty($p['avatar']) && file_exists('uploads/avatars/'.$p['avatar'])) 
                                                ? 'uploads/avatars/'.$p['avatar'] 
                                                : 'default.png'; 
                            ?>
                            <img src="<?php echo $p_author_img; ?>" style="width:25px; height:25px; border-radius:50%; object-fit:cover;">
                            <strong><?php echo htmlspecialchars($p['name']); ?></strong>
                        </div>
                    </td>
                    <td style="max-width:250px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;"><?php echo htmlspecialchars($p['content']); ?></td>
                    <td style="font-size:0.8rem;"><?php echo date('H:i', strtotime($p['created_at'])); ?></td>
                    <td>
                        <div style="display:flex; gap:5px;">
                            <button class="btn btn-comm" onclick="toggleComments(<?php echo $post_id; ?>)"><i class="fa-solid fa-comments"></i> (<?php echo $comms->num_rows; ?>)</button>
                            <a href="dashboard.php?delete_post=<?php echo $post_id; ?>" class="btn btn-del" onclick="return confirm('حذف المنشور؟')"><i class="fa-solid fa-trash"></i></a>
                        </div>
                        
                        <div id="dropdown-<?php echo $post_id; ?>" class="comments-dropdown">
                            <h4 style="margin-top:0; font-size:0.8rem; color:var(--accent);">التعليقات:</h4>
                            <?php if($comms->num_rows == 0) echo "<small>لا توجد تعليقات.</small>"; ?>
                            <?php while($c = $comms->fetch_assoc()): ?>
                            <div class="comment-row">
                                <span style="font-size:0.8rem;"><strong><?php echo $c['c_name']; ?>:</strong> <?php echo htmlspecialchars($c['content']); ?></span>
                                <a href="dashboard.php?del_comm=<?php echo $c['id']; ?>" style="color:var(--danger); font-size:0.7rem;" onclick="return confirm('حذف التعليق؟')"><i class="fa-solid fa-xmark"></i></a>
                            </div>
                            <?php endwhile; ?>
                        </div>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function toggleComments(id) {
    const el = document.getElementById('dropdown-' + id);
    el.style.display = (el.style.display === 'block') ? 'none' : 'block';
}

document.getElementById('userSearch').addEventListener('keyup', function() {
    let filter = this.value.toLowerCase();
    let rows = document.querySelectorAll('#userTable tr');
    rows.forEach(row => {
        row.style.display = row.innerText.toLowerCase().includes(filter) ? '' : 'none';
    });
});

document.getElementById('postSearch').addEventListener('keyup', function() {
    let filter = this.value.toLowerCase();
    let rows = document.querySelectorAll('#postTable tr');
    rows.forEach(row => {
        row.style.display = row.innerText.toLowerCase().includes(filter) ? '' : 'none';
    });
});
</script>

</body>
</html>
