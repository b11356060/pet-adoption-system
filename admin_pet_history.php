<?php
session_start();
require_once 'db.php';

// 查詢「已認養」的寵物資料，並關聯抓取照片
$sql_history = "SELECT p.*, 
                       (SELECT pp.photo_path FROM pet_photo pp 
                        WHERE pp.pet_id = p.pet_id 
                        ORDER BY pp.sort_order ASC LIMIT 1) AS photo_path 
                FROM pet p 
                WHERE p.status = '已認養' 
                ORDER BY p.pet_id DESC";
$result_history = $conn->query($sql_history);
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <title>已領養檔案庫</title>
    <style>
        body { font-family: Arial, "微軟正黑體", sans-serif; margin: 0; background: #f1f5f9; }
        /* 導覽列樣式與管理頁面保持一致 */
        .navbar { background: #334155; color: #fff; padding: 12px 24px; display: flex; justify-content: space-between; align-items: center; }
        .navbar .brand { font-size: 22px; font-weight: bold; }
        .navbar .nav-links a { color: #fff; text-decoration: none; margin-left: 16px; font-size: 16px; opacity: 0.8; }
        .navbar .nav-links a:hover { opacity: 1; }
        .navbar .nav-links a.active { font-weight: bold; opacity: 1; border-bottom: 2px solid #fff; padding-bottom: 4px; }
        
        .container { max-width: 1400px; margin: 24px auto; padding: 0 16px; }
        .header-box { display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px; }
        .table-wrapper { background: #fff; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.08); padding: 24px; }
        
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th { text-align: left; background: #f8fafc; padding: 15px 10px; border-bottom: 2px solid #e2e8f0; color: #475569; }
        td { padding: 15px 10px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
        
        .pet-thumb { width: 60px; height: 60px; object-fit: cover; border-radius: 8px; background: #eee; }
        .status-badge { background: #dcfce7; color: #166534; padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: bold; border: 1px solid #bbf7d0; }
        
        .empty-state { text-align: center; padding: 60px; color: #94a3b8; }
        .empty-state i { font-size: 48px; display: block; margin-bottom: 10px; }
    </style>
</head>
<body>

<div class="navbar">
    <div class="brand">後台管理系統</div>
    <div class="nav-links">
        <a href="admin_dashboard.php">儀表板</a>
        <a href="admin_adoption_manage.php">認養管理</a>
        <a href="admin_pet_manage.php">待領養管理</a>
        <a href="admin_pet_history.php" class="active">已領養列表</a>
        <a href="logout.php">登出</a>
    </div>
</div>

<div class="container">
    <div class="header-box">
        <h1>🎓 已領養檔案庫</h1>
    </div>

    <div class="table-wrapper">
        <p style="color: #64748b; margin-bottom: 20px;">這裡記錄了所有成功找到家的毛孩子。</p>
        <table>
            <thead>
                <tr>
                    <th>編號</th>
                    <th>照片</th>
                    <th>品種</th>
                    <th>性別</th>
                    <th>個性</th>
                    <th>體型</th>
                    <th>狀態</th>
                    <th>入所日期</th>
                    <th>備註</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result_history && $result_history->num_rows > 0): while ($row = $result_history->fetch_assoc()): ?>
                    <tr>
                        <td><?= $row['pet_id'] ?></td>
                        <td>
                            <?php if($row['photo_path']): ?>
                                <img src="<?= htmlspecialchars($row['photo_path']) ?>" class="pet-thumb">
                            <?php else: ?>
                                <div class="pet-thumb" style="display:flex; align-items:center; justify-content:center; font-size:10px; color:#999;">無照片</div>
                            <?php endif; ?>
                        </td>
                        <td><strong><?= htmlspecialchars($row['breed']) ?></strong></td>
                        <td><?= $row['gender'] ?></td>
                        <td><?= htmlspecialchars($row['personality']) ?></td>
                        <td><?= htmlspecialchars($row['body_type']) ?></td>
                        <td><span class="status-badge">已認養</span></td>
                        <td><?= htmlspecialchars($row['intake_date']) ?></td>
                        <td style="color: #64748b; font-size: 13px; max-width: 200px;"><?= htmlspecialchars($row['note']) ?></td>
                    </tr>
                <?php endwhile; else: ?>
                    <tr>
                        <td colspan="9" class="empty-state">
                            目前尚無已領養的紀錄。
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

</body>
</html>