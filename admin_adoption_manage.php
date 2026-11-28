<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'db.php';

$message = "";

// --- 1. 處理審核邏輯 ---
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_status"])) {
    $adoption_id = intval($_POST["adoption_id"] ?? 0);
    $pet_id      = intval($_POST["pet_id"] ?? 0);
    $new_status  = $_POST["status"] ?? "";
    $admin_id    = $_SESSION["admin_id"] ?? null;

    if ($adoption_id > 0) {
        $conn->begin_transaction();
        try {
            if ($new_status === '已認養') {
                // 通過：記錄 pickup_date（線下領取時間）與確認管理員
                $stmt1 = $conn->prepare(
                    "UPDATE adoption SET status=?, pickup_date=NOW(), confirmed_by=? WHERE adoption_id=?"
                );
                $stmt1->bind_param("sii", $new_status, $admin_id, $adoption_id);
                $stmt1->execute();
                $stmt1->close();

                // 同步更新寵物狀態
                if ($pet_id > 0) {
                    $stmt2 = $conn->prepare("UPDATE pet SET status='已認養' WHERE pet_id=?");
                    $stmt2->bind_param("i", $pet_id);
                    $stmt2->execute();
                    if ($stmt2->affected_rows === 0) {
                        throw new Exception("寵物表更新失敗，請確認 pet_id #$pet_id 是否存在");
                    }
                    $stmt2->close();
                } else {
                    throw new Exception("接收到的 pet_id 無效");
                }
                $message = "✅ 審核通過！寵物 #$pet_id 已搬移至已領養列表，領取時間已記錄。";

            } else {
                // 拒絕：僅更新狀態
                $stmt1 = $conn->prepare("UPDATE adoption SET status=? WHERE adoption_id=?");
                $stmt1->bind_param("si", $new_status, $adoption_id);
                $stmt1->execute();
                $stmt1->close();
                $message = "📋 已將申請單 #$adoption_id 標記為拒絕。";
            }

            $conn->commit();
        } catch (Exception $e) {
            $conn->rollback();
            $message = "❌ 系統錯誤：" . $e->getMessage();
        }
    }
}

// 💡 修正 2：查詢待處理申請 (使用 JOIN 撈取 adopter 的 name 和 phone)
$sql_pending = "SELECT a.*, p.breed, u.name AS adopter_name, u.phone AS adopter_phone 
                FROM adoption a
                JOIN pet p ON a.pet_id = p.pet_id
                LEFT JOIN adopter u ON a.adopter_id = u.adopter_id
                WHERE a.status = '申請中'
                ORDER BY a.adoption_id DESC";
$result_pending = $conn->query($sql_pending);

// 💡 修正 3：查詢歷史紀錄 (同樣使用 JOIN 撈取 adopter 的 name)
$sql_history = "SELECT a.*, p.breed, 
                       u.name AS adopter_name,
                       adm.name AS confirmed_name
                FROM adoption a
                JOIN pet p ON a.pet_id = p.pet_id
                LEFT JOIN adopter u ON a.adopter_id = u.adopter_id
                LEFT JOIN admin adm ON a.confirmed_by = adm.admin_id
                WHERE a.status IN ('已認養', '拒絕')
                ORDER BY a.adoption_id DESC";
$result_history = $conn->query($sql_history);
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <title>認養申請管理</title>
    <style>
        body { font-family: Arial, "微軟正黑體", sans-serif; background: #f1f5f9; margin: 0; }
        .navbar { background: #334155; color: #fff; padding: 12px 24px; display: flex; justify-content: space-between; align-items: center; }
        .navbar .brand { font-size: 22px; font-weight: bold; }
        .navbar .nav-links a { color: #fff; text-decoration: none; margin-left: 16px; font-size: 16px; opacity: 0.8; }
        .navbar .nav-links a:hover { opacity: 1; }
        .navbar .nav-links a.active { font-weight: bold; opacity: 1; border-bottom: 2px solid #fff; padding-bottom: 4px; }

        .container { max-width: 1400px; margin: 24px auto; padding: 0 16px; }
        .message { background: #dcfce7; color: #166534; padding: 15px; border-radius: 8px; margin-bottom: 20px; text-align: center; font-weight: bold; border: 1px solid #bbf7d0; font-size: 14px; }
        .table-card { background: #fff; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.08); overflow: hidden; margin-bottom: 40px; padding: 24px; }
        .table-card h2 { color: #475569; margin-top: 0; margin-bottom: 20px; font-size: 20px; }

        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th { background: #f8fafc; padding: 15px 10px; text-align: left; color: #475569; border-bottom: 2px solid #e2e8f0; }
        td { padding: 15px 10px; border-top: 1px solid #f1f5f9; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }

        .btn { padding: 8px 16px; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; font-size: 13px; }
        .btn-approve { background: #22c55e; color: #fff; margin-right: 5px; }
        .btn-approve:hover { background: #16a34a; }
        .btn-reject { background: #ef4444; color: #fff; }
        .btn-reject:hover { background: #dc2626; }

        .status-badge { padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: bold; border: 1px solid transparent; }
        .approved { background: #dcfce7; color: #166534; border-color: #bbf7d0; }
        .rejected { background: #fee2e2; color: #991b1b; border-color: #fca5a5; }

        .pickup-info { font-size: 12px; color: #64748b; margin-top: 4px; }
    </style>
</head>
<body>

<div class="navbar">
    <div class="brand">後台管理系統</div>
    <div class="nav-links">
        <a href="admin_dashboard.php">儀表板</a>
        <a href="admin_adoption_manage.php" class="active">認養管理</a>
        <a href="admin_pet_manage.php">待領養管理</a>
        <a href="admin_pet_history.php">已領養列表</a>
        <a href="logout.php">登出</a>
    </div>
</div>

<div class="container">
    <h1>認養申請審核</h1>

    <?php if ($message): ?>
        <div class="message"><?= $message; ?></div>
    <?php endif; ?>

    <div class="table-card">
        <h2>⌛ 待處理申請</h2>
        <table>
            <thead>
                <tr>
                    <th>申請人</th>
                    <th>寵物</th>
                    <th>電話</th>
                    <th>備註</th>
                    <th>操作</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result_pending && $result_pending->num_rows > 0): while ($row = $result_pending->fetch_assoc()): ?>
                <tr>
                    <td>
                        <strong style="font-size:15px; color:#1e293b;"><?= htmlspecialchars($row['adopter_name'] ?? '已註銷會員'); ?></strong>
                    </td>
                    <td>#<?= $row['pet_id']; ?> (<strong><?= htmlspecialchars($row['breed']); ?></strong>)</td>
                    <td><?= htmlspecialchars($row['adopter_phone'] ?? '—'); ?></td>
                    <td style="color:#475569;"><?= htmlspecialchars($row['note']); ?></td>
                    <td>
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="adoption_id" value="<?= $row['adoption_id']; ?>">
                            <input type="hidden" name="pet_id"      value="<?= $row['pet_id']; ?>">
                            <input type="hidden" name="status"      value="已認養">
                            <button type="submit" name="update_status" class="btn btn-approve"
                                    onclick="return confirm('確認通過並記錄今日為線下領取日期？');">
                                ✅ 通過（記錄領取時間）
                            </button>
                        </form>
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="adoption_id" value="<?= $row['adoption_id']; ?>">
                            <input type="hidden" name="status"      value="拒絕">
                            <button type="submit" name="update_status" class="btn btn-reject">拒絕</button>
                        </form>
                    </td>
                </tr>
                <?php endwhile; else: ?>
                <tr><td colspan="5" style="text-align:center; padding:30px; color:#94a3b8;">尚無待處理申請</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="table-card">
        <h2>📋 歷史紀錄</h2>
        <table>
            <thead>
                <tr>
                    <th>申請人</th>
                    <th>寵物</th>
                    <th>審核結果</th>
                    <th>🏠 線下領取時間</th>
                    <th>確認管理員</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result_history && $result_history->num_rows > 0): while ($row = $result_history->fetch_assoc()): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($row['adopter_name'] ?? '已註銷會員'); ?></strong></td>
                    <td>#<?= $row['pet_id']; ?> (<strong><?= htmlspecialchars($row['breed']); ?></strong>)</td>
                    <td>
                        <span class="status-badge <?= ($row['status'] === '已認養') ? 'approved' : 'rejected'; ?>">
                            <?= $row['status']; ?>
                        </span>
                    </td>
                    <td>
                        <?php if (!empty($row['pickup_date'])): ?>
                            <strong style="color:#166534;"><?= $row['pickup_date']; ?></strong>
                        <?php else: ?>
                            <span style="color:#94a3b8;">—</span>
                        <?php endif; ?>
                    </td>
                    <td><?= htmlspecialchars($row['confirmed_name'] ?? '—'); ?></td>
                </tr>
                <?php endwhile; else: ?>
                <tr><td colspan="5" style="text-align:center; padding:30px; color:#94a3b8;">目前尚無歷史紀錄。</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

</body>
</html>