-- 寵物認養管理系統 資料庫結構（MySQL / MariaDB）
-- 依線上最終版資料庫（InfinityFree）的欄位與欄位說明整理；
-- 部分欄位型別與外鍵設定依程式碼推定。
-- 使用：在 phpMyAdmin 建立資料庫（utf8mb4_general_ci）後匯入本檔，再匯入 seed.sql

SET NAMES utf8mb4;

-- 管理員
CREATE TABLE `admin` (
  `admin_id` int(10) NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL COMMENT '登入帳號',
  `password` varchar(255) NOT NULL COMMENT '密碼（bcrypt hash，禁止明文）',
  `name` varchar(50) NOT NULL COMMENT '顯示名稱',
  `email` varchar(100) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`admin_id`),
  UNIQUE KEY `username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 認養人（以 Google 帳號登入）
CREATE TABLE `adopter` (
  `adopter_id` int(10) NOT NULL AUTO_INCREMENT,
  `google_id` varchar(255) NOT NULL,
  `name` varchar(50) NOT NULL,
  `email` varchar(100) NOT NULL,
  `phone` varchar(20) DEFAULT NULL COMMENT '聯絡電話',
  `address` varchar(100) DEFAULT NULL COMMENT '通訊地址',
  `profile_filled` tinyint(1) NOT NULL DEFAULT 0 COMMENT '是否已填寫會員資料（0=未填，1=已填）',
  `avatar_url` text DEFAULT NULL,
  `violation_count` int(10) NOT NULL DEFAULT 0 COMMENT '逾期未領取次數',
  `status` varchar(20) NOT NULL DEFAULT 'normal' COMMENT '帳號狀態：normal / suspended / banned',
  `suspension_until` datetime DEFAULT NULL COMMENT '停權截止時間',
  PRIMARY KEY (`adopter_id`),
  UNIQUE KEY `google_id` (`google_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 寵物
CREATE TABLE `pet` (
  `pet_id` int(10) NOT NULL AUTO_INCREMENT,
  `breed` varchar(50) NOT NULL,
  `gender` varchar(50) NOT NULL COMMENT '公 / 母',
  `birthday` date DEFAULT NULL COMMENT '寵物生日，年齡由程式動態計算',
  `personality` varchar(100) DEFAULT NULL,
  `body_type` varchar(20) DEFAULT NULL COMMENT '小型 / 中型 / 大型',
  `color` varchar(50) DEFAULT NULL,
  `note` text DEFAULT NULL,
  `neutered` varchar(50) NOT NULL COMMENT '已結紮 / 未結紮',
  `intake_date` date NOT NULL COMMENT '入所日期',
  `status` varchar(50) DEFAULT '待認養' COMMENT '待認養 / 申請中 / 已認養',
  PRIMARY KEY (`pet_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 寵物照片（一隻寵物可有多張）
CREATE TABLE `pet_photo` (
  `photo_id` int(10) NOT NULL AUTO_INCREMENT,
  `pet_id` int(10) NOT NULL,
  `photo_path` varchar(255) NOT NULL,
  `sort_order` int(10) NOT NULL DEFAULT 0 COMMENT '0 為主圖，數字越小越前',
  `uploaded_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`photo_id`),
  KEY `pet_id` (`pet_id`),
  CONSTRAINT `fk_photo_pet` FOREIGN KEY (`pet_id`) REFERENCES `pet` (`pet_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 醫療紀錄
CREATE TABLE `medical_record` (
  `medical_id` int(10) NOT NULL AUTO_INCREMENT,
  `pet_id` int(10) NOT NULL,
  `visit_date` date NOT NULL,
  `diagnosis` varchar(50) NOT NULL,
  `treatment` varchar(50) NOT NULL,
  `cost` int(10) NOT NULL,
  PRIMARY KEY (`medical_id`),
  KEY `pet_id` (`pet_id`),
  CONSTRAINT `fk_medical_pet` FOREIGN KEY (`pet_id`) REFERENCES `pet` (`pet_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- 認養申請
CREATE TABLE `adoption` (
  `adoption_id` int(10) NOT NULL AUTO_INCREMENT,
  `pet_id` int(10) NOT NULL,
  `adopter_id` int(10) DEFAULT NULL COMMENT '會員註銷後保留申請紀錄',
  `adopt_date` date NOT NULL,
  `expiry_date` date DEFAULT NULL COMMENT '領養截止日期（申請後 7 天）',
  `status` varchar(50) NOT NULL DEFAULT '申請中' COMMENT '狀態：申請中, 已通過, 已認養, 已過期, 拒絕',
  `pickup_date` datetime DEFAULT NULL COMMENT '訪客線下到場領取日期（管理員點確認時自動寫入）',
  `confirmed_by` int(10) DEFAULT NULL COMMENT '按下確認的管理員 admin_id',
  `note` text DEFAULT NULL,
  PRIMARY KEY (`adoption_id`),
  KEY `pet_id` (`pet_id`),
  KEY `adopter_id` (`adopter_id`),
  KEY `confirmed_by` (`confirmed_by`),
  CONSTRAINT `fk_adoption_pet` FOREIGN KEY (`pet_id`) REFERENCES `pet` (`pet_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_adoption_adopter` FOREIGN KEY (`adopter_id`) REFERENCES `adopter` (`adopter_id`) ON DELETE SET NULL,
  CONSTRAINT `fk_adoption_admin` FOREIGN KEY (`confirmed_by`) REFERENCES `admin` (`admin_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
