<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'db.php';

$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $username = trim($_POST["username"] ?? "");
	$password = trim($_POST["password"] ?? ""); // 💡 加上 trim() 確保沒有夾帶空白

    if ($username === "" || $password === "") {
        $message = "請輸入帳號與密碼";
    } else {
        // 從資料庫查詢管理員
        $stmt = $conn->prepare("SELECT admin_id, username, password, name FROM admin WHERE username = ? LIMIT 1");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();
        $admin = $result->fetch_assoc();
        $stmt->close();

        if ($admin) {
            // 帳號存在，檢查密碼是否匹配
            if (password_verify($password, $admin["password"])) {
                $_SESSION["is_admin"]    = true;
                $_SESSION["admin_id"]    = $admin["admin_id"];
                $_SESSION["username"]    = $admin["username"];
                $_SESSION["admin_name"]  = $admin["name"];
                $_SESSION["role"]        = "admin";
                $_SESSION["admin_role"]  = "super";

                // 💡 改回原本的：驗證成功，快快樂樂跳轉進後台首頁！
                header("Location: admin_dashboard.php");
                exit;
            } else {
                $message = "帳號或密碼錯誤";
            }
        } else {
            $message = "帳號或密碼錯誤";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <title>管理員登入</title>
    <style>
        body {
            font-family: Arial, "微軟正黑體", sans-serif;
            background: linear-gradient(135deg, #1e293b 0%, #334155 100%);
            margin: 0;
        }
        .wrapper {
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
        }
        .card {
            background: #ffffff;
            width: 380px;
            padding: 30px 35px;
            border-radius: 12px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.3);
        }
        .card h2 {
            margin-top: 0;
            text-align: center;
            color: #1e293b;
        }
        .card p.sub {
            margin-top: 4px;
            text-align: center;
            color: #64748b;
            font-size: 14px;
        }
        .form-group { margin: 20px 0; }
        label {
            display: block;
            margin-bottom: 6px;
            color: #475569;
            font-size: 14px;
            font-weight: bold;
        }
        input[type="text"],
        input[type="password"] {
            width: 100%;
            padding: 10px 12px;
            border-radius: 8px;
            border: 1px solid #cbd5e1;
            box-sizing: border-box;
            font-size: 15px;
        }
        input:focus {
            outline: none;
            border-color: #334155;
            box-shadow: 0 0 0 2px rgba(51, 65, 85, 0.2);
        }
        .btn-primary {
            width: 100%;
            padding: 12px;
            margin-top: 10px;
            border: none;
            border-radius: 8px;
            background: #334155;
            color: #fff;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
        }
        .btn-primary:hover { background: #1e293b; }
        .msg-error {
            background: #fee2e2;
            color: #991b1b;
            padding: 10px 12px;
            border-radius: 8px;
            font-size: 14px;
            margin-bottom: 15px;
            border: 1px solid #fca5a5;
            text-align: center;
        }
        .bottom-link {
            text-align: center;
            margin-top: 15px;
            font-size: 14px;
        }
        .bottom-link a { color: #475569; text-decoration: none; }
        .bottom-link a:hover { text-decoration: underline; }
    </style>
</head>
<body>
<div class="wrapper">
    <div class="card">
        <h2>管理員登入</h2>
        <p class="sub">這裡是後台登入入口，一般使用者請勿使用</p>

        <?php if (!empty($message)): ?>
            <div class="msg-error"><?= htmlspecialchars($message); ?></div>
        <?php endif; ?>

        <form method="post">
            <div class="form-group">
                <label for="username">帳號</label>
                <input type="text" id="username" name="username"
                       value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" required>
            </div>
            <div class="form-group">
                <label for="password">密碼</label>
                <input type="password" id="password" name="password" required>
            </div>
            <button type="submit" class="btn-primary">登入</button>
        </form>

        <div class="bottom-link">
            <a href="index.php">回前台首頁</a>
        </div>
    </div>
</div>
</body>
</html>