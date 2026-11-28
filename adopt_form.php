<?php
session_start();
require_once 'db.php';

$message = "";
$pet_id  = intval($_GET["pet_id"] ?? ($_POST["pet_id"] ?? 0));

if ($pet_id <= 0) { die("缺少寵物編號。"); }

// 未登入 → 先記住要去哪，然後跳去登入
if (empty($_SESSION['adopter_id'])) {
    $_SESSION['after_profile'] = "adopt_form.php?pet_id=$pet_id";
    header("Location: login.php");
    exit;
}

$adopter_id = $_SESSION['adopter_id'];

// 取得會員資料（自動帶入與黑名單檢查用）
$stmt = $conn->prepare("SELECT name, email, phone, address, profile_filled, status, suspension_until FROM adopter WHERE adopter_id = ?");
$stmt->bind_param("i", $adopter_id);
$stmt->execute();
$adopter = $stmt->get_result()->fetch_assoc();
$stmt->close();

// 尚未填完資料 → 先去填
if (!$adopter || $adopter['profile_filled'] == 0) {
    $_SESSION['after_profile'] = "adopt_form.php?pet_id=$pet_id";
    header("Location: profile_setup.php");
    exit;
}

// 🛡️ 黑名單與停權阻擋機制 🛡️
if ($adopter['status'] === 'banned') {
    die("
    <div style='font-family: sans-serif; text-align: center; padding: 60px 20px; background: #fef2f2; height: 100vh; box-sizing: border-box;'>
        <h1 style='color: #991b1b; font-size: 32px;'>🚫 拒絕存取</h1>
        <p style='color: #7f1d1d; font-size: 18px; max-width: 500px; margin: 0 auto 30px;'>
            您因累計兩次逾期未前往收容所領取寵物，帳號已被列入永久黑名單，無法再提交任何認養申請。
        </p>
        <a href='index.php' style='display: inline-block; padding: 12px 25px; background: #dc2626; color: #fff; text-decoration: none; border-radius: 8px; font-weight: bold;'>返回首頁</a>
    </div>
    ");
}

if ($adopter['status'] === 'suspended') {
    $until_timestamp = strtotime($adopter['suspension_until']);
    if (time() < $until_timestamp) {
        $unlock_date = date('Y-m-d H:i', $until_timestamp);
        die("
        <div style='font-family: sans-serif; text-align: center; padding: 60px 20px; background: #fffbeb; height: 100vh; box-sizing: border-box;'>
            <h1 style='color: #b45309; font-size: 32px;'>⚠️ 帳號停權中</h1>
            <p style='color: #92400e; font-size: 18px; max-width: 500px; margin: 0 auto 30px;'>
                您有一筆認養申請逾期未領取。您的帳號目前處於停權狀態，預計於 <strong>{$unlock_date}</strong> 解除限制，期間暫時無法申請新領養。
            </p>
            <a href='index.php' style='display: inline-block; padding: 12px 25px; background: #d97706; color: #fff; text-decoration: none; border-radius: 8px; font-weight: bold;'>返回首頁</a>
        </div>
        ");
    } else {
        // 如果時間已經過了，自動幫他解除停權恢復正常
        $conn->query("UPDATE adopter SET status = 'normal' WHERE adopter_id = " . $adopter_id);
    }
}

// 💡 修正 1：移除撈取不存在的 age 欄位
$stmt = $conn->prepare("SELECT pet_id, breed, gender, birthday, status FROM pet WHERE pet_id = ?");
$stmt->bind_param("i", $pet_id);
$stmt->execute();
$pet = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$pet) { die("找不到這隻寵物。"); }
if ($pet["status"] !== "待認養") { die("此寵物目前不可認養。"); }

// 動態計算年齡
function calcAge(?string $birthday): string {
    if (empty($birthday)) return '未知年齡';
    $d    = new DateTime($birthday);
    $diff = $d->diff(new DateTime());
    return $diff->y . '歲' . $diff->m . '個月';
}
// 💡 修正 2：全權交由 birthday 計算年齡
$age_display = calcAge($pet['birthday']);


// 處理送出
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["submit_adopt"])) {
    $note = trim($_POST["note"] ?? "");

    // 重複送出檢查
    $stmt_check = $conn->prepare(
        "SELECT adoption_id FROM adoption WHERE pet_id=? AND adopter_id=? AND status IN ('申請中','已認養') LIMIT 1"
    );
    $stmt_check->bind_param("ii", $pet_id, $adopter_id);
    $stmt_check->execute();
    $already = $stmt_check->get_result()->num_rows > 0;
    $stmt_check->close();

    if ($already) {
        $message = "您已經對這隻寵物送出過申請。";
    } else {
        // 💡 修正 3：嚴格正規化，移除姓名、電話等寫入，只存核心關聯
        $sql_insert = "INSERT INTO adoption (pet_id, adopter_id, adopt_date, expiry_date, status, note) 
                       VALUES (?, ?, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 7 DAY), '申請中', ?)";
        $stmt2 = $conn->prepare($sql_insert);
        
        // 只有三個參數：整數(i)、整數(i)、字串(s)
        $stmt2->bind_param("iis", $pet_id, $adopter_id, $note);

        if ($stmt2->execute()) {
            // 更新寵物狀態
            $stmt_upd = $conn->prepare("UPDATE pet SET status='申請中' WHERE pet_id=?");
            $stmt_upd->bind_param("i", $pet_id);
            $stmt_upd->execute();
            $stmt_upd->close();
            $message = "success";
        } else {
            $message = "申請失敗：" . $conn->error;
        }
        $stmt2->close();
    }
}
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>送出認養申請 - 寵物領養系統</title>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+TC:wght@400;700&display=swap" rel="stylesheet">
    <style>
        :root { --primary-color: #f4c86b; --bg-color: #fcf9f2; --text-color: #444; --accent-color: #e67e22; }
        body { font-family: 'Noto Sans TC', sans-serif; margin: 0; background-color: var(--bg-color); color: var(--text-color); line-height: 1.6; }
        .navbar { background: var(--primary-color); padding: 15px 5%; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 2px 10px rgba(0,0,0,0.08); position: sticky; top: 0; z-index: 1000; }
        .navbar .brand { font-size: 24px; font-weight: bold; color: #fff; text-decoration: none; }
        .nav-links a { margin-left: 20px; text-decoration: none; color: #fff; font-weight: 500; }
        .nav-links a:hover { color: rgba(255,255,255,0.7); }
        .container { max-width: 800px; margin: 40px auto; padding: 0 20px; }
        .card { background: #fff; border-radius: 20px; padding: 40px; box-shadow: 0 10px 30px rgba(0,0,0,0.05); }
        h1 { font-size: 28px; margin-top: 0; color: #333; text-align: center; }

        .pet-summary { background: #fef9ed; border-left: 5px solid var(--primary-color); padding: 15px 20px; border-radius: 8px; margin-bottom: 30px; display: flex; justify-content: space-between; align-items: center; }

        /* 會員資料卡 */
        .profile-card {
            background: #f0fdf4;
            border: 1px solid #bbf7d0;
            border-radius: 12px;
            padding: 16px 20px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 16px;
        }
        .profile-card img { width: 48px; height: 48px; border-radius: 50%; border: 2px solid #86efac; }
        .profile-card .info { flex: 1; }
        .profile-card .info strong { display: block; color: #166534; font-size: 16px; }
        .profile-card .info span { font-size: 13px; color: #4ade80; }
        .profile-card .info .details { margin-top: 4px; font-size: 13px; color: #374151; }
        .profile-card a { font-size: 13px; color: #16a34a; text-decoration: none; white-space: nowrap; }
        .profile-card a:hover { text-decoration: underline; }

        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; font-weight: bold; color: #555; }
        .form-control { width: 100%; padding: 12px 15px; border: 1px solid #ddd; border-radius: 10px; font-size: 16px; box-sizing: border-box; font-family: 'Noto Sans TC', sans-serif; }
        .form-control:focus { border-color: var(--primary-color); outline: none; }

        .guide-box { background: #f8fafc; border: 1px dashed #cbd5e1; padding: 15px; border-radius: 10px; margin-bottom: 25px; font-size: 14px; }
        .guide-box h3 { margin-top: 0; font-size: 16px; color: #475569; }
        .guide-box ul { margin: 0; padding-left: 20px; color: #64748b; }

        .btn-submit { width: 100%; background: var(--primary-color); color: #fff; padding: 15px; border: none; border-radius: 12px; font-size: 18px; font-weight: bold; cursor: pointer; font-family: 'Noto Sans TC', sans-serif; transition: background 0.3s; }
        .btn-submit:hover { background: var(--accent-color); }

        .message { padding: 15px; border-radius: 10px; text-align: center; margin-bottom: 20px; font-weight: bold; }
        .msg-success { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .msg-error   { background: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
        .back-links { text-align: center; margin-top: 20px; font-size: 14px; }
        .back-links a { color: #888; text-decoration: none; margin: 0 10px; }
        .back-links a:hover { color: var(--primary-color); }
    </style>
</head>
<body>
<nav class="navbar">
    <a href="index.php" class="brand">🐾 寵物領養系統</a>
    <div class="nav-links">
        <a href="index.php">首頁</a>
        <a href="pet_list.php">待領養清單</a>
        <a href="my_adoptions.php">查詢進度</a>
    </div>
</nav>

<div class="container">
    <div class="card">
        <h1>送出認養申請</h1>

        <?php if ($message === 'success'): ?>
            <div class="message msg-success">✅ 已成功送出認養申請！</div>
            <div style="text-align:center;">
                <a href="my_adoptions.php" class="btn-submit"
                   style="display:inline-block; text-decoration:none; width:auto; padding:10px 25px;">
                    前往查詢進度
                </a>
            </div>

        <?php else: ?>
            <?php if ($message !== ""): ?>
                <div class="message msg-error"><?= htmlspecialchars($message) ?></div>
            <?php endif; ?>

            <div class="pet-summary">
                <div>
                    <span style="color:#888;font-size:13px;">您正在申請：</span>
                    <b style="color:#333;font-size:18px;"><?= htmlspecialchars($pet["breed"]) ?> (#<?= $pet["pet_id"] ?>)</b>
                </div>
                <div style="text-align:right; color:#888; font-size:14px;">
                    <?= htmlspecialchars($pet["gender"]) ?> / <?= htmlspecialchars($age_display) ?>
                </div>
            </div>

            <div class="profile-card">
                <?php if (!empty($_SESSION['user_picture'])): ?>
                    <img src="<?= htmlspecialchars($_SESSION['user_picture']) ?>" alt="頭像">
                <?php endif; ?>
                <div class="info">
                    <strong><?= htmlspecialchars($adopter['name']) ?></strong>
                    <span>✅ 聯絡資料已自動帶入</span>
                    <div class="details">
                        📞 <?= htmlspecialchars($adopter['phone']) ?>
                        　📧 <?= htmlspecialchars($adopter['email']) ?>
                        <?php if (!empty($adopter['address'])): ?>
                            　📍 <?= htmlspecialchars($adopter['address']) ?>
                        <?php endif; ?>
                    </div>
                </div>
                </div>
                
            <form method="post">
                <input type="hidden" name="pet_id" value="<?= $pet_id ?>">

                <div class="guide-box">
                    <h3>💡 認養小貼士</h3>
                    <ul>
                        <li>在備註中描述您的居住環境與飼養經驗，能大幅增加審核通過率！</li>
                    </ul>
                </div>

                <div class="guide-box" style="background: #fff5f5; border-color: #fecaca;">
                    <h3 style="color: #991b1b;">⚠️ 認養須知與違規條款</h3>
                    <ul style="color: #7f1d1d;">
                        <li>請確認您已評估自身狀況。若送出申請後 <strong>7 日內未前往收容所完成領養</strong>，將視為惡意棄單。</li>
                        <li><strong>累計放鳥 1 次：</strong>帳號將被系統自動停權 7 天，期間無法申請領養。</li>
                        <li><strong>累計放鳥 2 次：</strong>將被列入永久黑名單，永遠拒絕提供認養服務。</li>
                    </ul>
                </div>

                <div class="form-group">
                    <label>認養備註與說明</label>
                    <textarea name="note" class="form-control" rows="6"
                        placeholder="您可以分享：&#10;1. 為什麼想認養這隻寵物？&#10;2. 目前的居住環境與家庭成員狀況？&#10;3. 過去是否有相關飼養經驗？"><?= htmlspecialchars($_POST['note'] ?? '') ?></textarea>
                </div>

                <button type="submit" name="submit_adopt" class="btn-submit">確認送出申請</button>
            </form>
        <?php endif; ?>

        <div class="back-links">
            <a href="pet_detail.php?pet_id=<?= $pet_id ?>">← 返回寵物詳情</a>
            <a href="pet_list.php">返回清單</a>
        </div>
    </div>
</div>
</body>
</html>