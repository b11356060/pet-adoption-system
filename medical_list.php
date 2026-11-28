<?php
session_start();
require_once 'db.php';

$pet_id = isset($_GET['pet_id']) ? intval($_GET['pet_id']) : 0;
if ($pet_id <= 0) { die("缺少寵物編號。"); }

// 💡 修正 1：將 age 欄位改為撈取 birthday
$sql_pet = "SELECT pet_id, breed, gender, birthday FROM pet WHERE pet_id = ?";
$stmt_pet = $conn->prepare($sql_pet);
$stmt_pet->bind_param("i", $pet_id);
$stmt_pet->execute();
$result_pet = $stmt_pet->get_result();
$pet = $result_pet->fetch_assoc();

if (!$pet) { $stmt_pet->close(); $conn->close(); die("找不到這隻寵物。"); }

// 💡 修正 2：加入動態計算年齡的輔助函式
function calcAge(?string $birthday): string {
    if (empty($birthday)) return '未知年齡';
    $d    = new DateTime($birthday);
    $diff = $d->diff(new DateTime());
    return $diff->y . '歲' . $diff->m . '個月';
}

$sql_med = "
    SELECT medical_id, visit_date, diagnosis, treatment, cost
    FROM medical_record
    WHERE pet_id = ?
    ORDER BY visit_date DESC, medical_id DESC
";
$stmt_med = $conn->prepare($sql_med);
$stmt_med->bind_param("i", $pet_id);
$stmt_med->execute();
$result_med = $stmt_med->get_result();
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>醫療紀錄 - <?= htmlspecialchars($pet['breed']); ?></title>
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
            line-height: 1.6;
        }
        /* 導覽列（與首頁一致：黃底白字） */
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
            max-width: 1000px;
            margin: 40px auto;
            padding: 0 20px;
        }
        .back-link {
            display: inline-block;
            margin-bottom: 20px;
            color: #888;
            text-decoration: none;
            font-size: 14px;
        }
        .back-link:hover { color: var(--accent-color); }

        /* 寵物資訊摘要 */
        .pet-summary {
            background: #fff;
            border-radius: 14px;
            padding: 20px 28px;
            margin-bottom: 24px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.06);
            display: flex;
            align-items: center;
            gap: 20px;
            border-left: 5px solid var(--primary-color);
        }
        .pet-summary .icon { font-size: 36px; }
        .pet-summary .info h2 { margin: 0 0 4px; font-size: 20px; color: #333; }
        .pet-summary .info p  { margin: 0; font-size: 14px; color: #888; }
        .pet-summary .pet-id  {
            margin-left: auto;
            font-size: 13px;
            background: #fef3d0;
            color: #b45309;
            padding: 4px 12px;
            border-radius: 50px;
            font-weight: bold;
        }

        /* 表格區 */
        .card {
            background: #fff;
            border-radius: 14px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.06);
            padding: 28px;
        }
        .card-title {
            font-size: 18px;
            font-weight: bold;
            color: #333;
            margin: 0 0 20px;
            padding-bottom: 12px;
            border-bottom: 2px solid #f0ebe0;
        }

        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th {
            text-align: left;
            background: #fffaf0;
            padding: 13px 14px;
            border-bottom: 2px solid #f0ebe0;
            color: #7a6a5e;
            font-size: 13px;
        }
        td {
            padding: 13px 14px;
            border-bottom: 1px solid #f5f0e8;
            vertical-align: top;
            color: #555;
        }
        tr:hover td { background: #fffdf5; }

        .cost-cell { font-weight: bold; color: #444; }
        .empty-row td {
            text-align: center;
            padding: 50px;
            color: #bbb;
            font-size: 15px;
        }

        /* 下方連結列 */
        .bottom-links {
            margin-top: 24px;
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }
        .btn-back {
            display: inline-block;
            padding: 10px 22px;
            border-radius: 50px;
            text-decoration: none;
            font-size: 14px;
            font-weight: bold;
            transition: background 0.3s;
        }
        .btn-primary { background: var(--primary-color); color: #fff; }
        .btn-primary:hover { background: var(--accent-color); }
        .btn-outline { background: #fff; color: #888; border: 1px solid #ddd; }
        .btn-outline:hover { background: #f5f5f5; color: #555; }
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
        <?php endif; ?>
    </div>
</nav>

<div class="container">
    <a href="pet_detail.php?pet_id=<?= $pet_id; ?>" class="back-link">← 返回寵物詳細資料</a>

    <div class="pet-summary">
        <div class="icon">🏥</div>
        <div class="info">
            <h2><?= htmlspecialchars($pet['breed']); ?></h2>
            <!-- 💡 修正 3：改用 calcAge() 函式動態代入生日計算 -->
            <p>性別：<?= htmlspecialchars($pet['gender']); ?>　年齡：<?= calcAge($pet['birthday']); ?></p>
        </div>
        <div class="pet-id">編號 #<?= $pet['pet_id']; ?></div>
    </div>

    <div class="card">
        <p class="card-title">醫療紀錄列表</p>
        <table>
            <thead>
                <tr>
                    <th>紀錄編號</th>
                    <th>就診日期</th>
                    <th>診斷</th>
                    <th>治療內容</th>
                    <th>費用</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result_med && $result_med->num_rows > 0):
                    while ($row = $result_med->fetch_assoc()): ?>
                    <tr>
                        <td>#<?= $row['medical_id']; ?></td>
                        <td><?= htmlspecialchars($row['visit_date']); ?></td>
                        <td><?= nl2br(htmlspecialchars($row['diagnosis'])); ?></td>
                        <td><?= nl2br(htmlspecialchars($row['treatment'])); ?></td>
                        <td class="cost-cell">NT$ <?= htmlspecialchars($row['cost']); ?></td>
                    </tr>
                <?php endwhile; else: ?>
                    <tr class="empty-row"><td colspan="5">目前沒有任何醫療紀錄。</td></tr>
                <?php endif; ?>
            </tbody>
        </table>

        <div class="bottom-links">
            <a href="pet_detail.php?pet_id=<?= $pet_id; ?>" class="btn-back btn-primary">← 回寵物詳情</a>
            <a href="pet_list.php" class="btn-back btn-outline">回待領養清單</a>
        </div>
    </div>
</div>

</body>
</html>
<?php
$stmt_pet->close();
$stmt_med->close();
$conn->close();
?>