<?php
// 資料庫連線設定改由 config.php 讀取（config.php 不會上傳到 GitHub）
// 第一次使用：複製 config.example.php 為 config.php，再填入自己的資料庫資訊
$config = require __DIR__ . '/config.php';

$conn = new mysqli($config['db_host'], $config['db_user'], $config['db_pass'], $config['db_name']);

if ($conn->connect_error) {
    die("資料庫連線失敗：" . $conn->connect_error);
}

$conn->set_charset("utf8mb4");
