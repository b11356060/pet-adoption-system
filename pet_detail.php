<?php
session_start();
require_once 'db.php';

$pet_id = isset($_GET['pet_id']) ? intval($_GET['pet_id']) : 0;

$sql  = "SELECT * FROM pet WHERE pet_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $pet_id);
$stmt->execute();
$pet = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$pet) { die("找不到這隻寵物。"); }

// 取得所有照片
$photos_result = $conn->query("SELECT photo_path FROM pet_photo WHERE pet_id=$pet_id ORDER BY sort_order ASC");
$photos = $photos_result->fetch_all(MYSQLI_ASSOC);

// 若 pet_photo 沒有資料，用舊的 photo_path 做 fallback
if (empty($photos) && !empty($pet['photo_path'])) {
    $photos = [['photo_path' => $pet['photo_path']]];
}

// 動態計算年齡
function calcAge(?string $birthday): string {
    if (empty($birthday)) return '未知';
    $d    = new DateTime($birthday);
    $diff = $d->diff(new DateTime());
    return $diff->y . '歲' . $diff->m . '個月';
}
$age_display = !empty($pet['birthday']) ? calcAge($pet['birthday']) : htmlspecialchars($pet['age'] ?? '未知');
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pet['breed']); ?> - 寵物詳細資料</title>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+TC:wght@400;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary-color: #f4c86b;
            --bg-color: #fcf9f2;
            --text-color: #444;
            --accent-color: #e67e22;
        }
        body {
            font-family: 'Noto Sans TC', sans-serif;
            margin: 0;
            background-color: var(--bg-color);
            color: var(--text-color);
            line-height: 1.6;
        }
        .navbar {
            background: var(--primary-color);
            padding: 15px 5%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
            position: sticky;
            top: 0;
            z-index: 1000;
        }
        .navbar .brand { font-size: 24px; font-weight: bold; color: #fff; text-decoration: none; }
        .nav-links a { margin-left: 20px; text-decoration: none; color: #fff; font-weight: 500; transition: color 0.3s; }
        .nav-links a:hover { color: rgba(255,255,255,0.7); }

        .container { max-width: 1000px; margin: 40px auto; padding: 0 20px; }
        .back-link { display: inline-block; margin-bottom: 20px; color: #888; text-decoration: none; font-size: 14px; }
        .back-link:hover { color: var(--accent-color); }

        .detail-card {
            background: #fff;
            border-radius: 20px;
            display: flex;
            flex-wrap: wrap;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0,0,0,0.08);
        }

        /* ── 照片輪播區 ── */
        .photo-section {
            flex: 1;
            min-width: 360px;
            background: #111;
            position: relative;
        }
        .carousel {
            position: relative;
            width: 100%;
            height: 100%;
            min-height: 450px;
        }
        .carousel-slide {
            display: none;
            width: 100%;
            height: 100%;
        }
        .carousel-slide.active { display: block; }
        .carousel-slide img {
            width: 100%;
            height: 100%;
            min-height: 450px;
            object-fit: cover;
            display: block;
        }
        /* 左右箭頭 */
        .carousel-btn {
            position: absolute;
            top: 50%;
            transform: translateY(-50%);
            background: rgba(0,0,0,0.4);
            color: #fff;
            border: none;
            padding: 10px 14px;
            font-size: 20px;
            cursor: pointer;
            border-radius: 4px;
            z-index: 10;
            transition: background 0.2s;
        }
        .carousel-btn:hover { background: rgba(0,0,0,0.7); }
        .carousel-btn.prev { left: 10px; }
        .carousel-btn.next { right: 10px; }
        /* 指示點 */
        .carousel-dots {
            position: absolute;
            bottom: 10px;
            width: 100%;
            display: flex;
            justify-content: center;
            gap: 6px;
        }
        .dot {
            width: 8px; height: 8px;
            border-radius: 50%;
            background: rgba(255,255,255,0.5);
            cursor: pointer;
            transition: background 0.2s;
        }
        .dot.active { background: #fff; }
        /* 縮圖列 */
        .thumb-row {
            display: flex;
            gap: 6px;
            padding: 8px;
            background: #1e1e1e;
            flex-wrap: wrap;
        }
        .thumb-row img {
            width: 60px; height: 60px;
            object-fit: cover;
            border-radius: 4px;
            cursor: pointer;
            opacity: 0.6;
            border: 2px solid transparent;
            transition: opacity 0.2s, border-color 0.2s;
        }
        .thumb-row img.active { opacity: 1; border-color: var(--primary-color); }

        /* ── 資訊區 ── */
        .info-section { flex: 1; padding: 40px; min-width: 350px; }
        .pet-title { font-size: 32px; font-weight: bold; margin: 0 0 10px; color: #333; }
        .status-badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 50px;
            font-size: 13px;
            background: #fef3d0;
            color: #b45309;
            margin-bottom: 20px;
        }
        .info-list { list-style: none; padding: 0; margin: 0 0 30px; }
        .info-list li { padding: 10px 0; border-bottom: 1px solid #f1f1f1; display: flex; }
        .info-label { width: 100px; color: #888; font-weight: bold; }
        .info-value { color: #333; flex: 1; }

        .btn-adopt {
            display: block;
            width: 100%;
            background: var(--primary-color);
            color: #fff;
            text-align: center;
            padding: 15px;
            border-radius: 12px;
            text-decoration: none;
            font-weight: bold;
            font-size: 18px;
            border: none;
            cursor: pointer;
            transition: background 0.3s;
            box-sizing: border-box;
        }
        .btn-adopt:hover { background: var(--accent-color); }
        .note-box {
            background: #fff4e5;
            color: #d47500;
            padding: 15px;
            border-radius: 12px;
            text-align: center;
            font-weight: bold;
        }
        .extra-links { margin-top: 25px; text-align: center; font-size: 14px; }
        .extra-links a { color: #2563eb; text-decoration: none; }
        .extra-links a:hover { text-decoration: underline; }
    </style>
</head>
<body>

<nav class="navbar">
    <a href="index.php" class="brand">🐾 寵物領養系統</a>
    <div class="nav-links">
        <a href="index.php">首頁</a>
        <a href="pet_list.php">待領養清單</a>
        <a href="my_adoptions.php">查詢進度</a>
        <?php if (!empty($_SESSION["is_admin"])): ?>
            <a href="admin_dashboard.php">後台管理</a>
            <a href="logout.php">登出</a>
        <?php endif; ?>
    </div>
</nav>

<div class="container">
    <a href="pet_list.php" class="back-link">← 返回待領養清單</a>

    <div class="detail-card">

        <!-- 照片輪播 -->
        <div class="photo-section">
            <?php if (empty($photos)): ?>
                <img src="images/default_pet.jpg" style="width:100%;min-height:450px;object-fit:cover;" alt="無照片">
            <?php else: ?>
                <div class="carousel" id="petCarousel">
                    <?php foreach ($photos as $i => $photo): ?>
                        <div class="carousel-slide <?= $i === 0 ? 'active' : '' ?>">
                            <img src="<?= htmlspecialchars($photo['photo_path']) ?>" alt="寵物照片 <?= $i+1 ?>">
                        </div>
                    <?php endforeach; ?>

                    <?php if (count($photos) > 1): ?>
                        <button class="carousel-btn prev" onclick="changeSlide(-1)">&#10094;</button>
                        <button class="carousel-btn next" onclick="changeSlide(1)">&#10095;</button>
                        <div class="carousel-dots" id="carouselDots">
                            <?php foreach ($photos as $i => $photo): ?>
                                <span class="dot <?= $i===0?'active':'' ?>" onclick="goSlide(<?= $i ?>)"></span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if (count($photos) > 1): ?>
                <div class="thumb-row" id="thumbRow">
                    <?php foreach ($photos as $i => $photo): ?>
                        <img src="<?= htmlspecialchars($photo['photo_path']) ?>"
                             class="<?= $i===0?'active':'' ?>"
                             onclick="goSlide(<?= $i ?>)"
                             alt="縮圖 <?= $i+1 ?>">
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <!-- 資訊區 -->
        <div class="info-section">
            <span class="status-badge"><?= htmlspecialchars($pet['status']); ?></span>
            <h1 class="pet-title"><?= htmlspecialchars($pet['breed']); ?></h1>

            <ul class="info-list">
                <li><span class="info-label">編號</span><span class="info-value">#<?= $pet['pet_id']; ?></span></li>
                <li><span class="info-label">性別</span><span class="info-value"><?= htmlspecialchars($pet['gender']); ?></span></li>
                <li><span class="info-label">年齡</span><span class="info-value"><?= $age_display; ?></span></li>
                <?php if (!empty($pet['personality'])): ?>
                    <li><span class="info-label">個性</span><span class="info-value"><?= htmlspecialchars($pet['personality']); ?></span></li>
                <?php endif; ?>
                <?php if (!empty($pet['body_type'])): ?>
                    <li><span class="info-label">體型</span><span class="info-value"><?= htmlspecialchars($pet['body_type']); ?></span></li>
                <?php endif; ?>
                <?php if (!empty($pet['color'])): ?>
                    <li><span class="info-label">毛色</span><span class="info-value"><?= htmlspecialchars($pet['color']); ?></span></li>
                <?php endif; ?>
                <li><span class="info-label">結紮狀態</span><span class="info-value"><?= htmlspecialchars($pet['neutered']); ?></span></li>
                <li><span class="info-label">入所日期</span><span class="info-value"><?= htmlspecialchars($pet['intake_date']); ?></span></li>
                <?php if (!empty($pet['note'])): ?>
                    <li><span class="info-label">備註</span><span class="info-value"><?= nl2br(htmlspecialchars($pet['note'])); ?></span></li>
                <?php endif; ?>
            </ul>

            <?php if ($pet['status'] !== '待認養'): ?>
                <div class="note-box">此寵物目前已被預訂或已認養。</div>
            <?php else: ?>
                <form action="adopt_form.php" method="get">
                    <input type="hidden" name="pet_id" value="<?= $pet['pet_id']; ?>">
                    <button type="submit" class="btn-adopt">立刻申請認養</button>
                </form>
            <?php endif; ?>

            <div class="extra-links">
                <a href="medical_list.php?pet_id=<?= $pet['pet_id']; ?>">🏥 查看醫療紀錄</a>
            </div>
        </div>
    </div>
</div>

<script>
let current = 0;
const slides = document.querySelectorAll('.carousel-slide');
const dots   = document.querySelectorAll('.dot');
const thumbs = document.querySelectorAll('#thumbRow img');

function goSlide(n) {
    slides[current].classList.remove('active');
    if (dots[current])   dots[current].classList.remove('active');
    if (thumbs[current]) thumbs[current].classList.remove('active');

    current = (n + slides.length) % slides.length;

    slides[current].classList.add('active');
    if (dots[current])   dots[current].classList.add('active');
    if (thumbs[current]) thumbs[current].classList.add('active');
}

function changeSlide(dir) { goSlide(current + dir); }

// 鍵盤左右鍵切換
document.addEventListener('keydown', e => {
    if (e.key === 'ArrowLeft')  changeSlide(-1);
    if (e.key === 'ArrowRight') changeSlide(1);
});
</script>

<?php $conn->close(); ?>
</body>
</html>