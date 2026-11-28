<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
require_once 'db.php';
if (!isset($_SESSION["is_admin"]) || $_SESSION["is_admin"] !== true) {
    header("Location: admin_login.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <title>後台管理首頁</title>
    <style>
        body {
            font-family: Arial, "微軟正黑體", sans-serif;
            margin: 0;
            background: #f1f5f9;
        }
        .navbar {
            background: #334155;
            color: #fff;
            padding: 12px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .navbar .brand {
            font-size: 22px;
            font-weight: bold;
        }
        .navbar .nav-links a {
            color: #fff;
            text-decoration: none;
            margin-left: 16px;
            font-size: 16px;
            opacity: 0.8;
        }
        .navbar .nav-links a:hover {
            opacity: 1;
            text-decoration: underline;
        }
        .container {
            max-width: 1100px;
            margin: 30px auto;
            padding: 0 16px;
        }
        .title-area {
            margin-bottom: 24px;
        }
        .title-area h1 {
            margin: 0 0 6px;
            color: #1e293b;
        }
        .title-area p {
            margin: 0;
            color: #64748b;
            font-size: 15px;
        }
        .grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 20px;
        }
        .card {
    		background: #fff;
    		border-radius: 12px;
    		box-shadow: 0 4px 12px rgba(0,0,0,0.08);
    		padding: 30px;
    
    		/* 💡 新增下面這三行：讓卡片變成垂直彈性盒子，並等高 */
    		display: flex;
    		flex-direction: column;
    		height: 100%; 
    		box-sizing: border-box;
		}
        .card h2 {
            margin: 0 0 10px;
            font-size: 20px;
            color: #1e293b;
        }
        .card p {
    		color: #64748b;
    		font-size: 15px;
    		margin-bottom: 25px;
    		line-height: 1.6;
    
    		/* 💡 新增這行：自動填滿剩餘空間，把按鈕往下擠！ */
    		flex-grow: 1; 
		}
        .card a.btn {
            /* 💡 只要把 display 改成 flex，並加上水平垂直置中 */
            display: flex;
            justify-content: center;
            align-items: center;
            
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: bold;
            text-decoration: none;
            color: #fff;
        }
        .btn-pet {
            background: #f97316;
        }
        .btn-adoption {
            background: #2563eb;
        }
        .btn-medical {
            background: #10b981;
        }
        .btn:hover {
            opacity: 0.9;
        }
        .footer {
            text-align: center;
            padding: 24px 0;
            color: #94a3b8;
            font-size: 13px;
            margin-top: 40px;
        }
        .back-link {
            margin-top: 24px;
            font-size: 14px;
        }
        .back-link a {
            color: #334155;
            text-decoration: none;
            font-weight: bold;
        }
        .back-link a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
<div class="navbar">
    <div class="brand">寵物領養系統後台</div>
    <div class="nav-links">
        <span style="font-size:14px; margin-right:10px; opacity: 0.9;">
        已登入管理員：<?= htmlspecialchars($_SESSION["username"] ?? 'admin'); ?>
        </span>
        <a href="index.php">回前台首頁</a>
        <a href="admin_blacklist.php">黑名單管理</a>
        <a href="logout.php">登出</a>
    </div>
</div>

<div class="container">
    <div class="title-area">
        <h1>後台管理首頁</h1>
        <p>在這裡可以管理寵物資料、認養紀錄、醫療紀錄等系統業務。</p>
    </div>

    <div class="grid">
        <div class="card">
            <h2>寵物資料管理</h2>
            <p>新增、編輯、下架待領養的動物資料，調整照片與基本資訊。</p>
            <a href="admin_pet_manage.php" class="btn btn-pet">前往寵物資料管理</a>
        </div>

        <div class="card">
            <h2>認養紀錄管理</h2>
            <p>查看與審核認養申請，更新領養狀態或退件原因，對應申請者姓名與電話。</p>
            <a href="admin_adoption_manage.php" class="btn btn-adoption">前往認養紀錄管理</a>
        </div>

        <div class="card">
            <h2>醫療紀錄管理</h2>
            <p>維護每隻動物的醫療與疫苗紀錄，追蹤健康狀況。</p>
            <a href="admin_medical_manage.php" class="btn btn-medical">前往醫療紀錄管理</a>
        </div>

        <div class="card">
            <h2>會員與黑名單管理</h2>
            <p>查看所有註冊會員，管理違規記點、停權狀態，並可手動解除或封鎖帳號。</p>
            <a href="admin_blacklist.php" class="btn" style="background: #dc2626;">前往黑名單管理</a>
        </div>
    </div>

    <div class="back-link">
        <a href="index.php">← 回前台首頁</a>
    </div>
</div>

<div class="footer">
    © <?= date("Y"); ?> 寵物領養系統後台
</div>
</body>
</html>