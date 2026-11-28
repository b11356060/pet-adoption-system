<?php
session_start();
require_once 'db.php'; 

// 💡 新增計算年齡的函式
function calcAge(?string $birthday): string {
    if (empty($birthday)) return '未知年齡';
    $d = new DateTime($birthday);
    $diff = $d->diff(new DateTime());
    return $diff->y . '歲' . $diff->m . '個月';
}

// --- 自動清理逾期申請與黑名單記點機制 ---
$conn->begin_transaction();
try {
    // 1. 先找出準備要被宣告「已過期」的認養單，把這些會員記一點
    $sql_find_expired = "SELECT adopter_id FROM adoption WHERE status = '申請中' AND expiry_date < CURDATE()";
    $result_expired = $conn->query($sql_find_expired);
    
    if ($result_expired && $result_expired->num_rows > 0) {
        while($row = $result_expired->fetch_assoc()) {
            $uid = intval($row['adopter_id']);
            // 幫該會員增加 1 次違規紀錄
            $conn->query("UPDATE adopter SET violation_count = violation_count + 1 WHERE adopter_id = $uid");
        }
        
        // 2. 將這些逾期單子狀態改為「已過期」
        $conn->query("UPDATE adoption SET status = '已過期' WHERE status = '申請中' AND expiry_date < CURDATE()");
        
        // 3. 處理停權邏輯：違規剛好 1 次 -> 停權 7 天 (只針對原本還是 normal 的人)
        $conn->query("UPDATE adopter SET status = 'suspended', suspension_until = DATE_ADD(NOW(), INTERVAL 7 DAY) WHERE violation_count = 1 AND status = 'normal'");
        
        // 💡 修正：把狀態改成 banned 的同時，順便把停權時間設為 NULL
		$conn->query("UPDATE adopter SET status = 'banned', suspension_until = NULL WHERE violation_count >= 2 AND status != 'banned'");
    }

    // 5. 釋放寵物（如果寵物沒有其他「申請中」的單，就變回「待認養」）
    $conn->query("UPDATE pet p 
                  SET p.status = '待認養' 
                  WHERE p.status = '申請中' 
                    AND NOT EXISTS (SELECT 1 FROM adoption a WHERE a.pet_id = p.pet_id AND a.status = '申請中')");
    
    $conn->commit();
} catch (Exception $e) {
    // 發生錯誤就退回，確保資料庫安全
    $conn->rollback();
}
// -----------------------------------------

// 查詢待認養寵物，並動態抓取 pet_photo 的主圖
$sql = "SELECT p.pet_id, p.breed, p.gender, p.birthday, p.status,
               (SELECT pp.photo_path FROM pet_photo pp 
                WHERE pp.pet_id = p.pet_id 
                ORDER BY pp.sort_order ASC LIMIT 1) AS photo_path 
        FROM pet p 
        WHERE p.status = '待認養'";
$result = $conn->query($sql);
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>待領養清單 - 寵物領養系統</title>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+TC:wght@400;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #f4c86b;
            --bg-color: #fcf9f2;
            --text-color: #444;
            --accent-color: #e67e22;
        }
        body {
            font-family: 'Noto Sans TC', sans-serif;
            margin: 0;
            background-color: var(--bg-color);
            color: var(--text-color);
        }
        .navbar {
            background: var(--primary-color);
            padding: 15px 5%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
            position: sticky;
            top: 0;
            z-index: 1000;
        }
        .navbar .brand {
            font-size: 24px;
            font-weight: bold;
            color: #fff;
            text-decoration: none;
        }
        .nav-links a {
            margin-left: 20px;
            text-decoration: none;
            color: #fff;
            font-weight: 500;
            transition: color 0.3s;
        }
        .nav-links a:hover { color: rgba(255,255,255,0.7); }

        .container {
            max-width: 1200px;
            margin: 40px auto;
            padding: 0 20px;
        }
        .header-box { text-align: center; margin-bottom: 40px; }
        h1 { color: #333; font-size: 32px; margin-bottom: 10px; }
        .desc { color: #888; font-size: 16px; }

        .pet-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 30px;
        }
        .pet-card {
            background: #fff;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 10px 20px rgba(0,0,0,0.05);
            transition: all 0.3s ease;
            border: 1px solid #eee;
        }
        .pet-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 15px 30px rgba(0,0,0,0.1);
        }
        .pet-img-container {
            width: 100%;
            height: 220px;
            overflow: hidden;
            background-color: #f0f0f0;
        }
        .pet-img { width: 100%; height: 100%; object-fit: cover; }
        .pet-info { padding: 20px; }
        .pet-name {
            font-size: 20px;
            font-weight: bold;
            margin-bottom: 10px;
            color: #333;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .gender-tag {
            font-size: 12px;
            padding: 2px 8px;
            border-radius: 50px;
            background: #fdf2f2;
            color: #e02424;
        }
        .gender-male { background: #e1effe; color: #1e429f; }
        .pet-details { font-size: 14px; color: #666; margin-bottom: 20px; }
        .pet-details span { display: block; margin-bottom: 5px; }
        .btn-adopt {
            display: block;
            text-align: center;
            background: var(--primary-color);
            color: #fff;
            text-decoration: none;
            padding: 12px;
            border-radius: 12px;
            font-weight: bold;
            transition: background 0.3s;
        }
        .btn-adopt:hover { background: var(--accent-color); }
        .empty-state {
            grid-column: 1 / -1;
            text-align: center;
            padding: 100px 0;
            color: #bbb;
        }
    </style>
</head>
<body>

<nav class="navbar">
    <a href="index.php" class="brand">🐾 寵物領養系統</a>
    <div class="nav-links">
        <a href="index.php">首頁</a>
        <a href="pet_list.php">待領養清單</a>
        <a href="my_adoptions.php">查詢進度</a>
        <?php if (!empty($_SESSION["is_admin"])): ?>
            <a href="admin_dashboard.php">後台管理</a>
        <?php endif; ?>
    </div>
</nav>

<div class="container">
    <div class="header-box">
        <h1>尋找你的毛隊友</h1>
        <p class="desc">給這些可愛的生命一個溫暖的家，牠們正等著你。</p>
    </div>
    <div class="pet-grid">
        <?php if ($result && $result->num_rows > 0): ?>
            <?php while ($row = $result->fetch_assoc()): ?>
                <div class="pet-card">
                    <div class="pet-img-container">
                        <?php $img_src = !empty($row['photo_path']) ? htmlspecialchars($row['photo_path']) : ''; ?>
                        <img src="<?= $img_src; ?>" class="pet-img" alt="寵物照片">
                    </div>
                    <div class="pet-info">
                        <div class="pet-name">
                            <?= htmlspecialchars($row['breed']); ?>
                            <span class="gender-tag <?= ($row['gender'] == '公') ? 'gender-male' : ''; ?>">
                                <?= htmlspecialchars($row['gender']); ?>
                            </span>
                        </div>
                        <div class="pet-details">
                            <span><strong>年齡：</strong><?= calcAge($row['birthday']); ?></span>
                            <span><strong>編號：</strong>#<?= $row['pet_id']; ?></span>
                        </div>
                        <a href="pet_detail.php?pet_id=<?= $row['pet_id']; ?>" class="btn-adopt">查看詳細 / 申請領養</a>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <div class="empty-state"><p>目前沒有待認養的寵物，請過陣子再來看看！</p></div>
        <?php endif; ?>
    </div>
</div>



</body>
</html>
<?php $conn->close(); ?>