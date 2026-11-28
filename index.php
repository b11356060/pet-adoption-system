<?php
session_start();
require_once 'db.php';

// 💡 新增計算年齡的函式
function calcAge(?string $birthday): string {
    if (empty($birthday)) return '未知年齡';
    $d = new DateTime($birthday);
    $diff = $d->diff(new DateTime());
    return $diff->y . '歲' . $diff->m . '個月';
}
// 💡 新增：查詢當前登入會員的黑名單狀態
$adopter_status = 'normal';
$suspension_until = null;

if (!empty($_SESSION['adopter_id'])) {
    $uid = intval($_SESSION['adopter_id']);
    $stmt_status = $conn->prepare("SELECT status, suspension_until FROM adopter WHERE adopter_id = ?");
    $stmt_status->bind_param("i", $uid);
    $stmt_status->execute();
    $res_status = $stmt_status->get_result()->fetch_assoc();
    $stmt_status->close();

    if ($res_status) {
        $adopter_status = $res_status['status'];
        $suspension_until = $res_status['suspension_until'];

        // 如果是停權狀態，順便檢查時間是不是已經過了，過了就自動解除
        if ($adopter_status === 'suspended' && time() >= strtotime($suspension_until)) {
            $conn->query("UPDATE adopter SET status = 'normal' WHERE adopter_id = $uid");
            $adopter_status = 'normal';
        }
    }
}

// 💡 將 p.age 改成 p.birthday
$sql = "SELECT p.pet_id, p.breed, p.gender, p.birthday, 
               (SELECT pp.photo_path FROM pet_photo pp 
                WHERE pp.pet_id = p.pet_id 
                ORDER BY pp.sort_order ASC LIMIT 1) AS photo_path 
        FROM pet p 
        WHERE p.status = '待認養' 
        ORDER BY p.pet_id DESC 
        LIMIT 3";
$result = $conn->query($sql);

// 💡 在 PHP 端先判斷使用者是否已經登入（不論是管理員還是一般 Google 會員）
$is_user_logged_in = (isset($_SESSION["is_logged_in"]) && $_SESSION["is_logged_in"] === true) || (!empty($_SESSION["is_admin"]));
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>寵物領養系統 - 幫牠找一個新家</title>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+TC:wght@400;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #f4c86b;
            --secondary-color: #6c757d;
            --bg-color: #fcf9f2;
            --text-color: #444;
        }
        body {
            font-family: 'Noto Sans TC', sans-serif;
            margin: 0;
            background-color: var(--bg-color);
            color: var(--text-color);
            line-height: 1.6;
        }
        /* 導覽列 */
        .navbar {
            background: #f4c86b;
            padding: 15px 5%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            position: sticky;
            top: 0;
            z-index: 1000;
        }
        .navbar .brand {
            font-size: 24px;
            font-weight: bold;
            color: #fff;
            text-decoration: none;
        }
        .nav-links {
            display: flex;
            align-items: center;
        }
        .nav-links a {
            margin-left: 20px;
            text-decoration: none;
            color: #fff;
            font-weight: 500;
            transition: color 0.3s;
        }
        .nav-links a:hover {
            color: rgba(255,255,255,0.7);
        }

        /* Google 會員下拉選單樣式 */
        .profile-dropdown {
            position: relative;
            display: inline-block;
            margin-left: 20px;
            cursor: pointer;
        }
        .google-user-box {
            display: flex;
            align-items: center;
            color: #fff;
            font-weight: 500;
            padding: 5px 0;
        }
        .google-user-avatar {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            object-fit: cover;
            margin-right: 8px;
            border: 2px solid #fff;
        }
        /* 下拉選單內容 */
        .dropdown-content {
            display: none;
            position: absolute;
            right: 0;
            top: 100%;
            background: #fff;
            min-width: 120px;
            box-shadow: 0px 8px 16px rgba(0,0,0,0.1);
            border-radius: 8px;
            overflow: hidden;
            z-index: 1100;
        }
        .dropdown-content a {
            color: #333 !important;
            padding: 10px 15px;
            text-decoration: none;
            display: block;
            margin: 0 !important;
            font-size: 14px;
            transition: background 0.2s;
            text-align: center;
        }
        .dropdown-content a:hover {
            background-color: #f5f5f5;
            color: #d97706 !important;
        }
        .profile-dropdown.active .dropdown-content {
            display: block;
        }

        /* 英雄區塊 (Hero) */
        .hero {
            height: 60vh;
            background: linear-gradient(rgba(0,0,0,0.3), rgba(0,0,0,0.3)), url('images/hero.jpg');
            background-size: cover;
            background-position: center;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            color: #fff;
            text-align: center;
            padding: 0 20px;
        }
        .hero h1 { font-size: 48px; margin-bottom: 10px; text-shadow: 2px 2px 4px rgba(0,0,0,0.5); }
        .hero p { font-size: 20px; margin-bottom: 30px; }
        .btn-main {
            display: inline-block;
            background: var(--primary-color);
            color: #fff;
            padding: 12px 30px;
            border-radius: 50px;
            text-decoration: none;
            font-size: 18px;
            font-weight: bold;
            transition: transform 0.3s;
        }
        .btn-main:hover { transform: scale(1.05); }

        /* 領養流程區塊樣式 */
        .process-container {
            max-width: 1200px;
            margin: 60px auto 0;
            padding: 0 20px;
            text-align: center;
        }
        .process-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 30px;
            margin-top: 30px;
        }
        .process-step {
            background: #fff;
            padding: 30px 20px;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            position: relative;
        }
        .step-num {
            width: 40px;
            height: 40px;
            background: var(--primary-color);
            color: #fff;
            font-weight: bold;
            font-size: 18px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
        }
        .process-step h3 { margin: 10px 0; color: #333; font-size: 18px; }
        .process-step p { margin: 0; color: #777; font-size: 14px; }

        /* 寵物展示區 */
        .section-title { text-align: center; margin: 60px 0 30px; font-size: 32px; }
        .container { max-width: 1200px; margin: 0 auto 50px; }
        .pet-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 30px;
            padding: 0 20px;
        }
        .pet-card {
            background: #fff;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            transition: transform 0.3s;
            max-width: 350px; 
            margin: 0 auto; 
        }
        .pet-card:hover { transform: translateY(-10px); }
        .pet-img {
            width: 100%;
            height: 250px;
            background: #f0f0f0;
            object-fit: cover;
            object-position: center;
            display: block;
        }
        .pet-img[alt] {
            display: flex;
            align-items: center;
            justify-content: center;
            text-align: center;
            font-size: 16px;
            color: #999;
        }
        .pet-info { padding: 20px; }
        .pet-info h3 { margin: 0 0 10px; color: #333; }
        .pet-info p { margin: 5px 0; font-size: 14px; color: #777; }
        .btn-detail {
            display: inline-block;
            margin-top: 15px;
            color: var(--primary-color);
            text-decoration: none;
            font-weight: bold;
            cursor: pointer;
        }

        /* 底部 */
        footer {
            background: #333;
            color: #fff;
            text-align: center;
            padding: 30px 0;
            margin-top: 50px;
        }
    </style>
</head>
<body>

<nav class="navbar">
    <a href="index.php" class="brand">🐾 寵物領養系統</a>
    <div class="nav-links">
        <a href="index.php">首頁</a>
        <a href="#" onclick="checkLogin(event, 'pet_list.php')">待領養清單</a>
        <a href="#" onclick="checkLogin(event, 'my_adoptions.php')">查詢進度</a>
        
        <?php if (!empty($_SESSION["is_admin"])): ?>
            <a href="admin_dashboard.php">後台管理</a>
            <a href="logout.php">登出</a>
            
        <?php elseif (isset($_SESSION["is_logged_in"]) && $_SESSION["is_logged_in"] === true): ?>
            <div class="profile-dropdown" onclick="toggleDropdown(event)">
                <div class="google-user-box">
                    <?php if (!empty($_SESSION["user_picture"])): ?>
                        <img src="<?= htmlspecialchars($_SESSION["user_picture"]); ?>" class="google-user-avatar" alt="頭像">
                    <?php endif; ?>
                    <span><?= htmlspecialchars($_SESSION["user_name"]); ?> ▾</span>
                </div>
                <div class="dropdown-content">
                    <a href="profile_setup.php?edit=1">會員資料</a>
                    <a href="logout.php">登出系統</a>
                </div>
            </div>
        <?php else: ?>
            <a href="login.php">會員登入</a>
        <?php endif; ?>
    </div>
</nav>

<?php if ($adopter_status === 'banned'): ?>
    <div style="background-color: #fef2f2; color: #991b1b; text-align: center; padding: 12px 20px; font-weight: bold; border-bottom: 1px solid #fecaca; font-size: 15px; letter-spacing: 0.5px;">
        🚫 系統通知：您因多次逾期未領取，已被列入永久黑名單，目前僅能瀏覽系統，無法申請領養。
    </div>
<?php elseif ($adopter_status === 'suspended'): ?>
    <div style="background-color: #fffbeb; color: #b45309; text-align: center; padding: 12px 20px; font-weight: bold; border-bottom: 1px solid #fde68a; font-size: 15px; letter-spacing: 0.5px;">
        ⚠️ 系統通知：您有一筆認養單逾期未領取，帳號目前停權中，預計於 <?= date('Y-m-d H:i', strtotime($suspension_until)) ?> 解除限制。
    </div>
<?php endif; ?>
<header class="hero">
    <h1>給牠們一個溫暖的家</h1>
    <p>透過 Google 帳號登入，即可隨時追蹤與管理您的認養申請進度。</p>
    <a href="#" onclick="checkLogin(event, 'pet_list.php')" class="btn-main">立即查看所有夥伴</a>
</header>

<div class="process-container">
    <h2 style="font-size: 28px; color: #333; margin-bottom: 10px;">輕鬆領養三步驟</h2>
    <div class="process-grid">
        <div class="process-step">
            <div class="step-num">1</div>
            <h3>線上尋找夥伴</h3>
            <p>瀏覽待領養清單，點擊查看每隻貓狗的詳細資料與健康紀錄。</p>
        </div>
        <div class="process-step">
            <div class="step-num">2</div>
            <h3>提交認養申請</h3>
            <p>登入會員後填寫聯絡資料與審查問卷，一鍵送出線上申請。</p>
        </div>
        <div class="process-step">
            <div class="step-num">3</div>
            <h3>帶寵物回溫暖的家</h3>
            <p>七日內至收容所完成所有程序後，即可帶領養的寵物回家，給予它們一個溫暖的家。</p>
        </div>
    </div>
</div>

<div class="container">
    <h2 class="section-title">最新入校小夥伴</h2>
    <div class="pet-container">
        <?php if ($result && $result->num_rows > 0): ?>
            <?php while ($row = $result->fetch_assoc()): ?>
                <div class="pet-card">
                    <div class="pet-img-container">
                        <?php 
                            $img_src = !empty($row['photo_path']) ? htmlspecialchars($row['photo_path']) : '';
                        ?>
                        <img src="<?= $img_src; ?>" class="pet-img" alt="寵物照片">
                    </div>
                    
                    <div class="pet-info">
                        <h3><?= htmlspecialchars($row['breed']); ?></h3>
                        <p>性別：<?= htmlspecialchars($row['gender']); ?></p>
                        <p>年齡：<?= calcAge($row['birthday']); ?></p>
                        <a href="#" onclick="checkLogin(event, 'pet_detail.php?pet_id=<?= $row['pet_id']; ?>')" class="btn-detail">查看詳細資訊 →</a>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <p style="text-align:center; grid-column: 1/-1;">目前暫時沒有新夥伴加入。</p>
        <?php endif; ?>
    </div>
</div>

<footer style="background: #333; color: #fff; text-align: center; padding: 40px 0; margin-top: 50px;">
    <p style="margin: 0; font-size: 14px; color: #bbb;">
        &copy; 2026 寵物領養系統. 
        | 
        <a href="admin_login.php" style="color: rgba(255,255,255,0.3); text-decoration: none; font-size: 13px; transition: color 0.3s;">
            管理員登入
        </a>
    </p>
</footer>

<script>
// 💡 把 PHP 登入狀態傳遞給 JavaScript 變數
const isLoggedIn = <?= $is_user_logged_in ? 'true' : 'false'; ?>;

// 💡 檢查登入狀態的函數
function checkLogin(event, targetUrl) {
    event.preventDefault(); // 先阻止預設的超連結跳轉
    
    if (isLoggedIn) {
        // 如果已經登入，直接前往目標網頁
        window.location.href = targetUrl;
    } else {
        // 如果沒登入，彈出警告視窗，點確認後引導去登入頁面
        alert("請先登入會員以查看詳細資訊與填寫領養申請！");
        window.location.href = "login.php";
    }
}

function toggleDropdown(event) {
    event.stopPropagation();
    const dropdown = event.currentTarget;
    dropdown.classList.toggle('active');
}

window.onclick = function() {
    const dropdowns = document.getElementsByClassName("profile-dropdown");
    for (let i = 0; i < dropdowns.length; i++) {
        dropdowns[i].classList.remove('active');
    }
}
</script>

</body>
</html>