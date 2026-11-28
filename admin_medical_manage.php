<?php
session_start();
require_once 'db.php';

$message = "";
$action = $_GET['action'] ?? '';
$edit_medical_id = intval($_GET['id'] ?? 0);

// --- 邏輯處理 1：處理「刪除」醫療紀錄 ---
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["delete_medical"])) {
    $medical_id = intval($_POST["medical_id"] ?? 0);
    if ($medical_id > 0) {
        $sql_delete = "DELETE FROM medical_record WHERE medical_id = ?";
        $stmt = $conn->prepare($sql_delete);
        $stmt->bind_param("i", $medical_id);
        if ($stmt->execute()) { $message = "✅ 刪除醫療紀錄成功！"; } else { $message = "❌ 刪除失敗：" . $conn->error; }
        $stmt->close();
    }
}

// --- 邏輯處理 2：處理「新增」醫療紀錄 (僅在列表模式處理) ---
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_medical"])) {
    $pet_id = intval($_POST["pet_id"] ?? 0);
    $visit_date = $_POST["visit_date"] ?? "";
    $diagnosis = trim($_POST["diagnosis"] ?? "");
    $treatment = trim($_POST["treatment"] ?? "");
    $cost = $_POST["cost"] !== "" ? floatval($_POST["cost"]) : null;

    if ($pet_id > 0 && !empty($visit_date) && !empty($diagnosis)) {
        $sql = "INSERT INTO medical_record (pet_id, visit_date, diagnosis, treatment, cost) VALUES (?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("isssd", $pet_id, $visit_date, $diagnosis, $treatment, $cost);
        if ($stmt->execute()) {
            $message = "✅ 新增醫療紀錄成功！";
        } else {
            $message = "❌ 新增失敗：" . $conn->error;
        }
        $stmt->close();
    } else {
        $message = "❌ 請填寫所有必填欄位！";
    }
}

// --- 邏輯處理 3：處理「完整修改儲存」醫療紀錄 (編輯模式功能) ---
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_medical"]) && $edit_medical_id > 0) {
    $pet_id = intval($_POST["pet_id"] ?? 0);
    $visit_date = $_POST["visit_date"] ?? "";
    $diagnosis = trim($_POST["diagnosis"] ?? "");
    $treatment = trim($_POST["treatment"] ?? "");
    $cost = $_POST["cost"] !== "" ? floatval($_POST["cost"]) : null;

    if ($pet_id > 0 && !empty($visit_date) && !empty($diagnosis)) {
        $sql_update = "UPDATE medical_record SET pet_id=?, visit_date=?, diagnosis=?, treatment=?, cost=? WHERE medical_id=?";
        $stmt = $conn->prepare($sql_update);
        $stmt->bind_param("isssdi", $pet_id, $visit_date, $diagnosis, $treatment, $cost, $edit_medical_id);
        if ($stmt->execute()) {
            $message = "✅ 醫療紀錄更新成功！";
            $action = ''; // 儲存成功後切換回列表模式
        } else {
            $message = "❌ 更新失敗：" . $conn->error;
        }
        $stmt->close();
    } else {
        $message = "❌ 請填寫所有必填欄位！";
    }
}

// --- 資料查詢 1：如果是編輯模式，撈取該筆醫療紀錄當前資料 ---
$edit_medical = null;
if ($action === 'edit' && $edit_medical_id > 0) {
    $stmt = $conn->prepare("SELECT * FROM medical_record WHERE medical_id = ?");
    $stmt->bind_param("i", $edit_medical_id);
    $stmt->execute();
    $edit_medical = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$edit_medical) {
        $message = "❌ 找不到該筆醫療紀錄！";
        $action = ''; // 找不到則退回列表
    }
}

// --- 資料查詢 2：撈取醫療紀錄 (加入狀態篩選) ---
$filter_status = $_GET['status'] ?? '待認養';

// 確保篩選參數安全
$allowed_statuses = ['待認養', '已認養', '全部'];
if (!in_array($filter_status, $allowed_statuses)) {
    $filter_status = '待認養';
}

if ($filter_status === '全部') {
    // 撈取所有紀錄
    $sql_select = "SELECT m.*, p.breed, p.status AS pet_status FROM medical_record m 
                   JOIN pet p ON m.pet_id = p.pet_id 
                   ORDER BY m.visit_date DESC, m.medical_id DESC";
    $stmt_medical = $conn->prepare($sql_select);
} else {
    // 根據狀態篩選
    $sql_select = "SELECT m.*, p.breed, p.status AS pet_status FROM medical_record m 
                   JOIN pet p ON m.pet_id = p.pet_id 
                   WHERE p.status = ? 
                   ORDER BY m.visit_date DESC, m.medical_id DESC";
    $stmt_medical = $conn->prepare($sql_select);
    $stmt_medical->bind_param("s", $filter_status);
}
$stmt_medical->execute();
$result_medical = $stmt_medical->get_result();
$stmt_medical->close();

// --- 資料查詢 3：撈取所有寵物（供下拉選單使用，加入狀態標示） ---
$result_all_pets = $conn->query("SELECT pet_id, breed, status FROM pet ORDER BY pet_id DESC");
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <title><?= ($action === 'edit') ? '編輯醫療紀錄' : '醫療紀錄管理' ?></title>
    <style>
        body { font-family: Arial, "微軟正黑體", sans-serif; margin: 0; background: #f1f5f9; }
        /* 導覽列樣式 */
        .navbar { background: #334155; color: #fff; padding: 12px 24px; display: flex; justify-content: space-between; align-items: center; }
        .navbar .brand { font-size: 22px; font-weight: bold; }
        .navbar .nav-links a { color: #fff; text-decoration: none; margin-left: 16px; font-size: 16px; opacity: 0.8; }
        .navbar .nav-links a:hover { opacity: 1; }
        .navbar .nav-links a.active { font-weight: bold; opacity: 1; border-bottom: 2px solid #fff; padding-bottom: 4px; }
        
        .container { max-width: 1400px; margin: 24px auto; padding: 0 16px; }
        .container.edit-mode { max-width: 800px; margin-top: 30px; }
        
        .message { padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; font-size: 14px; background: #e2f1ff; color: #0369a1; border: 1px solid #bae6fd; font-weight: bold; text-align: center; }
        
        .form-section, .table-wrapper, .card { background: #fff; border-radius: 12px; box-shadow: 0 4px 12px rgba(0,0,0,0.08); padding: 24px; margin-bottom: 24px; }
        .card h2, .form-section h2, .table-wrapper h2 { color: #475569; margin-top: 0; margin-bottom: 20px; }
        
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 20px; }
        .edit-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 20px; }
        
        .form-group { display: flex; flex-direction: column; }
        .form-group label { margin-bottom: 6px; font-weight: bold; font-size: 14px; color: #475569; }
        
        input, select, textarea { padding: 10px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14px; background: #fff; box-sizing: border-box; width: 100%; }
        input:focus, select:focus, textarea:focus { outline: none; border-color: #334155; box-shadow: 0 0 0 2px rgba(51, 65, 85, 0.1); }
        
        /* 按鈕樣式 */
        .btn { padding: 8px 16px; border: none; border-radius: 6px; cursor: pointer; font-size: 13px; font-weight: bold; display: inline-block; text-decoration: none; text-align: center; }
        .btn-primary { background: #334155; color: #fff; }
        .btn-primary:hover { background: #1e293b; }
        .btn-danger { background: #ef4444; color: #fff; }
        .btn-danger:hover { background: #dc2626; }
        .btn-cancel { background: #94a3b8; color: #fff; }
        .btn-cancel:hover { background: #64748b; }
        .btn-group { margin-top: 24px; display: flex; gap: 12px; }
        
        table { width: 100%; border-collapse: collapse; font-size: 14px; margin-top: 10px; }
        th { text-align: left; background: #f8fafc; padding: 15px 10px; border-bottom: 2px solid #e2e8f0; color: #475569; }
        td { padding: 15px 10px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
        .cost { font-weight: bold; color: #b45309; }
        .status-badge { font-size: 12px; padding: 4px 8px; border-radius: 4px; font-weight: bold; }
        .status-available { background: #dcfce7; color: #166534; }
        .status-adopted { background: #f1f5f9; color: #475569; }
    </style>
</head>
<body>

<div class="navbar">
    <div class="brand">後台管理系統</div>
    <div class="nav-links">
        <a href="admin_dashboard.php">儀表板</a>
        <a href="admin_adoption_manage.php">認養管理</a>
        <a href="admin_pet_manage.php">待領養管理</a>
        <a href="admin_pet_history.php">已領養列表</a>
        <a href="admin_medical_manage.php" class="active">醫療管理</a>
        <a href="logout.php">登出</a>
    </div>
</div>

<?php if ($action === 'edit' && $edit_medical): ?>
    <div class="container edit-mode">
        <div class="card">
            <h2>✏️ 編輯醫療紀錄 (紀錄編號: <?= $edit_medical['medical_id'] ?>)</h2>
            
            <?php if ($message): ?><div class="message"><?= $message ?></div><?php endif; ?>

            <form method="post">
                <div class="edit-grid">
                    <div class="form-group">
                        <label>對應寵物 *</label>
                        <select name="pet_id" required>
                            <?php 
                            if ($result_all_pets) {
                                $result_all_pets->data_seek(0);
                                while($p = $result_all_pets->fetch_assoc()): 
                            ?>
                                <option value="<?= $p['pet_id'] ?>" <?= $p['pet_id'] == $edit_medical['pet_id'] ? 'selected' : '' ?>>
                                    #<?= $p['pet_id'] ?> - <?= htmlspecialchars($p['breed']) ?> [<?= htmlspecialchars($p['status']) ?>]
                                </option>
                            <?php 
                                endwhile; 
                            } 
                            ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>就診日期 *</label>
                        <input type="date" name="visit_date" value="<?= htmlspecialchars($edit_medical['visit_date']) ?>" required>
                    </div>
                    <div class="form-group" style="grid-column: span 2;">
                        <label>診斷狀況 *</label>
                        <input type="text" name="diagnosis" value="<?= htmlspecialchars($edit_medical['diagnosis']) ?>" required>
                    </div>
                    <div class="form-group" style="grid-column: span 2;">
                        <label>醫療花費 (NT$)</label>
                        <input type="number" name="cost" min="0" value="<?= htmlspecialchars($edit_medical['cost'] ?? '') ?>" placeholder="例：500">
                    </div>
                    <div class="form-group" style="grid-column: span 2;">
                        <label>治療/處置說明</label>
                        <textarea name="treatment" rows="4" placeholder="詳細填寫處方藥物或照護方式..."><?= htmlspecialchars($edit_medical['treatment']) ?></textarea>
                    </div>
                </div>

                <div class="btn-group">
                    <button type="submit" name="update_medical" class="btn btn-primary" style="padding: 10px 20px;">儲存變更</button>
                    <a href="admin_medical_manage.php" class="btn btn-cancel" style="padding: 10px 20px;">取消返回</a>
                </div>
            </form>
        </div>
    </div>

<?php else: ?>
    <div class="container">
        <h1>醫療與疫苗紀錄管理</h1>
        <?php if ($message): ?><div class="message"><?= $message ?></div><?php endif; ?>

        <div class="form-section">
            <h2>新增醫療紀錄</h2>
            <form method="post">
                <div class="form-grid">
                    <div class="form-group">
                        <label>選擇寵物 *</label>
                        <select name="pet_id" required>
                            <option value="">-- 請選擇寵物 --</option>
                            <?php 
                            if ($result_all_pets) {
                                $result_all_pets->data_seek(0);
                                while($p = $result_all_pets->fetch_assoc()): 
                            ?>
                                <option value="<?= $p['pet_id'] ?>">#<?= $p['pet_id'] ?> - <?= htmlspecialchars($p['breed']) ?> [<?= htmlspecialchars($p['status']) ?>]</option>
                            <?php 
                                endwhile; 
                            } 
                            ?>
                        </select>
                    </div>
                    <div class="form-group"><label>就診日期 *</label><input type="date" name="visit_date" value="<?= date('Y-m-d') ?>" required></div>
                    <div class="form-group"><label>診斷結果 *</label><input type="text" name="diagnosis" placeholder="例：施打年度核心疫苗、外傷" required></div>
                    <div class="form-group"><label>醫療花費 (NT$)</label><input type="number" name="cost" min="0" placeholder="例：500"></div>
                </div>
                <div class="form-group" style="margin-bottom:15px;"><label>治療/處置說明</label><textarea name="treatment" rows="2" placeholder="詳細填寫處方藥物或照護方式..."></textarea></div>
                <button type="submit" name="add_medical" class="btn btn-primary">新增醫療紀錄</button>
            </form>
        </div>

        <div class="table-wrapper">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                <h2 style="margin: 0;">全所醫療紀錄歷史</h2>
                
                <form method="GET" action="admin_medical_manage.php" style="margin: 0; background: #f8fafc; padding: 10px 15px; border-radius: 8px; border: 1px solid #e2e8f0;">
                    <label for="status-filter" style="font-weight: bold; color: #475569; margin-right: 10px;">🔍 檢視寵物狀態：</label>
                    <select name="status" id="status-filter" onchange="this.form.submit()" style="padding: 6px 12px; border-radius: 6px; border: 1px solid #cbd5e1; font-size: 14px; cursor: pointer; width: auto; min-width: 150px;">
                        <option value="待認養" <?= $filter_status === '待認養' ? 'selected' : '' ?>>🟢 待認養 (預設)</option>
                        <option value="已認養" <?= $filter_status === '已認養' ? 'selected' : '' ?>>🎓 已認養</option>
                        <option value="全部" <?= $filter_status === '全部' ? 'selected' : '' ?>>📁 全部紀錄</option>
                    </select>
                </form>
            </div>

            <table>
                <thead>
                    <tr>
                        <th>紀錄編號</th>
                        <th>狀態</th>
                        <th>寵物編號/品種</th>
                        <th>就診日期</th>
                        <th>診斷狀況</th>
                        <th>治療內容</th>
                        <th>費用</th>
                        <th>操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($result_medical && $result_medical->num_rows > 0): while ($row = $result_medical->fetch_assoc()): ?>
                    <tr>
                        <td><?= $row['medical_id']; ?></td>
                        <td>
                            <?php if ($row['pet_status'] === '待認養'): ?>
                                <span class="status-badge status-available">待認養</span>
                            <?php else: ?>
                                <span class="status-badge status-adopted"><?= htmlspecialchars($row['pet_status']); ?></span>
                            <?php endif; ?>
                        </td>
                        <td><strong>#<?= $row['pet_id']; ?></strong> (<?= htmlspecialchars($row['breed']); ?>)</td>
                        <td><?= htmlspecialchars($row['visit_date']); ?></td>
                        <td><span style="background:#f1f5f9; padding:4px 8px; border-radius:6px; font-weight:500; color:#334155;"><?= htmlspecialchars($row['diagnosis']); ?></span></td>
                        <td style="color:#475569;" title="<?= htmlspecialchars($row['treatment']); ?>"><?= htmlspecialchars(substr($row['treatment'], 0, 50)) . (strlen($row['treatment']) > 50 ? '...' : ''); ?></td>
                        <td class="cost"><?= $row['cost'] ? 'NT$' . number_format($row['cost']) : '—'; ?></td>
                        <td style="white-space:nowrap;">
                            <a href="admin_medical_manage.php?action=edit&id=<?= $row['medical_id']; ?>" class="btn btn-primary" style="padding:6px 12px; font-size:12px; background:#475569;">編輯</a>
                            
                            <form method="post" style="display:inline; margin-left:4px;" onsubmit="return confirm('確定刪除這筆醫療紀錄？');">
                                <input type="hidden" name="medical_id" value="<?= $row['medical_id']; ?>">
                                <button type="submit" name="delete_medical" class="btn btn-danger" style="padding:6px 12px; font-size:12px;">刪除</button>
                            </form>
                        </td>
                    </tr>
                    <?php endwhile; else: ?>
                    <tr><td colspan="8" style="text-align:center; padding:30px; color:#94a3b8;">目前尚無符合該條件的醫療紀錄</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

</body>
</html>