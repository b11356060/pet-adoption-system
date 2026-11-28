<?php
session_start();
require_once 'db.php';

$message = "";

// ── 輔助函式：計算年齡字串 ──────────────────────────────────
function calcAge(?string $birthday): string {
    if (empty($birthday)) return '未知年齡';
    $d    = new DateTime($birthday);
    $diff = $d->diff(new DateTime());
    return $diff->y . '歲' . $diff->m . '個月';
}

// ── 處理刪除 ────────────────────────────────────────────────
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["delete_pet"])) {
    $pet_id = intval($_POST["pet_id"] ?? 0);
    if ($pet_id > 0) {
        // 外鍵 CASCADE 會自動刪除 pet_photo，無需手動
        $stmt = $conn->prepare("DELETE FROM pet WHERE pet_id = ?");
        $stmt->bind_param("i", $pet_id);
        if ($stmt->execute()) { $message = "✅ 刪除寵物成功！"; }
        $stmt->close();
    }
}

// ── 處理新增 ────────────────────────────────────────────────
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_pet"])) {
    $breed       = $_POST["breed"]       ?? "";
    $gender      = $_POST["gender"]      ?? "";
    $birthday    = !empty($_POST["birthday"]) ? $_POST["birthday"] : null; // ← 確保空值寫入 null
    $personality = trim($_POST["personality"] ?? "");
    $body_type   = $_POST["body_type"]   ?? "";
    $color       = $_POST["color"]       ?? "";
    $note        = $_POST["note"]        ?? "";
    $neutered    = $_POST["neutered"]    ?? "";
    $intake_date = !empty($_POST["intake_date"]) ? $_POST["intake_date"] : date("Y-m-d");
    $status      = "待認養";

    // 💡 修正 1：移除寫入 age 的動作，因為資料庫已經沒有這個欄位了
    $sql  = "INSERT INTO pet (breed, gender, birthday, personality, body_type, color, note, neutered, intake_date, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    
    // 參數變成 10 個字串 (s)
    $stmt->bind_param("ssssssssss",
        $breed, $gender, $birthday,
        $personality, $body_type, $color, $note,
        $neutered, $intake_date, $status);

    if ($stmt->execute()) {
        $new_pet_id = $conn->insert_id;
        $stmt->close();

        // ── 處理多張照片 ──────────────────────────────────
        if (!empty($_FILES["photos"]["name"][0])) {
            $uploadDir = "uploads/pets/";
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

            $sort = 0;
            foreach ($_FILES["photos"]["error"] as $idx => $err) {
                if ($err !== UPLOAD_ERR_OK) continue;

                $ext      = strtolower(pathinfo($_FILES["photos"]["name"][$idx], PATHINFO_EXTENSION));
                $allowed  = ['jpg','jpeg','png','gif','webp'];
                if (!in_array($ext, $allowed)) continue;

                $fileName = "pet_" . date("Ymd_His") . "_" . uniqid() . "." . $ext;
                if (move_uploaded_file($_FILES["photos"]["tmp_name"][$idx], $uploadDir . $fileName)) {
                    $photo_path = $uploadDir . $fileName;
                    $sp = $conn->prepare("INSERT INTO pet_photo (pet_id, photo_path, sort_order) VALUES (?, ?, ?)");
                    $sp->bind_param("isi", $new_pet_id, $photo_path, $sort);
                    $sp->execute();
                    $sp->close();
                    $sort++;
                }
            }
        }

        $message = "✅ 新增寵物成功！";
    } else {
        $message = "❌ 新增失敗：" . $conn->error;
        $stmt->close();
    }
}

// 💡 修正 2：加入狀態篩選器邏輯 (預設顯示「待認養」)
$filter_status = $_GET['status'] ?? '待認養';
$allowed_statuses = ['待認養', '申請中', '已認養'];
if (!in_array($filter_status, $allowed_statuses)) {
    $filter_status = '待認養';
}

// ── 查詢寵物（依據篩選狀態）───────────────────────────
$sql_select = "
    SELECT p.*,
           (SELECT pp.photo_path FROM pet_photo pp
            WHERE pp.pet_id = p.pet_id
            ORDER BY pp.sort_order ASC LIMIT 1) AS main_photo
    FROM pet p
    WHERE p.status = ?
    ORDER BY p.pet_id DESC
";
$stmt_select = $conn->prepare($sql_select);
$stmt_select->bind_param("s", $filter_status);
$stmt_select->execute();
$result_pet = $stmt_select->get_result();
$stmt_select->close();
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <title>待領養寵物管理</title>
    <style>
        body { font-family: Arial, "微軟正黑體", sans-serif; margin: 0; background: #f1f5f9; }
        .navbar { background: #334155; color: #fff; padding: 12px 24px; display: flex; justify-content: space-between; align-items: center; }
        .navbar .brand { font-size: 22px; font-weight: bold; }
        .navbar .nav-links a { color: #fff; text-decoration: none; margin-left: 16px; font-size: 16px; opacity: 0.8; }
        .navbar .nav-links a:hover { opacity: 1; }
        .navbar .nav-links a.active { font-weight: bold; opacity: 1; border-bottom: 2px solid #fff; padding-bottom: 4px; }

        .container { max-width: 1400px; margin: 24px auto; padding: 0 16px; }
        .message { padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; font-size: 14px; background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; font-weight: bold; text-align: center; }
        .form-section, .table-wrapper { background: #fff; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.08); padding: 24px; margin-bottom: 24px; }
        .form-section h2, .table-wrapper h2 { color: #475569; margin-top: 0; margin-bottom: 20px; }
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 16px; margin-bottom: 20px; }
        .form-group { display: flex; flex-direction: column; }
        .form-group label { margin-bottom: 6px; font-weight: bold; font-size: 14px; color: #475569; }
        input, select, textarea { padding: 10px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14px; background: #fff; }
        input:focus, select:focus, textarea:focus { outline: none; border-color: #334155; box-shadow: 0 0 0 2px rgba(51,65,85,0.1); }
        .btn { padding: 8px 16px; border: none; border-radius: 6px; cursor: pointer; text-decoration: none; font-size: 13px; font-weight: bold; display: inline-block; }
        .btn-primary { background: #334155; color: #fff; }
        .btn-primary:hover { background: #1e293b; }
        .btn-edit { background: #0ea5e9; color: #fff; }
        .btn-edit:hover { background: #0284c7; }
        .btn-danger { background: #ef4444; color: #fff; }
        .btn-danger:hover { background: #dc2626; }

        table { width: 100%; border-collapse: collapse; font-size: 14px; margin-top: 10px; }
        th { text-align: left; background: #f8fafc; padding: 15px 10px; border-bottom: 2px solid #e2e8f0; color: #475569; }
        td { padding: 15px 10px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
        .pet-thumb { width: 60px; height: 60px; object-fit: cover; border-radius: 8px; background: #eee; }

        .hint { font-size: 12px; color: #94a3b8; margin-top: 4px; }
    </style>
</head>
<body>
<div class="navbar">
    <div class="brand">後台管理系統</div>
    <div class="nav-links">
        <a href="admin_dashboard.php">儀表板</a>
        <a href="admin_adoption_manage.php">認養管理</a>
        <a href="admin_pet_manage.php" class="active">寵物資料管理</a>
        <a href="admin_medical_manage.php">醫療管理</a>
        <a href="logout.php">登出</a>
    </div>
</div>

<div class="container">
    <h1>寵物資料管理</h1>
    <?php if ($message): ?><div class="message"><?= htmlspecialchars($message) ?></div><?php endif; ?>

    <div class="form-section">
        <h2>新增寵物</h2>
        <form method="post" enctype="multipart/form-data">
            <div class="form-grid">
                <div class="form-group">
                    <label>品種 *</label>
                    <input type="text" name="breed" required>
                </div>
                <div class="form-group">
                    <label>性別 *</label>
                    <select name="gender" required>
                        <option value="公">公</option>
                        <option value="母">母</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>🎂 生日 (用以計算年齡)</label>
                    <input type="date" name="birthday" max="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="form-group">
                    <label>個性 *</label>
                    <input type="text" name="personality" required>
                </div>
                <div class="form-group">
                    <label>體型</label>
                    <select name="body_type">
                        <option value="小型">小型</option>
                        <option value="中型">中型</option>
                        <option value="大型">大型</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>毛色</label>
                    <input type="text" name="color">
                </div>
                <div class="form-group">
                    <label>是否結紮</label>
                    <select name="neutered">
                        <option value="已結紮">已結紮</option>
                        <option value="未結紮">未結紮</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>入所日期</label>
                    <input type="date" name="intake_date" value="<?= date('Y-m-d') ?>">
                </div>
            </div>
            <div class="form-group" style="margin-bottom:15px;">
                <label>備註</label>
                <textarea name="note" rows="2"></textarea>
            </div>
            <div class="form-group" style="margin-bottom:15px;">
                <label>🖼️ 照片（可選擇多張）</label>
                <input type="file" name="photos[]" multiple accept="image/*">
                <span class="hint">第一張為主圖，支援 jpg / png / gif / webp，可一次選取多張</span>
            </div>
            <button type="submit" name="add_pet" class="btn btn-primary">新增寵物</button>
        </form>
    </div>

    <div class="table-wrapper">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h2 style="margin: 0;">寵物列表</h2>
            
            <form method="GET" action="admin_pet_manage.php" style="margin: 0; background: #f8fafc; padding: 10px 15px; border-radius: 8px; border: 1px solid #e2e8f0;">
                <label for="status-filter" style="font-weight: bold; color: #475569; margin-right: 10px;">🔍 檢視狀態：</label>
                <select name="status" id="status-filter" onchange="this.form.submit()" style="padding: 6px 12px; border-radius: 6px; border: 1px solid #cbd5e1; font-size: 14px; cursor: pointer; width: auto;">
                    <option value="待認養" <?= $filter_status === '待認養' ? 'selected' : '' ?>>🟢 待認養 (找家中)</option>
                    <option value="申請中" <?= $filter_status === '申請中' ? 'selected' : '' ?>>🟡 申請中 (審核中)</option>
                    <option value="已認養" <?= $filter_status === '已認養' ? 'selected' : '' ?>>🎓 已認養 (歷史紀錄)</option>
                </select>
            </form>
        </div>

        <table>
            <thead>
                <tr>
                    <th>編號</th>
                    <th>照片</th>
                    <th>品種</th>
                    <th>性別</th>
                    <th>年齡</th>
                    <th>個性</th>
                    <th>體型</th>
                    <th>毛色</th>
                    <th>結紮</th>
                    <th>入所日期</th>
                    <th>備註</th>
                    <th>操作</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result_pet && $result_pet->num_rows > 0): while ($row = $result_pet->fetch_assoc()): ?>
                <tr>
                    <td><?= $row['pet_id'] ?></td>
                    <td>
                        <?php if ($row['main_photo']): ?>
                            <img src="<?= htmlspecialchars($row['main_photo']) ?>" class="pet-thumb">
                        <?php else: ?>
                            <div class="pet-thumb" style="display:flex;align-items:center;justify-content:center;font-size:10px;color:#999;">無照片</div>
                        <?php endif; ?>
                    </td>
                    <td><strong><?= htmlspecialchars($row['breed']) ?></strong></td>
                    <td><?= $row['gender'] ?></td>
                    <td>
                        <?= calcAge($row['birthday']) ?>
                    </td>
                    <td><?= htmlspecialchars($row['personality']) ?></td>
                    <td><?= htmlspecialchars($row['body_type']) ?></td>
                    <td><?= htmlspecialchars($row['color'] ?? '-') ?></td>
                    <td><?= htmlspecialchars($row['neutered'] ?? '-') ?></td>
                    <td><?= htmlspecialchars($row['intake_date'] ?? '-') ?></td>
                    <td>
                        <div style="max-width:150px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"
                             title="<?= htmlspecialchars($row['note']) ?>">
                            <?= htmlspecialchars($row['note']) ?>
                        </div>
                    </td>
                    <td style="white-space:nowrap;">
                        <?php if ($row['status'] !== '已認養'): ?>
                            <a href="admin_pet_edit.php?id=<?= $row['pet_id'] ?>" class="btn btn-edit">編輯</a>
                            <form method="post" style="display:inline;" onsubmit="return confirm('確定要刪除這筆寵物資料嗎？\n注意：這會連帶刪除這隻寵物所有的【醫療紀錄】與【照片】喔！');">
                                <input type="hidden" name="pet_id" value="<?= $row['pet_id'] ?>">
                                <button type="submit" name="delete_pet" class="btn btn-danger">刪除</button>
                            </form>
                        <?php else: ?>
                            <span style="font-size: 12px; color: #94a3b8;">不可修改</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endwhile; else: ?>
                <tr><td colspan="12" style="text-align:center; padding:30px; color:#94a3b8;">目前沒有符合此狀態的寵物資料。</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
</body>
</html>