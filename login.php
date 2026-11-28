<?php
session_start();
// 使用相對路徑，本機或任何主機都能直接運作
$redirect_uri = "google-callback.php";
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>會員登入 - 寵物領養系統</title>
    <script src="https://accounts.google.com/gsi/client?" async defer></script>
    <style>
        body {
            font-family: Arial, "微軟正黑體";
            margin: 0;
            background: linear-gradient(135deg, #fff7d9 0%, #f4c86b 100%);
            color: #1f2937;
        }
        .wrapper {
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 24px;
            box-sizing: border-box;
        }
        .card {
            width: 100%;
            max-width: 520px;
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 16px 40px rgba(0,0,0,0.16);
            padding: 32px;
            text-align: center;
        }
        h1 {
            margin: 0 0 12px;
            color: #d97706;
        }
        p {
            line-height: 1.7;
            color: #4b5563;
            margin-bottom: 24px;
        }
        .google-btn-wrapper {
            display: flex;
            justify-content: center;
            margin: 24px 0;
        }
    </style>
</head>
<body>
<div class="wrapper">
    <div class="card">
        <h1>🐾 歡迎登入系統</h1>
        <p>不需繁瑣註冊，直接使用您的 Gmail 帳號即可一鍵快速登入，隨時查詢您的認養進度與紀錄。</p>

        <div class="google-btn-wrapper">
            <div id="g_id_onload"
                 data-client_id="504345335341-2o3hj91lkqavte8o97jma240ha4c1mu1.apps.googleusercontent.com"
                 data-context="signin"
                 data-ux_mode="popup"
                 data-callback="handleCredentialResponse"
                 data-auto_prompt="false">
            </div>

            <div class="g_id_signin"
                 data-type="standard"
                 data-shape="pill"
                 data-theme="outline"
                 data-text="signin_with"
                 data-size="large"
                 data-logo_alignment="left">
            </div>
        </div>
    </div>
</div>

<script>
// 💡 照圖片新增：處理 Google 登入回傳的 Token，並用 POST 安全地送到後端
function handleCredentialResponse(response) {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = '<?= $redirect_uri; ?>'; // 直接帶入上面定義的 PHP 變數
    
    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = 'credential';
    input.value = response.credential;
    
    form.appendChild(input);
    document.body.appendChild(form);
    form.submit();
}
</script>

</body>
</html>