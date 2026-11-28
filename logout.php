<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 清除所有 session 資料
$_SESSION = array();
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}
// 完全銷毀 session
session_destroy();
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <title>已登出</title>
    <style>
        body {
            font-family: Arial, "微軟正黑體";
            background:#fafafa;
            margin:0;
        }
        .wrapper {
            min-height:100vh;
            display:flex;
            align-items:center;
            justify-content:center;
        }
        .card {
            background:#fff;
            padding:25px 35px;
            border-radius:10px;
            box-shadow:0 6px 15px rgba(0,0,0,.12);
            text-align:center;
        }
        .card h2 { 
            margin-top:0; 
            color:#444; 
        }
        .card p { 
            color:#666; 
            font-size:14px; 
        }
        .btn {
            display:inline-block;
            margin-top:12px;
            padding:8px 16px;
            border-radius:6px;
            border:none;
            background:#f4c86b;
            color:#fff;
            text-decoration:none;
            font-size:14px;
        }
        .btn:hover { 
            background:#f4c86b; 
        }
    </style>
</head>
<body>
<div class="wrapper">
    <div class="card">
        <h2>已成功登出</h2>
        <p>再次感謝你關心中途動物，期待下次再見。</p>
        <a href="index.php" class="btn">回首頁</a>
    </div>
</div>
</body>
</html>
