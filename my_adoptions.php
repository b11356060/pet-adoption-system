<?php
session_start();
require_once 'db.php';

// 未登入 → 導去登入頁
if (empty($_SESSION['adopter_id'])) {
    $_SESSION['after_profile'] = 'my_adoptions.php';
    header("Location: login.php");
    exit;
}

$adopter_id = $_SESSION['adopter_id'];

// 取得會員資料
$stmt = $conn->prepare("SELECT name, email, phone, avatar_url FROM adopter WHERE adopter_id=?");
$stmt->bind_param("i", $adopter_id);
$stmt->execute();
$adopter = $stmt->get_result()->fetch_assoc();
$stmt->close();

// 動態計算年齡
function calcAge(?string $birthday): string {
    if (empty($birthday)) return '未知年齡';
    $d    = new DateTime($birthday);
    $diff = $d->diff(new DateTime());
    return $diff->y . '歲' . $diff->m . '個月';
}

// 查詢此會員的所有認養申請 (💡 修正：移除對 p.age 欄位的查詢)
$sql = "
    SELECT a.adoption_id,
           a.adopt_date,
           a.expiry_date,
           a.status,
           a.note,
           a.pickup_date,
           p.pet_id,
           p.breed,
           p.gender,
           p.birthday,
           (SELECT pp.photo_path FROM pet_photo pp
            WHERE pp.pet_id = p.pet_id
            ORDER BY pp.sort_order ASC LIMIT 1) AS main_photo
    FROM adoption AS a
    JOIN pet AS p ON a.pet_id = p.pet_id
    WHERE a.adopter_id = ?
    ORDER BY a.adopt_date DESC, a.adoption_id DESC
";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $adopter_id);
$stmt->execute();
$result = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>我的認養進度 - 寵物領養系統</title>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+TC:wght@400;700&display=swap" rel="stylesheet">
    <style>
        :root { --primary-color: #f4c86b; --bg-color: #fcf9f2; --text-color: #444; --accent-color: #e67e22; }
        body { font-family: 'Noto Sans TC', sans-serif; margin: 0; background-color: var(--bg-color); color: var(--text-color); }
        .navbar { background: var(--primary-color); padding: 15px 5%; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 10px rgba(0,0,0,0.08); position: sticky; top: 0; z-index: 1000; }
        .navbar .brand { font-size: 24px; font-weight: bold; color: #fff; text-decoration: none; }
        .nav-links { display: flex; align-items: center; }
        .nav-links a { margin-left: 20px; text-decoration: none; color: #fff; font-weight: 500; transition: color 0.3s; }
        .nav-links a:hover { color: rgba(255,255,255,0.7); }

        /* Google 會員下拉選單樣式 */
        .profile-dropdown { position: relative; display: inline-block; margin-left: 20px; cursor: pointer; }
        .google-user-box { display: flex; align-items: center; color: #fff; font-weight: 500; padding: 5px 0; }
        .google-user-avatar { width: 32px; height: 32px; border-radius: 50%; object-fit: cover; margin-right: 8px; border: 2px solid #fff; }
        .dropdown-content { display: none; position: absolute; right: 0; top: 100%; background: #fff; min-width: 120px; box-shadow: 0px 8px 16px rgba(0,0,0,0.1); border-radius: 8px; overflow: hidden; z-index: 1100; }
        .dropdown-content a { color: #333 !important; padding: 10px 15px; text-decoration: none; display: block; margin: 0 !important; font-size: 14px; transition: background 0.2s; text-align: center; }
        .dropdown-content a:hover { background-color: #f5f5f5; color: #d97706 !important; }
        .profile-dropdown.active .dropdown-content { display: block; }

        .container { max-width: 1000px; margin: 40px auto; padding: 0 20px; }
        h1 { color: #333; font-size: 32px; margin-bottom: 30px; text-align: center; }

        /* 會員資料卡 (這塊你之前說要拿掉，所以我先隱藏了，但如果又想用可以放回來) */
        .profile-banner { display: none; } 

        /* 申請卡片 */
        .adoption-list { display: flex; flex-direction: column; gap: 20px; }
        .adoption-card {
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            padding: 20px 24px;
            display: flex;
            gap: 20px;
            align-items: flex-start;
        }
        .adoption-card .pet-photo {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: 10px;
            flex-shrink: 0;
            background: #eee;
        }
        .adoption-card .pet-no-photo {
            width: 80px;
            height: 80px;
            border-radius: 10px;
            background: #f1f5f9;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #94a3b8;
            font-size: 12px;
            flex-shrink: 0;
        }
        .adoption-card .body { flex: 1; }
        .adoption-card .breed { font-size: 20px; font-weight: bold; color: #333; }
        .adoption-card .meta { font-size: 13px; color: #888; margin-top: 4px; }
        .adoption-card .note { font-size: 13px; color: #64748b; margin-top: 8px; border-top: 1px solid #f1f5f9; padding-top: 8px; }
        .adoption-card .pickup-info { font-size: 13px; color: #166534; background: #dcfce7; border-radius: 6px; padding: 6px 10px; margin-top: 8px; display: inline-block; }

        /* 狀態標籤 */
        .status-tag { display: inline-block; padding: 5px 14px; border-radius: 30px; font-size: 13px; font-weight: bold; margin-top: 8px; }
        .status-pending { background: #fff3e0; color: #e67e22; }
        .status-pass    { background: #e8f5e9; color: #27ae60; }
        .status-reject  { background: #ffebee; color: #e74c3c; }
        .status-expired { background: #f1f5f9; color: #94a3b8; }

        .empty-box { text-align: center; padding: 60px 20px; color: #aaa; }
        .empty-box a { display: inline-block; margin-top: 16px; padding: 12px 28px; background: var(--primary-color); color: #fff; border-radius: 10px; text-decoration: none; font-weight: bold; }
        .empty-box a:hover { background: var(--accent-color); }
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
            <a href="logout.php">登出</a>
        <?php elseif (isset($_SESSION["is_logged_in"]) && $_SESSION["is_logged_in"] === true): ?>
            <div class="profile-dropdown" onclick="toggleDropdown(event)">
                <div class="google-user-box">
                    <?php if (!empty($_SESSION["user_picture"])): ?>
                        <img src="<?= htmlspecialchars($_SESSION["user_picture"]); ?>" class="google-user-avatar" alt="頭像">
                    <?php endif; ?>
                    <span><?= htmlspecialchars($_SESSION["user_name"]); ?> ▾</span>
                </div>
                <div class="dropdown-content">
                    <a href="profile_setup.php?edit=1">修改會員資料</a>
                    <a href="logout.php">登出系統</a>
                </div>
            </div>
        <?php else: ?>
            <a href="login.php">會員登入</a>
        <?php endif; ?>
    </div>
</nav>

<div class="container">
    <h1>我的認養進度</h1>

    <?php if ($result->num_rows === 0): ?>
        <div class="empty-box">
            <p style="font-size:18px;">您目前還沒有任何認養申請 🐾</p>
            <a href="pet_list.php">去看看待領養的毛孩</a>
        </div>
    <?php else: ?>
        <div class="adoption-list">
        <?php while ($row = $result->fetch_assoc()):
            $status = $row['status'];
            $statusClass = 'status-pending';
            $statusText  = $status;
            $deadline    = '';

            if ($status === '申請中') {
                $deadline    = !empty($row['expiry_date']) ? $row['expiry_date'] : date('Y-m-d', strtotime($row['adopt_date'] . ' +7 days'));
                $statusText  = "審核中，請於 $deadline 前保持聯繫";
                $statusClass = 'status-pending';
            } elseif (in_array($status, ['已認養', '已通過'])) {
                $statusClass = 'status-pass';
            } elseif ($status === '拒絕') {
                $statusClass = 'status-reject';
            } elseif ($status === '已過期') {
                $statusClass = 'status-expired';
            }

            // 💡 修正：全權交由 birthday 算出動態年齡
            $age_display = calcAge($row['birthday']);
        ?>
        <div class="adoption-card">
            <?php if (!empty($row['main_photo'])): ?>
                <img class="pet-photo" src="<?= htmlspecialchars($row['main_photo']) ?>" alt="寵物照片">
            <?php else: ?>
                <div class="pet-no-photo">無照片</div>
            <?php endif; ?>

            <div class="body">
                <div class="breed">
                    <?= htmlspecialchars($row['breed']) ?>
                    <span style="font-size:14px; color:#888; font-weight:normal;">#<?= $row['pet_id'] ?></span>
                </div>
                <div class="meta">
                    <?= htmlspecialchars($row['gender']) ?>
                    　· <?= htmlspecialchars($age_display) ?>
                    　· 申請日期：<?= $row['adopt_date'] ?>
                </div>

                <span class="status-tag <?= $statusClass ?>"><?= $statusText ?></span>

                <?php if (!empty($row['pickup_date']) && $status === '已認養'): ?>
                    <div class="pickup-info">🏠 線下領取時間：<?= $row['pickup_date'] ?></div>
                <?php endif; ?>

                <?php if (!empty($row['note'])): ?>
                    <div class="note">📝 您的備註：<?= htmlspecialchars($row['note']) ?></div>
                <?php endif; ?>
            </div>
        </div>
        <?php endwhile; ?>
        </div>
    <?php endif; ?>
</div>

<script>
// 控制下拉選單
function toggleDropdown(event) {
    event.stopPropagation();
    const dropdown = event.currentTarget;
    dropdown.classList.toggle('active');
}

window.onclick = function() {
    const dropdowns = document.getElementsByClassName("profile-dropdown");
    for (let i = 0; i < dropdowns.length; i++) {
        dropdowns[i].classList.remove('active');
    }
}
</script>

</body>
</html>
<?php
$stmt->close();
$conn->close();
?>