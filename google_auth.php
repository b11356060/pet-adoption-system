// 假設你已經從 Google 授權中拿到使用者的資料了
$google_id  = $payload['sub']; // Google 的唯一識別碼
$name       = $payload['name']; // 姓名
$email      = $payload['email']; // 信箱
$avatar_url = $payload['picture']; // 大頭貼網址

// 1. 檢查這個 google_id 是否已經存在資料庫中
$sql = "SELECT adopter_id FROM adopter WHERE google_id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $google_id);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();

if ($user) {
    // 【情況 A】如果使用者以前就登入過，直接把 adopter_id 存進 Session
    $_SESSION['adopter_id'] = $user['adopter_id'];
} else {
    // 【情況 B】如果是新使用者第一次登入，自動幫他註冊一筆（此時個資欄位 phone, address 等會自動留空 NULL）
    $insert_sql = "INSERT INTO adopter (google_id, name, email, avatar_url) VALUES (?, ?, ?, ?)";
    $insert_stmt = $conn->prepare($insert_sql);
    $insert_stmt->bind_param("ssss", $google_id, $name, $email, $avatar_url);
    $insert_stmt->execute();
    
    // 取得剛剛自動生成的 auto_increment 主鍵，並存入 Session
    $_SESSION['adopter_id'] = $conn->insert_id;
    $insert_stmt->close();
}

// 寫入其餘首頁導覽列要顯示的頭像與名稱 Session
$_SESSION['is_logged_in'] = true;
$_SESSION['user_name'] = $name;
$_SESSION['user_picture'] = $avatar_url;

$stmt->close();
// 登入完成，快快樂樂跳轉回首頁！
header("Location: index.php");
exit;