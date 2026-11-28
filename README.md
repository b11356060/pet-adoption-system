# 寵物認養管理系統

收容所寵物認養平台。民眾以 Google 帳號登入、瀏覽寵物並線上申請認養；管理員在後台管理寵物資料、醫療紀錄與認養審核，系統也會自動處理逾期未領取與停權。

> 團隊專題。**本人負責：資料庫建置與網頁實作（PHP / MySQL）**。需求規格書與系統圖由其他組員製作，系統架構由全組共同討論決定。
> 組員：〔請填入組員姓名〕

**技術**：PHP 8、MySQL（mysqli prepared statements）、Google Identity Services 登入、HTML / CSS

## 畫面展示

> 系統曾部署於 InfinityFree 免費主機，目前主機已到期，以下為截圖與操作影片。

### 民眾端

| 首頁 | 待認養清單 |
| --- | --- |
| ![首頁](docs/screenshots/01-index.png) | ![待認養清單](docs/screenshots/02-pet-list.png) |
| **寵物詳細資料** | **認養申請** |
| ![寵物詳細資料](docs/screenshots/03-pet-detail.png) | ![認養申請](docs/screenshots/04-adopt-form.png) |
| **我的認養進度** | |
| ![我的認養進度](docs/screenshots/05-my-adoptions.png) | |

### 管理後台

| 後台首頁 | 寵物資料管理 |
| --- | --- |
| ![後台首頁](docs/screenshots/06-admin-dashboard.png) | ![寵物資料管理](docs/screenshots/07-admin-pet-manage.png) |
| **認養申請審核** | **醫療與疫苗紀錄** |
| ![認養申請審核](docs/screenshots/08-admin-adoption.png) | ![醫療紀錄](docs/screenshots/09-admin-medical.png) |
| **已領養檔案庫** | |
| ![已領養檔案庫](docs/screenshots/10-admin-pet-history.png) | |

操作影片：〔請貼上 YouTube 連結〕

## 功能

**民眾端**
- Google 帳號登入，首次登入自動建立會員，並引導填寫聯絡資料
- 瀏覽待認養寵物（照片、品種、年齡、個性、結紮狀態）
- 線上申請認養，7 天內須到現場領取；可查詢申請進度

**管理後台**
- 寵物管理：新增、編輯、刪除，多張照片上傳與排序
- 醫療紀錄：依寵物記錄就診日期、診斷、處置與費用
- 認養審核：通過（記錄領取時間與經手管理員）或拒絕
- 黑名單：查看違規次數，手動停權或解除
- 認養歷史：已被認養的寵物紀錄

**自動規則**
- 申請逾期未領取 → 申請改為「已過期」，違規次數 +1
- 第 1 次違規 → 停權 7 天，到期自動恢復；第 2 次 → 永久停權

## 資料庫設計

```mermaid
erDiagram
    pet ||--o{ pet_photo : "照片"
    pet ||--o{ medical_record : "醫療紀錄"
    pet ||--o{ adoption : "被申請"
    adopter ||--o{ adoption : "提出申請"
    admin ||--o{ adoption : "確認領取"

    pet {
        int pet_id PK
        varchar breed
        varchar gender
        date birthday
        varchar body_type
        varchar neutered
        date intake_date
        varchar status "待認養/申請中/已認養"
    }
    pet_photo {
        int photo_id PK
        int pet_id FK
        varchar photo_path
        int sort_order
    }
    medical_record {
        int medical_id PK
        int pet_id FK
        date visit_date
        varchar diagnosis
        varchar treatment
        int cost
    }
    adopter {
        int adopter_id PK
        varchar google_id
        varchar name
        varchar email
        int violation_count
        varchar status "normal/suspended/banned"
        datetime suspension_until
    }
    adoption {
        int adoption_id PK
        int pet_id FK
        int adopter_id FK
        date adopt_date
        date expiry_date
        varchar status "申請中/已認養/拒絕/已過期"
        datetime pickup_date
        int confirmed_by FK
    }
    admin {
        int admin_id PK
        varchar username
        varchar password
        varchar name
    }
```

完整結構見 [`sql/schema.sql`](sql/schema.sql)。

## 本機執行

1. 安裝 [XAMPP](https://www.apachefriends.org/)，把本專案放到 `htdocs/pet-adoption-system/`
2. 啟動 Apache 與 MySQL，在 phpMyAdmin 建立資料庫 `pet_adoption`（編碼 `utf8mb4_unicode_ci`）
3. 依序匯入 `sql/schema.sql`、`sql/seed.sql`
4. 複製 `config.example.php` 為 `config.php`，填入資料庫帳密
5. 開啟 <http://localhost/pet-adoption-system/>
   - 後台：`admin_login.php`，示範帳號 `admin` / `admin123`
   - Google 登入需在 Google Cloud Console 建立 OAuth 用戶端，並把 `login.php` 中的 `data-client_id` 換成自己的，授權來源加入 `http://localhost`

## 專案結構

```text
├── index.php / pet_list.php / pet_detail.php   民眾端頁面
├── login.php / google-callback.php / profile_setup.php   登入與會員資料
├── adopt_form.php / my_adoptions.php / medical_list.php
├── admin_*.php                                 管理後台
├── db.php                                      資料庫連線（讀取 config.php）
├── config.example.php                          設定範本
├── sql/schema.sql、sql/seed.sql                資料庫結構與示範資料
└── uploads/pets/                               寵物照片上傳目錄
```
