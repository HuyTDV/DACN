<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>VibeChat - Đăng nhập</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <div class="auth-container">
        <div class="auth-box">
            <h2>VibeChat</h2>
            <p>Kết nối nhịp đập của bạn</p>

            <form id="auth-form" action="api/auth.php" method="POST">
                <input type="hidden" name="action" id="action-type" value="login">
                
                <div class="input-group">
                    <input type="email" name="email" placeholder="Email của bạn" required>
                </div>
                <div class="input-group">
                    <input type="password" name="password" placeholder="Mật khẩu" required>
                </div>
                
                <button type="submit" class="btn-primary" id="submit-btn">Đăng nhập</button>
            </form>

            <div class="toggle-auth">
                <span id="toggle-text">Chưa có tài khoản?</span> 
                <a href="#" id="toggle-link" onclick="toggleAuthMode()">Đăng ký ngay</a>
            </div>
        </div>
    </div>

    <script>
        // Đoạn script nhỏ để đổi qua lại giữa Đăng nhập và Đăng ký
        let isLogin = true;
        function toggleAuthMode() {
            isLogin = !isLogin;
            document.getElementById('action-type').value = isLogin ? 'login' : 'register';
            document.getElementById('submit-btn').innerText = isLogin ? 'Đăng nhập' : 'Tạo tài khoản';
            document.getElementById('toggle-text').innerText = isLogin ? 'Chưa có tài khoản?' : 'Đã có tài khoản?';
            document.getElementById('toggle-link').innerText = isLogin ? 'Đăng ký ngay' : 'Đăng nhập';
            document.querySelector('input[name="password"]').value = '';
        }
    </script>
</body>
</html>