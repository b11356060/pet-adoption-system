<?php
/**
 * profile_setup.php
 * Google 登入後第一次填寫會員資料的頁面
 * 
 * 進入條件：已登入（有 session adopter_id）且 profile_filled = 0
 * 填完後：更新 adopter 資料表，並跳回原本要去的頁面（或首頁）
 */
session_start();
require_once 'db.php';

// 未登入 → 回首頁
if (empty($_SESSION['adopter_id'])) {
    header("Location: index.php");
    exit;
}

$adopter_id = $_SESSION['adopter_id'];
$message    = "";

// 確認是否真的需要填資料（防止直接網址進來重複填）
$stmt = $conn->prepare("SELECT name, email, phone, address, avatar_url, profile_filled FROM adopter WHERE adopter_id = ?");
$stmt->bind_param("i", $adopter_id);
$stmt->execute();
$adopter = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$adopter) {
    session_destroy();
    header("Location: index.php");
    exit;
}

// 已填過，且「網址沒有帶 ?edit=1 編輯參數」時 → 才直接跳走
if ($adopter['profile_filled'] == 1 && empty($_GET['edit'])) {
    $redirect = $_SESSION['after_profile'] ?? 'index.php';
    unset($_SESSION['after_profile']);
    header("Location: $redirect");
    exit;
}

// 處理表單送出
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_profile'])) {
    $name    = trim($_POST['name']    ?? '');
    $phone   = trim($_POST['phone']   ?? '');
    $address = trim($_POST['address'] ?? '');

    if ($name === '' || $phone === '') {
        $message = "姓名與電話為必填欄位。";
    } else {
        $stmt = $conn->prepare(
            "UPDATE adopter SET name=?, phone=?, address=?, profile_filled=1 WHERE adopter_id=?"
        );
        $stmt->bind_param("sssi", $name, $phone, $address, $adopter_id);

        if ($stmt->execute()) {
            // 更新 session 裡的名字
            $_SESSION['user_name'] = $name;
            $stmt->close();

            // 跳回原本要去的地方
            $redirect = $_SESSION['after_profile'] ?? 'index.php';
            unset($_SESSION['after_profile']);
            header("Location: $redirect");
            exit;
        } else {
            $message = "儲存失敗：" . $conn->error;
            $stmt->close();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>完善會員資料 - 寵物領養系統</title>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+TC:wght@400;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #f4c86b;
            --accent:  #e67e22;
            --bg:      #fcf9f2;
        }
        body {
            font-family: 'Noto Sans TC', sans-serif;
            margin: 0;
            background: var(--bg);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .card {
            background: #fff;
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.08);
            padding: 40px;
            width: 100%;
            max-width: 480px;
            box-sizing: border-box;
        }
        .avatar-row {
            text-align: center;
            margin-bottom: 20px;
        }
        .avatar-row img {
            width: 72px;
            height: 72px;
            border-radius: 50%;
            border: 3px solid var(--primary);
        }
        .avatar-row .welcome {
            margin-top: 10px;
            font-size: 18px;
            font-weight: bold;
            color: #333;
        }
        .avatar-row .sub {
            font-size: 14px;
            color: #888;
            margin-top: 4px;
        }
        .notice {
            background: #fef9ed;
            border-left: 4px solid var(--primary);
            border-radius: 8px;
            padding: 12px 16px;
            font-size: 14px;
            color: #7a5c10;
            margin-bottom: 24px;
        }
        .form-group { margin-bottom: 18px; }
        .form-group label {
            display: block;
            font-weight: bold;
            font-size: 14px;
            color: #475569;
            margin-bottom: 6px;
        }
        .form-group input {
            width: 100%;
            padding: 11px 14px;
            border: 1px solid #ddd;
            border-radius: 10px;
            font-size: 15px;
            box-sizing: border-box;
            font-family: 'Noto Sans TC', sans-serif;
            transition: border-color 0.2s;
        }
        .form-group input:focus {
            outline: none;
            border-color: var(--primary);
        }
        .email-readonly {
            background: #f8fafc;
            color: #94a3b8;
            cursor: not-allowed;
        }
        .btn-save {
            width: 100%;
            padding: 14px;
            background: var(--primary);
            color: #fff;
            border: none;
            border-radius: 12px;
            font-size: 17px;
            font-weight: bold;
            cursor: pointer;
            font-family: 'Noto Sans TC', sans-serif;
            transition: background 0.2s;
            margin-top: 8px;
        }
        .btn-save:hover { background: var(--accent); }
        .msg-error {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fca5a5;
            border-radius: 8px;
            padding: 10px 14px;
            font-size: 14px;
            margin-bottom: 16px;
            text-align: center;
        }
    </style>
</head>
<body>
<div class="card">
    <div class="avatar-row">
        <?php if (!empty($adopter['avatar_url'])): ?>
            <img src="<?= htmlspecialchars($adopter['avatar_url']) ?>" alt="頭像">
        <?php endif; ?>
        <div class="welcome">歡迎，<?= htmlspecialchars($adopter['name']) ?>！</div>
        <div class="sub">初次使用，請先完善您的聯絡資料</div>
    </div>

    <div class="notice">
        📋 填寫後，之後申請認養時會自動帶入您的資料，不需要重複填寫。
    </div>

    <?php if ($message): ?>
        <div class="msg-error"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <form method="post">
        <div class="form-group">
            <label>Email（來自 Google，不可修改）</label>
            <input type="email" value="<?= htmlspecialchars($adopter['email']) ?>"
                   class="email-readonly" readonly>
        </div>
        <div class="form-group">
            <label>姓名 <span style="color:red">*</span></label>
            <input type="text" name="name"
                   value="<?= htmlspecialchars($_POST['name'] ?? $adopter['name']) ?>"
                   placeholder="請輸入真實姓名" required>
        </div>
        <div class="form-group">
            <label>聯絡電話 <span style="color:red">*</span></label>
            <input type="text" name="phone"
                   value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>"
                   placeholder="例如：0912345678" required>
        </div>
        <div class="form-group">
            <label>通訊地址（選填）</label>
            <input type="text" name="address"
                   value="<?= htmlspecialchars($_POST['address'] ?? '') ?>"
                   placeholder="例如：台南市東區XX路XX號">
        </div>
        <button type="submit" name="save_profile" class="btn-save">儲存並繼續</button>
    </form>
</div>
</body>
</html>
