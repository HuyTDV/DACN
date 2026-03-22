<?php session_start(); ?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <title>Xác minh OTP - VibeChat</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <div class="auth-container">
        <div class="auth-box">
            <h2>Nhập mã OTP</h2>
            <p>Chúng tôi vừa gửi 6 chữ số đến email: <br><strong><?php echo $_SESSION['temp_email'] ?? 'bạn'; ?></strong></p>

            <?php if (isset($_SESSION['error'])): ?>
                <div style="color: #d93025; background: #fce8e6; padding: 10px; border-radius: 8px; margin-bottom: 15px; font-weight: bold;">
                    <?php 
                        echo $_SESSION['error']; 
                        unset($_SESSION['error']); // Hiển thị xong là xóa luôn để lần sau không bị dính chữ
                    ?>
                </div>
            <?php endif; ?>

            <form action="../api/verify_action.php" method="POST">
                <div class="input-group">
                    <input type="text" name="user_otp" placeholder="Nhập 6 số..." maxlength="6" required style="text-align: center; letter-spacing: 5px; font-size: 24px;">
                </div>
                <button type="submit" class="btn-primary">Xác nhận</button>
            </form>
            
            <div class="toggle-auth" style="margin-top: 15px;">
                <a href="../index.php">Quay lại trang Đăng ký</a>
            </div>
        </div>
    </div>
</body>
</html>