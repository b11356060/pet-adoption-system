<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'db.php';

// 權限檢查
if (!isset($_SESSION["is_admin"]) || $_SESSION["is_admin"] !== true) {
    header("Location: admin_login.php");
    exit;
}

$message = "";

// ── 處理管理員的操作（特赦 或 強制封鎖） ──
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["action"]) && isset($_POST["adopter_id"])) {
    $uid = intval($_POST["adopter_id"]);
    $action = $_POST["action"];

    if ($uid > 0) {
        if ($action === "pardon") {
            // 特赦：狀態改回 normal，違規次數歸零，停權時間清空
            $stmt = $conn->prepare("UPDATE adopter SET status = 'normal', violation_count = 0, suspension_until = NULL WHERE adopter_id = ?");
            $stmt->bind_param("i", $uid);
            if ($stmt->execute()) {
                $message = "✅ 已成功解除會員 #{$uid} 的所有限制與違規紀錄！";
            }
            $stmt->close();
        } elseif ($action === "ban") {
            // 💡 修正：同樣加上 suspension_until = NULL
    		$stmt = $conn->prepare("UPDATE adopter SET status = 'banned', suspension_until = NULL WHERE adopter_id = ?");
            $stmt->bind_param("i", $uid);
            if ($stmt->execute()) {
                $message = "🚫 已將會員 #{$uid} 強制列入永久黑名單！";
            }
            $stmt->close();
        }
    }
}

// ── 撈取所有會員（將黑名單和停權名單優先排在最上面） ──
$sql = "SELECT adopter_id, name, email, phone, violation_count, status, suspension_until 
        FROM adopter 
        ORDER BY 
            FIELD(status, 'banned', 'suspended', 'normal'), 
            violation_count DESC, 
            adopter_id DESC";
$result = $conn->query($sql);
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <title>會員與黑名單管理</title>
    <style>
        body { font-family: Arial, "微軟正黑體", sans-serif; background: #f1f5f9; margin: 0; }
        .navbar { background: #334155; color: #fff; padding: 12px 24px; display: flex; justify-content: space-between; align-items: center; }
        .navbar .brand { font-size: 22px; font-weight: bold; }
        .navbar .nav-links a { color: #fff; text-decoration: none; margin-left: 16px; font-size: 16px; opacity: 0.8; }
        .navbar .nav-links a:hover { opacity: 1; }
        .navbar .nav-links a.active { font-weight: bold; opacity: 1; border-bottom: 2px solid #fff; padding-bottom: 4px; }

        .container { max-width: 1400px; margin: 24px auto; padding: 0 16px; }
        .message { background: #dcfce7; color: #166534; padding: 15px; border-radius: 8px; margin-bottom: 20px; text-align: center; font-weight: bold; border: 1px solid #bbf7d0; font-size: 15px; }
        .table-card { background: #fff; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.08); overflow: hidden; padding: 24px; }
        .table-card h2 { color: #475569; margin-top: 0; margin-bottom: 8px; font-size: 20px; }
        .table-card p { color: #64748b; font-size: 14px; margin-bottom: 20px; }

        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th { background: #f8fafc; padding: 15px 10px; text-align: left; color: #475569; border-bottom: 2px solid #e2e8f0; }
        td { padding: 15px 10px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }

        /* 狀態標籤 */
        .badge { padding: 5px 12px; border-radius: 20px; font-size: 12px; font-weight: bold; display: inline-block; }
        .badge.normal { background: #e2e8f0; color: #475569; }
        .badge.suspended { background: #fef08a; color: #854d0e; }
        .badge.banned { background: #fecaca; color: #991b1b; }

        /* 按鈕 */
        .btn { padding: 6px 12px; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; font-size: 12px; transition: 0.2s; }
        .btn-pardon { background: #10b981; color: #fff; }
        .btn-pardon:hover { background: #059669; }
        .btn-ban { background: #ef4444; color: #fff; }
        .btn-ban:hover { background: #dc2626; }
    </style>
</head>
<body>

<div class="navbar">
    <div class="brand">後台管理系統</div>
    <div class="nav-links">
        <a href="admin_dashboard.php">儀表板</a>
        <a href="admin_adoption_manage.php">認養管理</a>
        <a href="admin_pet_manage.php">待領養管理</a>
        <a href="admin_medical_manage.php">醫療管理</a>
        <a href="admin_blacklist.php" class="active">黑名單管理</a>
        <a href="logout.php">登出</a>
    </div>
</div>

<div class="container">
    <h1>🛡️ 會員與黑名單管理</h1>

    <?php if ($message): ?>
        <div class="message"><?= $message; ?></div>
    <?php endif; ?>

    <div class="table-card">
        <h2>註冊會員列表</h2>
        <p>系統會自動將「被封鎖」與「停權中」的會員排序在最上方，方便您追蹤與管理。</p>

        <table>
            <thead>
                <tr>
                    <th>會員編號</th>
                    <th>姓名</th>
                    <th>聯絡信箱 / 電話</th>
                    <th>違規放鳥次數</th>
                    <th>帳號狀態</th>
                    <th>操作</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result && $result->num_rows > 0): while ($row = $result->fetch_assoc()): ?>
                <tr>
                    <td><strong>#<?= $row['adopter_id']; ?></strong></td>
                    <td><?= htmlspecialchars($row['name']); ?></td>
                    <td>
                        <?= htmlspecialchars($row['email']); ?><br>
                        <span style="color:#64748b; font-size:12px;"><?= htmlspecialchars($row['phone'] ?? '未提供電話'); ?></span>
                    </td>
                    <td>
                        <strong style="color: <?= $row['violation_count'] > 0 ? '#ef4444' : '#10b981'; ?>;">
                            <?= $row['violation_count']; ?> 次
                        </strong>
                    </td>
                    <td>
                        <?php if ($row['status'] === 'banned'): ?>
                            <span class="badge banned">永久封鎖</span>
                        <?php elseif ($row['status'] === 'suspended'): ?>
                            <span class="badge suspended">停權中</span><br>
                            <span style="font-size:12px; color:#854d0e;">至 <?= date('Y-m-d', strtotime($row['suspension_until'])) ?></span>
                        <?php else: ?>
                            <span class="badge normal">正常</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($row['status'] !== 'normal' || $row['violation_count'] > 0): ?>
                            <form method="POST" style="display:inline;" onsubmit="return confirm('確定要清除該會員的違規紀錄並解除所有限制嗎？');">
                                <input type="hidden" name="adopter_id" value="<?= $row['adopter_id']; ?>">
                                <input type="hidden" name="action" value="pardon">
                                <button type="submit" class="btn btn-pardon">✅ 特赦 (解除限制)</button>
                            </form>
                        <?php endif; ?>

                        <?php if ($row['status'] !== 'banned'): ?>
                            <form method="POST" style="display:inline; margin-left: 5px;" onsubmit="return confirm('確定要將該會員強制列入永久黑名單嗎？此操作將使他無法再申請領養。');">
                                <input type="hidden" name="adopter_id" value="<?= $row['adopter_id']; ?>">
                                <input type="hidden" name="action" value="ban">
                                <button type="submit" class="btn btn-ban">🚫 強制封鎖</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endwhile; else: ?>
                <tr><td colspan="6" style="text-align:center; padding:30px; color:#94a3b8;">目前尚無註冊會員。</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

</body>
</html>