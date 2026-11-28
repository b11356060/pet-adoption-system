<?php
session_start();
require_once 'db.php';

$message = "";
$pet_id  = intval($_GET['id'] ?? 0);

if ($pet_id <= 0) {
    header("Location: admin_pet_manage.php");
    exit;
}

// ── 輔助函式 ────────────────────────────────────────────────
function calcAge(?string $birthday): string {
    if (empty($birthday)) return '未知年齡';
    $d    = new DateTime($birthday);
    $diff = $d->diff(new DateTime());
    return $diff->y . '歲' . $diff->m . '個月';
}

// ── 刪除單張照片 ─────────────────────────────────────────────
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["delete_photo"])) {
    $photo_id = intval($_POST["photo_id"] ?? 0);
    if ($photo_id > 0) {
        $sp = $conn->prepare("SELECT photo_path FROM pet_photo WHERE photo_id=? AND pet_id=?");
        $sp->bind_param("ii", $photo_id, $pet_id);
        $sp->execute();
        $pr = $sp->get_result()->fetch_assoc();
        $sp->close();
        if ($pr) {
            @unlink(__DIR__ . DIRECTORY_SEPARATOR . $pr['photo_path']);
            $sd = $conn->prepare("DELETE FROM pet_photo WHERE photo_id=?");
            $sd->bind_param("i", $photo_id);
            $sd->execute();
            $sd->close();
            $message = "✅ 照片已刪除";
        }
    }
}

// ── 處理更新 (💡 修改判斷方式：只要是 POST 而且不是刪照片，就強制執行儲存) ──
if ($_SERVER["REQUEST_METHOD"] === "POST" && !isset($_POST["delete_photo"])) {
    $breed       = $_POST["breed"]       ?? "";
    $gender      = $_POST["gender"]      ?? "";
    $birthday    = !empty($_POST["birthday"]) ? $_POST["birthday"] : null;
    $personality = $_POST["personality"] ?? "";
    $body_type   = $_POST["body_type"]   ?? "";
    $color       = $_POST["color"]       ?? "";
    $neutered    = $_POST["neutered"]    ?? "";
    $status      = $_POST["status"]      ?? "";
    $intake_date = $_POST["intake_date"] ?? "";
    $note        = $_POST["note"]        ?? "";

    $sql  = "UPDATE pet SET breed=?, gender=?, birthday=?, personality=?, body_type=?,
             color=?, neutered=?, status=?, intake_date=?, note=? WHERE pet_id=?";
    $stmt = $conn->prepare($sql);
    
    $stmt->bind_param("ssssssssssi",
        $breed, $gender, $birthday,
        $personality, $body_type, $color,
        $neutered, $status, $intake_date, $note, $pet_id);

    if ($stmt->execute()) {
        $stmt->close();
        $message = "✅ 寵物基本資料更新成功！";

        // 處理照片上傳
        if (!empty($_FILES["new_photos"]["name"][0])) {
            $uploadDir = __DIR__ . "/uploads/pets/";
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }

            // 取目前最大 sort_order
            $sr = $conn->query("SELECT COALESCE(MAX(sort_order),0)+1 AS next_sort FROM pet_photo WHERE pet_id=$pet_id");
            $sort = (int)$sr->fetch_assoc()['next_sort'];

            foreach ($_FILES["new_photos"]["error"] as $idx => $err) {
                if ($err === UPLOAD_ERR_NO_FILE) continue;
                
                if ($err !== UPLOAD_ERR_OK) {
                    if ($err === 1 || $err === 2) {
                        $message .= " ⚠️ 照片太大了！請壓縮至 2MB 以下再試。";
                    }
                    continue;
                }

                $ext      = strtolower(pathinfo($_FILES["new_photos"]["name"][$idx], PATHINFO_EXTENSION));
                $allowed  = ['jpg','jpeg','png','gif','webp'];
                if (!in_array($ext, $allowed)) continue;

                $fileName = "pet_" . date("Ymd_His") . "_" . uniqid() . "." . $ext;
                
                if (move_uploaded_file($_FILES["new_photos"]["tmp_name"][$idx], $uploadDir . $fileName)) {
                    $photo_path = "uploads/pets/" . $fileName;
                    $sp = $conn->prepare("INSERT INTO pet_photo (pet_id, photo_path, sort_order) VALUES (?, ?, ?)");
                    $sp->bind_param("isi", $pet_id, $photo_path, $sort);
                    $sp->execute();
                    $sp->close();
                    $sort++;
                }
            }
        }
    } else {
        $message = "❌ 更新失敗：" . $conn->error;
        $stmt->close();
    }
}

// ── 取得最新寵物資料 ─────────────────────────────────────────────
$stmt = $conn->prepare("SELECT * FROM pet WHERE pet_id = ?");
$stmt->bind_param("i", $pet_id);
$stmt->execute();
$pet = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$pet) { echo "找不到該寵物資料！"; exit; }

// ── 取得照片陣列 (相容免費主機的安全寫法) ─────────────────────────────────
$photos_result = $conn->query("SELECT * FROM pet_photo WHERE pet_id=$pet_id ORDER BY sort_order ASC");
$photos = [];
if ($photos_result) {
    while ($row = $photos_result->fetch_assoc()) {
        $photos[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <title>編輯寵物資料</title>
    <style>
        body { font-family: Arial, "微軟正黑體", sans-serif; margin: 0; background: #f1f5f9; }
        .navbar { background: #334155; color: #fff; padding: 12px 24px; display: flex; justify-content: space-between; align-items: center; }
        .navbar .brand { font-size: 22px; font-weight: bold; }
        .navbar .nav-links a { color: #fff; text-decoration: none; margin-left: 16px; font-size: 16px; opacity: 0.8; }
        .navbar .nav-links a:hover { opacity: 1; }

        .container { max-width: 860px; margin: 30px auto; padding: 0 16px; }
        .card { background: #fff; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.08); padding: 30px; margin-bottom: 24px; }
        .card h2 { margin-top: 0; margin-bottom: 24px; color: #1e293b; border-bottom: 2px solid #f1f5f9; padding-bottom: 10px; }
        .message { padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; font-size: 14px; text-align: center; font-weight: bold; background: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd; }
        .msg-success { background: #dcfce7; color: #166534; border-color: #bbf7d0; }

        .form-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; }
        .form-grid .full-width { grid-column: span 2; }
        .form-group { display: flex; flex-direction: column; }
        .form-group label { margin-bottom: 6px; font-weight: bold; font-size: 14px; color: #475569; }
        input, select, textarea { padding: 10px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14px; background: #fff; box-sizing: border-box; width: 100%; }
        input:focus, select:focus, textarea:focus { outline: none; border-color: #334155; box-shadow: 0 0 0 2px rgba(51,65,85,0.1); }
        .hint { font-size: 12px; color: #94a3b8; margin-top: 4px; }

        .btn-group { margin-top: 24px; display: flex; gap: 12px; }
        .btn { padding: 10px 20px; border: none; border-radius: 8px; cursor: pointer; font-size: 14px; font-weight: bold; text-decoration: none; text-align: center; }
        .btn-update { background: #334155; color: #fff; }
        .btn-update:hover { background: #1e293b; }
        .btn-cancel { background: #94a3b8; color: #fff; }
        .btn-cancel:hover { background: #64748b; }
        .btn-danger-sm { background: #ef4444; color: #fff; border: none; border-radius: 4px; padding: 4px 10px; cursor: pointer; font-size: 12px; margin-top: 5px;}

        /* 照片管理區 */
        .photo-grid { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 12px; }
        .photo-item { position: relative; display: flex; flex-direction: column; align-items: center;}
        .photo-item img { width: 100px; height: 100px; object-fit: cover; border-radius: 8px; border: 2px solid #e2e8f0; display: block; }
        .photo-item .badge { position: absolute; top: 4px; left: 4px; background: #f59e0b; color: #fff; font-size: 10px; padding: 2px 6px; border-radius: 4px; }
    </style>
</head>
<body>
<div class="navbar">
    <div class="brand">後台管理系統</div>
    <div class="nav-links">
        <a href="admin_dashboard.php">儀表板</a>
        <a href="admin_pet_manage.php">返回待領養管理</a>
    </div>
</div>

<div class="container">
    <div class="card">
        <h2>✏️ 編輯寵物資料（編號: <?= $pet['pet_id'] ?>）</h2>

        <?php if ($message): ?>
            <div class="message <?= strpos($message, '✅') !== false ? 'msg-success' : '' ?>">
                <?= $message ?>
            </div>
        <?php endif; ?>

        <form method="post" action="admin_pet_edit.php?id=<?= $pet_id ?>" enctype="multipart/form-data">
            <div class="form-grid">
                <div class="form-group">
                    <label>品種 *</label>
                    <input type="text" name="breed" value="<?= htmlspecialchars($pet['breed']) ?>" required>
                </div>
                <div class="form-group">
                    <label>性別 *</label>
                    <select name="gender" required>
                        <option value="公" <?= $pet['gender']=='公'?'selected':'' ?>>公</option>
                        <option value="母" <?= $pet['gender']=='母'?'selected':'' ?>>母</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>🎂 生日</label>
                    <input type="date" name="birthday"
                           value="<?= htmlspecialchars($pet['birthday'] ?? '') ?>"
                           max="<?= date('Y-m-d') ?>">
                    <span class="hint" style="color: #0369a1; font-weight: bold;">
                        💡 目前動態計算年齡：<?= calcAge($pet['birthday'] ?? null) ?>
                    </span>
                </div>
                <div class="form-group">
                    <label>個性 *</label>
                    <input type="text" name="personality" value="<?= htmlspecialchars($pet['personality']) ?>" required>
                </div>
                <div class="form-group">
                    <label>體型</label>
                    <select name="body_type">
                        <option value="小型" <?= $pet['body_type']=='小型'?'selected':'' ?>>小型</option>
                        <option value="中型" <?= $pet['body_type']=='中型'?'selected':'' ?>>中型</option>
                        <option value="大型" <?= $pet['body_type']=='大型'?'selected':'' ?>>大型</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>毛色</label>
                    <input type="text" name="color" value="<?= htmlspecialchars($pet['color'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label>是否結紮</label>
                    <select name="neutered">
                        <option value="已結紮" <?= $pet['neutered']=='已結紮'?'selected':'' ?>>已結紮</option>
                        <option value="未結紮" <?= $pet['neutered']=='未結紮'?'selected':'' ?>>未結紮</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>狀態</label>
                    <select name="status">
                        <option value="待認養" <?= $pet['status']=='待認養'?'selected':'' ?>>待認養</option>
                        <option value="申請中" <?= $pet['status']=='申請中'?'selected':'' ?>>申請中</option>
                        <option value="已認養" <?= $pet['status']=='已認養'?'selected':'' ?>>已認養</option>
                    </select>
                </div>
                <div class="form-group full-width">
                    <label>入所日期</label>
                    <input type="date" name="intake_date" value="<?= htmlspecialchars($pet['intake_date'] ?? '') ?>">
                </div>
                <div class="form-group full-width">
                    <label>備註</label>
                    <textarea name="note" rows="3"><?= htmlspecialchars($pet['note'] ?? '') ?></textarea>
                </div>

                <div class="form-group full-width">
                    <label>🖼️ 現有照片（第一張為主圖）</label>
                    <?php if (empty($photos)): ?>
                        <p style="color:#94a3b8; font-size:13px;">目前沒有照片</p>
                    <?php else: ?>
                        <div class="photo-grid">
                            <?php foreach ($photos as $i => $photo): ?>
                            <div class="photo-item">
                                <?php if ($i === 0): ?>
                                    <span class="badge">主圖</span>
                                <?php endif; ?>
                                <img src="<?= htmlspecialchars($photo['photo_path']) ?>" alt="照片">
                                <button type="submit" name="delete_photo" value="1" onclick="this.form.photo_id.value='<?= $photo['photo_id'] ?>'; return confirm('確定刪除這張照片？');" class="btn-danger-sm">刪除</button>
                            </div>
                            <?php endforeach; ?>
                            <input type="hidden" name="photo_id" value="">
                        </div>
                    <?php endif; ?>
                </div>

                <div class="form-group full-width">
                    <label>➕ 新增照片（可多選）</label>
                    <input type="file" name="new_photos[]" multiple accept="image/*">
                    <span class="hint">支援 jpg / png / gif / webp，新上傳的照片會排在現有照片之後（⚠️ 請儘量低於 2MB）</span>
                </div>
            </div>

            <div class="btn-group">
                <button type="submit" class="btn btn-update">儲存變更</button>
                <a href="admin_pet_manage.php" class="btn btn-cancel">取消</a>
            </div>
        </form>
    </div>
</div>
</body>
</html>