<?php
session_start();
require_once '../config/database.php';

// Gọi "Người đưa thư" PHPMailer ra làm việc
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'PHPMailer/src/Exception.php';
require 'PHPMailer/src/PHPMailer.php';
require 'PHPMailer/src/SMTP.php';

$conn = get_connection();

$action = $_POST['action'] ?? '';
$email = $_POST['email'] ?? '';
$password = $_POST['password'] ?? '';

if (empty($email) || empty($password)) {
    die("Vui lòng nhập đầy đủ thông tin!");
}

if ($action === 'register') {
    // 1. Kiểm tra xem Email đã bị người khác đăng ký chưa
    $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $stmt->store_result();
    
    if ($stmt->num_rows > 0) {
        die("Email này đã được sử dụng. Vui lòng quay lại và Đăng nhập!");
    }

    // 2. Tạo mã OTP 6 số ngẫu nhiên
    $otp = rand(100000, 999999);

    // 3. Cấu hình PHPMailer để gửi mail
    $mail = new PHPMailer(true);
    try {
        // Cài đặt trạm phát sóng (Server SMTP của Google)
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        
        // ĐIỀN THÔNG TIN CỦA BẠN VÀO 2 DÒNG DƯỚI ĐÂY:
        $mail->Username   = 'nguyenviet01112005@gmail.com'; // Thay bằng Gmail thật của bạn
        $mail->Password   = 'spsecxgxnuiysnyd';        // Thay bằng mật khẩu 16 chữ cái (viết liền không dấu cách)
        
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port       = 465;
        $mail->CharSet    = 'UTF-8';

        // Thông tin người gửi và người nhận
        $mail->setFrom('email_cua_ban@gmail.com', 'Hệ thống VibeChat'); // Thay email của bạn vào đây
        $mail->addAddress($email); // Gửi đến email mà người dùng vừa nhập trên web

        // Nội dung bức thư
        $mail->isHTML(true);
        $mail->Subject = 'Mã xác thực tài khoản VibeChat';
        $mail->Body    = "Chào bạn,<br>Mã OTP để đăng ký tài khoản của bạn là: <b>$otp</b><br>Tuyệt đối không chia sẻ mã này cho ai!";

        $mail->send(); // Lệnh bấm nút gửi

       // 4. Gửi mail thành công thì lưu tạm thông tin vào Session
        $_SESSION['temp_email'] = $email;
        $_SESSION['temp_password'] = password_hash($password, PASSWORD_DEFAULT);
        $_SESSION['otp'] = $otp;
        
        // DÒNG CODE MỚI THÊM: Gắn thời gian hết hạn là 5 phút (5 * 60 = 300 giây) kể từ thời điểm hiện tại
        $_SESSION['otp_expires'] = time() + 300; 

        

        // 5. Chuyển hướng sang trang Nhập mã OTP
        header("Location: ../views/verify.php");
        exit();

    } catch (Exception $e) {
        die("Lỗi không thể gửi mail: {$mail->ErrorInfo}");
    }

} elseif ($action === 'login') {
    // ---------------- XỬ LÝ ĐĂNG NHẬP (Giữ nguyên như cũ) ----------------
    $stmt = $conn->prepare("SELECT id, password FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();
        if (password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $update_status = $conn->prepare("UPDATE user_profiles SET status = 'online', last_active = NOW() WHERE user_id = ?");
            $update_status->bind_param("i", $user['id']);
            $update_status->execute();
            header("Location: ../index.php");
            exit();
        } else {
            die("Sai mật khẩu. Vui lòng quay lại và thử lại!");
        }
    } else {
        die("Tài khoản không tồn tại. Vui lòng quay lại và Đăng ký!");
    }
}
?>