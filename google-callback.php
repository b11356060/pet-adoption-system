<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();

try {
    if (!file_exists('db.php')) {
        throw new Exception("找不到 db.php 檔案，請確認檔案已上傳至同目錄。");
    }
    require_once 'db.php';

    if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["credential"])) {
        $id_token = $_POST["credential"];

        $url = "https://oauth2.googleapis.com/tokeninfo?id_token=" . urlencode($id_token);
        $ch  = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        $response   = curl_exec($ch);
        $curl_error = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new Exception("【cURL 連線失敗】網路連線異常: " . $curl_error);
        }

        $payload = json_decode($response, true);

        if (isset($payload['sub'])) {
            $google_id    = $payload['sub'];
            $user_email   = $payload['email'];
            $user_name    = $payload['name']    ?? 'Google用戶';
            $user_picture = $payload['picture'] ?? '';

            if (!isset($conn)) {
                throw new Exception("資料庫連線物件 \$conn 不存在。");
            }
            if ($conn->connect_error) {
                throw new Exception("資料庫連線失敗: " . $conn->connect_error);
            }

            // 查詢是否已有帳號
            $stmt = $conn->prepare(
                "SELECT adopter_id, profile_filled FROM adopter WHERE google_id = ?"
            );
            $stmt->bind_param("s", $google_id);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $is_new_user = false;

            if ($user) {
                $adopter_id     = $user['adopter_id'];
                $profile_filled = (int)$user['profile_filled'];
            } else {
                // 第一次登入：建立帳號
                $insert_stmt = $conn->prepare(
                    "INSERT INTO adopter (google_id, name, email, avatar_url, profile_filled)
                     VALUES (?, ?, ?, ?, 0)"
                );
                $insert_stmt->bind_param("ssss", $google_id, $user_name, $user_email, $user_picture);
                $insert_stmt->execute();
                $adopter_id     = $conn->insert_id;
                $profile_filled = 0;
                $is_new_user    = true;
                $insert_stmt->close();
            }

            // 寫入 Session
            $_SESSION["is_logged_in"] = true;
            $_SESSION["adopter_id"]   = $adopter_id;
            $_SESSION["user_email"]   = $user_email;
            $_SESSION["user_name"]    = $user_name;
            $_SESSION["user_picture"] = $user_picture;

            // 判斷要去哪裡
            if ($profile_filled == 0) {
                // 尚未填寫會員資料 → 導去填資料頁
                // 填完後會跳回 after_profile 指定的頁面
                if (!isset($_SESSION['after_profile'])) {
                    $_SESSION['after_profile'] = 'index.php';
                }
                header("Location: profile_setup.php");
            } else {
                // 已填過 → 直接回首頁（或原本要去的地方）
                $redirect = $_SESSION['after_profile'] ?? 'index.php';
                unset($_SESSION['after_profile']);
                header("Location: $redirect");
            }
            exit;

        } else {
            throw new Exception("【Google 驗證失敗】Google 回傳了未預期的資料結構。");
        }
    } else {
        throw new Exception("【前端資料錯誤】未收到有效的 credential 憑證資料。");
    }

} catch (Exception $e) {
    echo "<div style='padding:20px; border:2px solid #ef4444; background:#fef2f2; color:#991b1b; font-family:sans-serif; border-radius:8px;'>";
    echo "<h3 style='margin-top:0;'>🔍 偵測到程式執行錯誤</h3>";
    echo "<p>" . htmlspecialchars($e->getMessage()) . "</p>";
    echo "<p style='font-size:13px; color:#6b7280;'>請根據上方提示檢查對應的資料庫或欄位設定。</p>";
    echo "</div>";
    exit;
}
